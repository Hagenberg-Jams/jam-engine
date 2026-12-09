<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Discord;

use RuntimeException;

/**
 * A server kept in a JSON file, for the tests: with JAM_DISCORD_FAKE=<file>, the commands use it instead of Discord.
 * The file holds guild_id, channels, roles and members in the form of the API. Every change is written back, and
 * `log` lists the calls that changed something.
 *
 * @phpstan-import-type Channel from DiscordApi
 * @phpstan-import-type Role from DiscordApi
 * @phpstan-import-type Member from DiscordApi
 */
class FakeDiscordApi implements DiscordApi
{
    /** @var array<int, Channel> */
    protected array $channels = [];
    /** @var array<int, Role> */
    protected array $roles = [];
    /** @var array<int, Member> */
    protected array $members = [];
    /** @var array<int, string> */
    protected array $log = [];
    protected string $guild = '1';
    protected int $nextId = 1000;
    protected int $botPosition = 1000;

    public function __construct(protected string $file)
    {
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        if (!is_array($data)) {
            throw new RuntimeException("{$file} is not JSON.");
        }

        $this->guild = is_scalar($data['guild_id'] ?? null) ? (string) $data['guild_id'] : '1';
        $this->channels = array_map(HttpDiscordApi::channel(...), array_values(array_filter((array) ($data['channels'] ?? []), 'is_array')));
        $this->roles = array_map(HttpDiscordApi::role(...), array_values(array_filter((array) ($data['roles'] ?? []), 'is_array')));
        $this->members = array_map(HttpDiscordApi::member(...), array_values(array_filter((array) ($data['members'] ?? []), 'is_array')));
        $this->log = array_values(array_map(fn(mixed $line): string => is_scalar($line) ? (string) $line : '', (array) ($data['log'] ?? [])));
        $this->nextId = is_numeric($data['next_id'] ?? null) ? (int) $data['next_id'] : 1000;
        $this->botPosition = is_numeric($data['bot_position'] ?? null) ? (int) $data['bot_position'] : 1000;

        if (!in_array($this->guild, array_column($this->roles, 'id'), true)) {
            array_unshift($this->roles, ['id' => $this->guild, 'name' => '@everyone', 'position' => 0, 'managed' => false, 'color' => 0, 'hoist' => false]);
        }
    }

    public function guildId(): string
    {
        return $this->guild;
    }

    public function channels(): array
    {
        return $this->channels;
    }

    public function roles(): array
    {
        return $this->roles;
    }

    public function createRole(array $data): array
    {
        // Like Discord: a new role is at the bottom, just above @everyone, and the others move up.
        foreach ($this->roles as $index => $existing) {
            if ($existing['position'] >= 1) {
                $this->roles[$index]['position']++;
            }
        }
        $this->botPosition++;
        $role = HttpDiscordApi::role(['id' => $this->id(), 'position' => 1] + $data);
        $this->roles[] = $role;
        $this->save("create role {$role['name']}");

        return $role;
    }

    public function deleteRole(string $id): void
    {
        $role = $this->find($this->roles, $id);
        $this->roles = array_values(array_filter($this->roles, fn(array $role): bool => $role['id'] !== $id));
        foreach ($this->members as &$member) {
            $member['roles'] = array_values(array_diff($member['roles'], [$id]));
        }
        unset($member);
        $this->save("delete role {$role['name']}");
    }

    public function modifyRole(string $id, array $data): void
    {
        foreach ($this->roles as $index => $role) {
            if ($role['id'] === $id) {
                $this->roles[$index] = HttpDiscordApi::role($data + $role);
                $this->save("modify role {$role['name']}");

                return;
            }
        }

        throw new RuntimeException("Unknown role {$id}");
    }

    public function createChannel(array $data): array
    {
        $channel = HttpDiscordApi::channel(['id' => $this->id(), 'position' => count($this->channels)] + $data);
        $this->channels[] = $channel;
        $this->save("create channel {$channel['name']}");

        return $channel;
    }

