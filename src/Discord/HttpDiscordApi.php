<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Discord;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use RuntimeException;

/**
 * The Discord REST API with a bot token. When Discord limits the rate, it waits as long as Discord asks and tries again.
 *
 * @phpstan-import-type Channel from DiscordApi
 * @phpstan-import-type Role from DiscordApi
 * @phpstan-import-type Member from DiscordApi
 */
class HttpDiscordApi implements DiscordApi
{
    protected ClientInterface $client;

    public function __construct(string $token, protected string $guild, protected string $reason = 'Jam Engine', ?ClientInterface $client = null)
    {
        $this->client = $client ?? new Client([
            'base_uri' => 'https://discord.com/api/v10/',
            'http_errors' => false,
            'timeout' => 30,
            'headers' => [
                'Authorization' => "Bot {$token}",
                'User-Agent' => 'DiscordBot (https://github.com/Hagenberg-Jams/jam-engine, 1)',
            ],
        ]);
    }

    public function guildId(): string
    {
        return $this->guild;
    }

    public function channels(): array
    {
        return array_map(self::channel(...), $this->list($this->request('GET', "guilds/{$this->guild}/channels")));
    }

    public function roles(): array
    {
        return array_map(self::role(...), $this->list($this->request('GET', "guilds/{$this->guild}/roles")));
    }

    public function createRole(array $data): array
    {
        return self::role($this->request('POST', "guilds/{$this->guild}/roles", $data));
    }

    public function deleteRole(string $id): void
    {
        $this->request('DELETE', "guilds/{$this->guild}/roles/{$id}");
    }

    public function modifyRole(string $id, array $data): void
    {
        $this->request('PATCH', "guilds/{$this->guild}/roles/{$id}", $data);
    }

    public function createChannel(array $data): array
    {
        return self::channel($this->request('POST', "guilds/{$this->guild}/channels", $data));
    }

    public function modifyChannel(string $id, array $data): void
    {
        $this->request('PATCH', "channels/{$id}", $data);
    }

    public function deleteChannel(string $id): void
    {
        $this->request('DELETE', "channels/{$id}");
    }

    public function setPermission(string $channelId, string $overwriteId, int $type, string $allow, string $deny): void
    {
        $this->request('PUT', "channels/{$channelId}/permissions/{$overwriteId}", ['type' => $type, 'allow' => $allow, 'deny' => $deny]);
    }

    public function searchMembers(string $query): array
    {
        $found = $this->request('GET', "guilds/{$this->guild}/members/search?" . http_build_query(['query' => $query, 'limit' => 20]));

        return array_map(self::member(...), $this->list($found));
    }

    public function memberById(string $userId): ?array
    {
        $data = $this->request('GET', "guilds/{$this->guild}/members/" . rawurlencode($userId), allowMissing: true);

        return $data === null ? null : self::member($data);
    }

    public function addMemberRole(string $userId, string $roleId): void
    {
        $this->request('PUT', "guilds/{$this->guild}/members/{$userId}/roles/{$roleId}");
    }

    public function members(): array
    {
        $members = [];
        $after = '0';
        do {
            $page = array_map(self::member(...), $this->list($this->request('GET', "guilds/{$this->guild}/members?limit=1000&after={$after}")));
            $members = [...$members, ...$page];
            $after = $page === [] ? $after : $page[count($page) - 1]['user']['id'];
        } while (count($page) === 1000);

        return $members;
    }

    public function setRolePositions(array $positions): void
    {
        $this->request('PATCH', "guilds/{$this->guild}/roles", $positions);
    }

    public function botPosition(): int
    {
        $me = $this->request('GET', 'users/@me');
        $roles = $this->memberById(self::string($me['id'] ?? ''))['roles'] ?? [];
        $positions = array_column(array_filter($this->roles(), fn(array $role): bool => in_array($role['id'], $roles, true)), 'position');

        return $positions === [] ? 0 : max($positions);
    }

    /**
     * @param array<mixed>|null $body
     * @return ($allowMissing is true ? array<mixed>|null : array<mixed>)
     */
    protected function request(string $method, string $path, ?array $body = null, bool $allowMissing = false): ?array
    {
        $options = ['headers' => ['X-Audit-Log-Reason' => rawurlencode($this->reason)]];
        if ($body !== null) {
            $options['json'] = $body;
        }

        for ($attempt = 1; ; $attempt++) {
            $response = $this->client->request($method, $path, $options);
            $status = $response->getStatusCode();
            $data = json_decode((string) $response->getBody(), true);
            $data = is_array($data) ? $data : [];

            if ($status === 429 && $attempt < 5) {
                $wait = is_numeric($data['retry_after'] ?? null) ? (float) $data['retry_after'] : 1.0;
                usleep((int) ceil(($wait + 0.1) * 1_000_000));

                continue;
            }

            if ($status === 404 && $allowMissing) {
                return null;
            }

            if ($status >= 400) {
                $message = is_string($data['message'] ?? null) ? $data['message'] : $response->getReasonPhrase();
                $hint = match ($status) {
                    401 => ' Check DISCORD_BOT_TOKEN.',
                    403 => ' The bot needs Administrator, and its role must be above the roles it changes.',
                    404 => ' Check DISCORD_GUILD_ID and that the bot is on the server.',
                    default => '',
                };

                throw new RuntimeException("Discord: {$method} {$path} failed with {$status} ({$message}).{$hint}");
            }

            return $data;
        }
    }

    /**
     * @param array<mixed> $data
     * @return array<int, array<mixed>>
     */
    protected function list(array $data): array
    {
        return array_values(array_filter($data, 'is_array'));
    }

    /**
     * @param array<mixed> $data
     * @return Channel
     */
    public static function channel(array $data): array
    {
        $overwrites = [];
        foreach ((array) ($data['permission_overwrites'] ?? []) as $overwrite) {
            if (is_array($overwrite)) {
                $overwrites[] = [
                    'id' => self::string($overwrite['id'] ?? ''),
                    'type' => self::int($overwrite['type'] ?? 0),
                    'allow' => self::string($overwrite['allow'] ?? '0'),
                    'deny' => self::string($overwrite['deny'] ?? '0'),
                ];
            }
        }

        return [
            'id' => self::string($data['id'] ?? ''),
            'name' => self::string($data['name'] ?? ''),
            'type' => self::int($data['type'] ?? 0),
            'parent_id' => isset($data['parent_id']) ? self::string($data['parent_id']) : null,
            'position' => self::int($data['position'] ?? 0),
            'permission_overwrites' => $overwrites,
        ];
    }

    /**
     * @param array<mixed> $data
     * @return Role
     */
    public static function role(array $data): array
    {
        return [
            'id' => self::string($data['id'] ?? ''),
            'name' => self::string($data['name'] ?? ''),
            'position' => self::int($data['position'] ?? 0),
            'managed' => (bool) ($data['managed'] ?? false),
            'color' => self::int($data['color'] ?? 0),
            'hoist' => (bool) ($data['hoist'] ?? false),
        ];
    }

    /**
     * @param array<mixed> $data
     * @return Member
     */
    public static function member(array $data): array
    {
        $user = is_array($data['user'] ?? null) ? $data['user'] : [];

        return [
            'user' => [
                'id' => self::string($user['id'] ?? ''),
                'username' => self::string($user['username'] ?? ''),
                'global_name' => isset($user['global_name']) ? self::string($user['global_name']) : null,
            ],
            'nick' => isset($data['nick']) ? self::string($data['nick']) : null,
            'roles' => array_values(array_map(self::string(...), (array) ($data['roles'] ?? []))),
        ];
    }

    protected static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    protected static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
