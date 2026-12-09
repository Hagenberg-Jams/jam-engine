<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Discord;

/**
 * Works out what the jam:discord-* commands change, from the teams and the current state of the server. It changes
 * nothing itself: the commands show the steps (--dry-run) and carry them out. Steps name roles and categories, not
 * ids, because they may not exist before the run.
 *
 * @phpstan-import-type Channel from DiscordApi
 * @phpstan-import-type Role from DiscordApi
 * @phpstan-import-type Overwrite from DiscordApi
 * @phpstan-type Step array{action: string, label: string, name: string, id?: string, category?: string, role?: string, allow?: int, type?: int, overwrites?: array<int, Overwrite>}
 */
class Planner
{
    /**
     * Each team gets a role, a text and a voice channel in the category of the year, and its role moderates both
     * channels. What exists already (by name) is kept, a missing permission is added.
     *
     * @param array<int, string> $teams Team names
     * @param array<int, Channel> $channels
     * @param array<int, Role> $roles
     * @return array<int, Step>
     */
    public static function setup(array $teams, array $channels, array $roles, string $categoryPattern, int $year, bool $hoist = false): array
    {
        $steps = [];
        $categories = [];
        foreach ($channels as $channel) {
            if ($channel['type'] === DiscordApi::CATEGORY && Names::isCategory($channel['name'], $categoryPattern, $year)) {
                $categories[$channel['id']] = $channel['name'];
            }
        }
        $inYear = array_values(array_filter($channels, fn(array $channel): bool => isset($categories[(string) $channel['parent_id']])));
        $planned = array_flip($categories);
        $perCategory = intdiv(Names::CHANNELS_PER_CATEGORY, 2);

        foreach (array_values($teams) as $index => $team) {
            $name = Names::team($team);
            $text = Names::text($team);
            $category = Names::category($categoryPattern, $year, intdiv($index, $perCategory));
            $role = self::byName($roles, $name);

            if ($role === null) {
                $steps[] = ['action' => 'role', 'label' => "Create role {$name}" . ($hoist ? ' (shown separately)' : ''), 'name' => $name];
            }

            foreach ([[DiscordApi::TEXT, $text, Permissions::teamText(), "#{$text}"], [DiscordApi::VOICE, $name, Permissions::teamVoice(), "voice channel {$name}"]] as [$type, $channelName, $allow, $label]) {
                $channel = self::channel($inYear, $type, $channelName);
                if ($channel === null) {
                    if (!isset($planned[$category])) {
                        $planned[$category] = '';
                        $steps[] = ['action' => 'category', 'label' => "Create category {$category}", 'name' => $category];
                    }
                    $steps[] = ['action' => 'channel', 'label' => "Create {$label} in {$category}", 'name' => $channelName, 'type' => $type, 'category' => $category, 'role' => $name, 'allow' => $allow];

                    continue;
                }

                $overwrite = $role === null ? null : self::overwrite($channel, $role['id']);
                if ($overwrite === null || !Permissions::contains($overwrite['allow'], $allow)) {
                    $steps[] = ['action' => 'permission', 'label' => "Let {$name} moderate {$label}", 'name' => $channel['name'], 'id' => $channel['id'], 'role' => $name, 'allow' => $allow | (int) ($overwrite['allow'] ?? 0)];
                }
            }
        }

        return $steps;
    }