    public function modifyChannel(string $id, array $data): void
    {
        foreach ($this->channels as $index => $channel) {
            if ($channel['id'] !== $id) {
                continue;
            }
            if (array_key_exists('parent_id', $data)) {
                $channel['parent_id'] = is_scalar($data['parent_id']) ? (string) $data['parent_id'] : null;
            }
            if (($data['lock_permissions'] ?? false) === true && $channel['parent_id'] !== null) {
                $channel['permission_overwrites'] = $this->find($this->channels, $channel['parent_id'])['permission_overwrites'];
            }
            $this->channels[$index] = $channel;
            $this->save("modify channel {$channel['name']}");

            return;
        }

        throw new RuntimeException("Unknown channel {$id}");
    }

    public function deleteChannel(string $id): void
    {
        $channel = $this->find($this->channels, $id);
        $this->channels = array_values(array_filter($this->channels, fn(array $channel): bool => $channel['id'] !== $id));
        $this->save("delete channel {$channel['name']}");
    }

    public function setPermission(string $channelId, string $overwriteId, int $type, string $allow, string $deny): void
    {
        foreach ($this->channels as $index => $channel) {
            if ($channel['id'] === $channelId) {
                $overwrites = array_values(array_filter($channel['permission_overwrites'], fn(array $overwrite): bool => $overwrite['id'] !== $overwriteId));
                $overwrites[] = ['id' => $overwriteId, 'type' => $type, 'allow' => $allow, 'deny' => $deny];
                $this->channels[$index]['permission_overwrites'] = $overwrites;
                $this->save("set permission {$channel['name']}");

                return;
            }
        }

        throw new RuntimeException("Unknown channel {$channelId}");
    }

    public function searchMembers(string $query): array
    {
        $query = mb_strtolower($query);

        return array_values(array_filter($this->members, function (array $member) use ($query): bool {
            foreach ([$member['user']['username'], $member['user']['global_name'], $member['nick']] as $name) {
                if ($name !== null && str_starts_with(mb_strtolower($name), $query)) {
                    return true;
                }
            }

            return false;
        }));
    }

    public function memberById(string $userId): ?array
    {
        foreach ($this->members as $member) {
            if ($member['user']['id'] === $userId) {
                return $member;
            }
        }

        return null;
    }

    public function addMemberRole(string $userId, string $roleId): void
    {
        $role = $this->find($this->roles, $roleId);
        foreach ($this->members as $index => $member) {
            if ($member['user']['id'] === $userId) {
                $this->members[$index]['roles'] = array_values(array_unique([...$member['roles'], $roleId]));
                $this->save("add role {$role['name']} to {$member['user']['username']}");

                return;
            }
        }

        throw new RuntimeException("Unknown member {$userId}");
    }

    public function members(): array
    {
        return $this->members;
    }

    public function setRolePositions(array $positions): void
    {
        foreach ($positions as $position) {
            foreach ($this->roles as $index => $role) {
                if ($role['id'] === $position['id']) {
                    $this->roles[$index]['position'] = $position['position'];
                }
            }
        }
        $this->save('set role positions');
    }

    public function botPosition(): int
    {
        return $this->botPosition;
    }

    protected function id(): string
    {
        return (string) $this->nextId++;
    }

    /**
     * @template T of array{id: string, name: string}
     * @param array<int, T> $items
     * @return T
     */
    protected function find(array $items, string $id): array
    {
        foreach ($items as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
        }

        throw new RuntimeException("Unknown id {$id}");
    }

    protected function save(string $call): void
    {
        $this->log[] = $call;
        file_put_contents($this->file, json_encode([
            'guild_id' => $this->guild,
            'next_id' => $this->nextId,
            'bot_position' => $this->botPosition,
            'channels' => $this->channels,
            'roles' => $this->roles,
            'members' => $this->members,
            'log' => $this->log,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
