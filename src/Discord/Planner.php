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
 * @phpstan-import-type Member from DiscordApi
 * @phpstan-type Step array{action: string, label: string, name: string, id?: string, category?: string, role?: string, allow?: int, type?: int, color?: int, hoist?: bool, overwrites?: array<int, Overwrite>}
 */
class Planner
{
    /**
     * Each team gets a role, a text and a voice channel in the category of the year, and its role moderates both
     * channels. What exists already (by name) is kept, a missing permission is added.
     *
     * A role gets the color of the team, see Names::color(). A role that exists keeps the color it has, only a role
     * without one gets it. With $hoist, the member list shows each team separately, without it under online members:
     * a role that exists is changed to match.
     *
     * @param array<int, string> $teams Team names
     * @param array<int, Channel> $channels
     * @param array<int, Role> $roles
     * @param array<int, string> $palette Colors to go round, default: a color of its own for each team
     * @return array<int, Step>
     */
    public static function setup(array $teams, array $channels, array $roles, string $categoryPattern, int $year, bool $hoist = true, array $palette = []): array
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

            $color = Names::color($index, $palette);
            $hex = sprintf('#%06X', $color);
            if ($role === null) {
                $steps[] = ['action' => 'role', 'label' => "Create role {$name} in {$hex}" . ($hoist ? ' (shown separately)' : ''), 'name' => $name, 'color' => $color];
            } else {
                $change = [];
                $labels = [];
                if ($role['color'] === 0) {
                    $change['color'] = $color;
                    $labels[] = "color it {$hex}";
                }
                if ($role['hoist'] !== $hoist) {
                    $change['hoist'] = $hoist;
                    $labels[] = $hoist ? 'show it separately' : 'show it under online members';
                }
                if ($change !== []) {
                    $steps[] = ['action' => 'update_role', 'label' => "Role {$name}: " . implode(', ', $labels), 'name' => $name, 'id' => $role['id'], ...$change];
                }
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
     * Before the team roles go, every member of a team gets the role $alumni, if given: a badge for former
     * participants. A member gets it once, also with several team roles.
     *
     * @param array<int, string> $keep Role names that are never deleted
     * @param array<int, Member> $members
     * @return array{steps: array<int, Step>, kept: array<int, string>, missing: array<int, string>}
     */
    public static function archive(array $sources, array $channels, array $roles, string $guildId, string $archivePattern, int $year, array $keep = [], array $members = [], ?string $alumni = null): array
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
                $missing[] = "category {$source}";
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

        $alumniRole = $alumni !== null && $alumni !== '' ? self::byName($roles, $alumni) : null;
        if ($alumni !== null && $alumni !== '' && $alumniRole === null) {
            $missing[] = "role {$alumni}";
        }
        if ($alumniRole !== null) {
            $protected[] = $alumniRole['id'];
        }

        $deleted = [];
        foreach ($roles as $role) {
            if (!isset($teamKeys[Names::key($role['name'])])) {
                continue;
            }
            if ($role['managed'] || in_array($role['id'], $protected, true) || in_array(mb_strtolower($role['name']), $keepKeys, true)) {
                $kept[] = $role['name'];

                continue;
            }
            $deleted[$role['id']] = ['action' => 'delete_role', 'label' => "Delete role {$role['name']}", 'name' => $role['name'], 'id' => $role['id']];
        }

        if ($alumniRole !== null) {
            foreach ($members as $member) {
                if (array_intersect($member['roles'], array_keys($deleted)) !== [] && !in_array($alumniRole['id'], $member['roles'], true)) {
                    $name = $member['nick'] ?? $member['user']['global_name'] ?? $member['user']['username'];
                    $steps[] = ['action' => 'add_role', 'label' => "Give {$alumniRole['name']} to {$name} ({$member['user']['username']})", 'name' => $member['user']['username'], 'id' => $member['user']['id'], 'role' => $alumniRole['id']];
                }
            }
        }
        $steps = [...$steps, ...array_values($deleted)];

        foreach ($sourceCategories as $category) {
            $steps[] = ['action' => 'delete_channel', 'label' => "Delete the empty category {$category['name']}", 'name' => $category['name'], 'id' => $category['id']];
        }

        return ['steps' => $steps, 'kept' => $kept, 'missing' => $missing];
    }

    /**
     * New positions that put the team roles right above the role $below, the first team on top, for example above a
     * role of former participants. Only roles below the bot move, onto the positions they hold now, because a bot
     * cannot move roles above its own. Empty when the order is right or $below does not exist, null when the roles
     * below the bot have no room to be sorted (gaps and duplicates of positions are kept).
     *
     * @param array<int, Role> $roles
     * @param array<int, string> $teams
     * @return array<int, array{id: string, position: int}>|null
     */
    public static function rolePositions(array $roles, array $teams, string $below, int $botPosition): ?array
    {
        $anchor = self::byName($roles, $below);
        if ($anchor === null) {
            return [];
        }

        $teamRoles = [];
        foreach ($teams as $team) {
            $role = self::byName($roles, Names::team($team));
            if ($role !== null && $role['id'] !== $anchor['id']) {
                $teamRoles[$role['id']] = $role;
            }
        }

        // The roles the bot can move, from the bottom up, in the order Discord shows them.
        $movable = array_values(array_filter($roles, fn(array $role): bool => $role['position'] > 0 && $role['position'] < $botPosition));
        usort($movable, fn(array $a, array $b): int => [$a['position'], strlen($a['id']), $a['id']] <=> [$b['position'], strlen($b['id']), $b['id']]);
        if ($teamRoles === [] || !in_array($anchor['id'], array_column($movable, 'id'), true)
            || count(array_intersect_key($teamRoles, array_flip(array_column($movable, 'id')))) !== count($teamRoles)) {
            return $teamRoles === [] ? [] : null;
        }

        $order = [];
        foreach ($movable as $role) {
            if (isset($teamRoles[$role['id']])) {
                continue;
            }
            $order[] = $role;
            if ($role['id'] === $anchor['id']) {
                $order = [...$order, ...array_reverse(array_values($teamRoles))];
            }
        }

        // The positions there are, made strictly increasing so that the order is clear.
        $positions = [];
        $last = 0;
        foreach (array_column($movable, 'position') as $position) {
            $last = max($position, $last + 1);
            $positions[] = $last;
        }
        if ($last >= $botPosition) {
            return null;
        }

        $changes = [];
        foreach ($order as $index => $role) {
            if ($role['position'] !== $positions[$index]) {
                $changes[] = ['id' => $role['id'], 'position' => $positions[$index]];
            }
        }

        // Duplicates of positions can hide a wrong order, so the whole order is sent once anything moves.
        if ($changes !== []) {
            $changes = array_map(fn(array $role, int $index): array => ['id' => $role['id'], 'position' => $positions[$index]], $order, array_keys($order));
        }

        return $changes;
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