    /**
     * Moves the text channels of the source categories to the hidden archive category of the year, deletes their
     * voice channels, the roles of the teams and the empty source categories. A missing archive category takes the
     * permissions of the newest archive category there is, so it is hidden the same way.
     *
     * A role counts as a team role when its name is the name of one of the channels, for example "Pixel Pirates"
     * for #pixel-pirates. Managed roles (bots), @everyone, the roles in $keep and the roles in the permissions of
     * the categories stay.
     *
     * @param array<int, string> $sources Names of the categories to archive
     * @param array<int, Channel> $channels
     * @param array<int, Role> $roles
     * @param array<int, string> $keep Role names that are never deleted
     * @return array{steps: array<int, Step>, kept: array<int, string>, missing: array<int, string>}
     */
    public static function archive(array $sources, array $channels, array $roles, string $guildId, string $archivePattern, int $year, array $keep = []): array
    {
        $steps = [];
        $kept = [];
        $byName = [];
        foreach ($channels as $channel) {
            if ($channel['type'] === DiscordApi::CATEGORY) {
                $byName[$channel['name']] ??= $channel;
            }
        }

        $sourceCategories = [];
        $missing = [];
        foreach ($sources as $source) {
            if (isset($byName[$source])) {
                $sourceCategories[$byName[$source]['id']] = $byName[$source];
            } else {
                $missing[] = $source;
            }
        }

        $children = array_values(array_filter($channels, fn(array $channel): bool => isset($sourceCategories[(string) $channel['parent_id']])));
        usort($children, fn(array $a, array $b): int => [$a['parent_id'], $a['position']] <=> [$b['parent_id'], $b['position']]);
        $texts = array_values(array_filter($children, fn(array $channel): bool => !in_array($channel['type'], [DiscordApi::VOICE, DiscordApi::STAGE], true)));
        $voices = array_values(array_filter($children, fn(array $channel): bool => in_array($channel['type'], [DiscordApi::VOICE, DiscordApi::STAGE], true)));

        // The archive categories of the year that exist, with the channels they hold, and the newest of another year.
        $targets = [];
        $template = null;
        foreach ($channels as $channel) {
            if ($channel['type'] !== DiscordApi::CATEGORY || isset($sourceCategories[$channel['id']])) {
                continue;
            }
            if (Names::isCategory($channel['name'], $archivePattern, $year)) {
                $targets[$channel['name']] = count(array_filter($channels, fn(array $child): bool => $child['parent_id'] === $channel['id']));
            } elseif (($found = Names::categoryYear($channel['name'], $archivePattern)) !== null && $found !== $year
                && ($template === null || $found > $template[0])) {
                $template = [$found, $channel];
            }
        }
        $overwrites = $template !== null
            ? $template[1]['permission_overwrites']
            : [['id' => $guildId, 'type' => 0, 'allow' => '0', 'deny' => (string) Permissions::VIEW_CHANNEL]];

        $index = 0;
        foreach ($texts as $channel) {
            while (($targets[$name = Names::category($archivePattern, $year, $index)] ?? 0) >= Names::CHANNELS_PER_CATEGORY) {
                $index++;
            }
            if (!isset($targets[$name])) {
                $from = $template !== null ? " with the permissions of {$template[1]['name']}" : ', hidden from @everyone';
                $steps[] = ['action' => 'category', 'label' => "Create category {$name}{$from}", 'name' => $name, 'overwrites' => $overwrites];
                $targets[$name] = 0;
            }
            $targets[$name]++;
            $steps[] = ['action' => 'move', 'label' => "Move #{$channel['name']} to {$name}", 'name' => $channel['name'], 'id' => $channel['id'], 'category' => $name];
        }

        foreach ($voices as $channel) {
            $steps[] = ['action' => 'delete_channel', 'label' => "Delete voice channel {$channel['name']}", 'name' => $channel['name'], 'id' => $channel['id']];
        }

        // Roles in the permissions of a category belong to the organisers, not to a team.
        $protected = [$guildId];
        foreach ([...array_values($sourceCategories), ...($template !== null ? [$template[1]] : [])] as $category) {
            $protected = [...$protected, ...array_column($category['permission_overwrites'], 'id')];
        }
        $keepKeys = array_map(fn(string $role): string => mb_strtolower($role), $keep);
        $teamKeys = array_flip(array_filter(array_map(fn(array $channel): string => Names::key($channel['name']), $children)));

        foreach ($roles as $role) {
            if (!isset($teamKeys[Names::key($role['name'])])) {
                continue;
            }
            if ($role['managed'] || in_array($role['id'], $protected, true) || in_array(mb_strtolower($role['name']), $keepKeys, true)) {
                $kept[] = $role['name'];

                continue;
            }
            $steps[] = ['action' => 'delete_role', 'label' => "Delete role {$role['name']}", 'name' => $role['name'], 'id' => $role['id']];
        }

        foreach ($sourceCategories as $category) {
            $steps[] = ['action' => 'delete_channel', 'label' => "Delete the empty category {$category['name']}", 'name' => $category['name'], 'id' => $category['id']];
        }

        return ['steps' => $steps, 'kept' => $kept, 'missing' => $missing];
    }

    /**
     * @param array<int, Role> $roles
     * @return Role|null
     */
    public static function byName(array $roles, string $name): ?array
    {
        foreach ($roles as $role) {
            if ($role['name'] === $name) {
                return $role;
            }
        }

        return null;
    }

    /**
     * @param array<int, Channel> $channels
     * @return Channel|null
     */
    protected static function channel(array $channels, int $type, string $name): ?array
    {
        foreach ($channels as $channel) {
            if ($channel['type'] === $type && $channel['name'] === $name) {
                return $channel;
            }
        }

        return null;
    }

    /**
     * @param Channel $channel
     * @return Overwrite|null
     */
    protected static function overwrite(array $channel, string $id): ?array
    {
        foreach ($channel['permission_overwrites'] as $overwrite) {
            if ($overwrite['id'] === $id) {
                return $overwrite;
            }
        }

        return null;
    }
}
