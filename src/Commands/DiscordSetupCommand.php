<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Commands;

use HagenbergJams\JamEngine\Discord\DiscordApi;
use HagenbergJams\JamEngine\Discord\Names;
use HagenbergJams\JamEngine\Discord\Planner;
use Throwable;

/**
 * Gives each team of `_data/teams/{year}.yaml` a role, a text and a voice channel on Discord, in the category
 * `Teams {year}`. Everyone can use every team channel, the team moderates its own. A second run only adds what is
 * missing. With `discord.alumni_role`, the team roles are sorted right above that role. At the end it lists an emoji
 * per role for reaction roles, for example with MEE6.
 *
 * @phpstan-import-type Overwrite from DiscordApi
 */
class DiscordSetupCommand extends DiscordCommand
{
    /** Discord allows 20 different reactions on a message. */
    protected const REACTIONS_PER_MESSAGE = 20;

    protected $signature = 'jam:discord-setup
                            {--year= : Year of the jam, default: the latest}
                            {--dry-run : Only show what would change}';

    protected $description = 'Create a role, a text and a voice channel on Discord for each team';

    public function handle(): int
    {
        $year = $this->year();
        $teams = $year !== null ? $this->teams($year) : null;
        $api = $teams !== null ? $this->api() : null;
        if ($year === null || $teams === null || $api === null) {
            return 1;
        }

        $pattern = $this->setting('teams_category', 'Teams {year}');
        $hoist = (bool) config('jam.discord.hoist_roles', true);
        $palette = array_values(array_map(fn(mixed $color): string => is_scalar($color) ? (string) $color : '', (array) config('jam.discord.role_colors', [])));

        try {
            $channels = $api->channels();
            $roles = $api->roles();
            $steps = Planner::setup($teams, $channels, $roles, $pattern, $year, $hoist, $palette);

            if ($steps === []) {
                $this->info(count($teams) . " teams, everything is set up on Discord.");
            } else {
                $this->line(($this->dryRun() ? 'Would change' : 'Changes') . ':');
                $this->showSteps($steps);
            }

            if (!$this->dryRun() && $steps !== []) {
                $roleIds = array_column($roles, 'id', 'name');
                $categories = [];
                foreach ($channels as $channel) {
                    if ($channel['type'] === DiscordApi::CATEGORY && Names::isCategory($channel['name'], $pattern, $year)) {
                        $categories[$channel['name']] = $channel;
                    }
                }

                foreach ($steps as $step) {
                    switch ($step['action']) {
                        case 'role':
                            $roleIds[$step['name']] = $api->createRole(['name' => $step['name'], 'mentionable' => true, 'hoist' => $hoist, 'permissions' => '0', 'color' => $step['color'] ?? 0])['id'];
                            break;
                        case 'update_role':
                            $api->modifyRole($step['id'] ?? '', array_intersect_key($step, ['color' => 0, 'hoist' => 0]));
                            break;
                        case 'category':
                            $categories[$step['name']] = $api->createChannel(['name' => $step['name'], 'type' => DiscordApi::CATEGORY]);
                            break;
                        case 'channel':
                            $category = $categories[$step['category'] ?? ''];
                            // The permissions of the category plus the team, so everyone keeps what the category allows.
                            $overwrites = array_values(array_filter($category['permission_overwrites'], fn(array $overwrite): bool => $overwrite['id'] !== $roleIds[$step['role'] ?? '']));
                            $overwrites[] = ['id' => $roleIds[$step['role'] ?? ''], 'type' => 0, 'allow' => (string) ($step['allow'] ?? 0), 'deny' => '0'];
                            $api->createChannel(['name' => $step['name'], 'type' => $step['type'] ?? DiscordApi::TEXT, 'parent_id' => $category['id'], 'permission_overwrites' => $overwrites]);
                            break;
                        case 'permission':
                            $api->setPermission($step['id'] ?? '', $roleIds[$step['role'] ?? ''], 0, (string) ($step['allow'] ?? 0), '0');
                            break;
                    }
                }
                $this->info('Done: ' . count($steps) . ' changes.');
            }

            $this->sortRoles($api, $teams);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return 1;
        }

        $this->reactionRoles($teams);

        return 0;
    }

    /**
     * Puts the team roles right above the alumni role, so that the member list shows this year's teams first.
     *
     * @param array<int, string> $teams
     */
    protected function sortRoles(DiscordApi $api, array $teams): void
    {
        $alumni = $this->setting('alumni_role', '');
        if ($alumni === '') {
            return;
        }

        $positions = Planner::rolePositions($api->roles(), $teams, $alumni, $api->botPosition());
        if ($positions === null) {
            $this->warn("The team roles cannot be sorted above {$alumni}: drag the role of the bot higher in the server settings and run this again.");
        } elseif ($positions !== []) {
            $this->line(($this->dryRun() ? 'Would sort' : 'Sorting') . " the team roles above {$alumni}.");
            if (!$this->dryRun()) {
                $api->setRolePositions($positions);
            }
        }
    }

    /**
     * The emoji of each role, for reaction roles in a bot such as MEE6, in messages of at most 20 reactions.
     *
     * @param array<int, string> $teams
     */
    protected function reactionRoles(array $teams): void
    {
        $this->newLine();
        $this->line('<comment>Reaction roles</comment> (for example in the MEE6 dashboard, one message per block):');
        foreach (array_chunk(array_values($teams), self::REACTIONS_PER_MESSAGE, true) as $number => $chunk) {
            $this->newLine();
            $this->line('Message ' . ($number + 1) . ':');
            foreach ($chunk as $index => $team) {
                $this->line('  ' . Names::emoji($index) . '  ' . Names::team($team));
            }
        }
    }
}
