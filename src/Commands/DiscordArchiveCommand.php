<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Commands;

use HagenbergJams\JamEngine\Discord\DiscordApi;
use HagenbergJams\JamEngine\Discord\Names;
use HagenbergJams\JamEngine\Discord\Planner;
use Throwable;

/**
 * After a jam: moves the text channels of the teams to the hidden category `Archive {year}`, and deletes the voice
 * channels, the team roles and the empty team categories. A new archive category takes the permissions of the newest
 * one there is. `--category` archives categories that jam:discord-setup did not create, for example of earlier years.
 */
class DiscordArchiveCommand extends DiscordCommand
{
    protected $signature = 'jam:discord-archive
                            {--year= : Year of the jam, default: the latest}
                            {--category=* : Names of the categories to archive, default: the team categories of the year}
                            {--dry-run : Only show what would change}
                            {--force : Do not ask before changing}';

    protected $description = 'Archive the Discord channels of the teams and delete their voice channels and roles';

    public function handle(): int
    {
        $year = $this->year();
        if ($year === null) {
            $this->error('No jam found in _data/jams.');

            return 1;
        }
        $api = $this->api();
        if ($api === null) {
            return 1;
        }

        $teamsPattern = $this->setting('teams_category', 'Teams {year}');
        $archivePattern = $this->setting('archive_category', 'Archive {year}');
        $keep = array_values(array_filter(array_map(fn(mixed $role): string => is_scalar($role) ? (string) $role : '', (array) config('jam.discord.keep_roles', []))));

        try {
            $channels = $api->channels();
            $sources = array_values(array_filter(array_map(fn(mixed $name): string => is_scalar($name) ? trim((string) $name) : '', (array) $this->option('category'))));
            if ($sources === []) {
                foreach ($channels as $channel) {
                    if ($channel['type'] === DiscordApi::CATEGORY && Names::isCategory($channel['name'], $teamsPattern, $year)) {
                        $sources[] = $channel['name'];
                    }
                }
            }
            if ($sources === []) {
                $this->warn('No category ' . Names::category($teamsPattern, $year) . ' on the server. Give the categories with --category.');

                return 1;
            }

            $plan = Planner::archive($sources, $channels, $api->roles(), $api->guildId(), $archivePattern, $year, $keep);
            foreach ($plan['missing'] as $missing) {
                $this->warn("No category {$missing} on the server.");
            }
            if ($plan['steps'] === []) {
                $this->info('Nothing to archive.');

                return $plan['missing'] === [] ? 0 : 1;
            }

            $this->line(($this->dryRun() ? 'Would change' : 'Changes') . ':');
            $this->showSteps($plan['steps']);
            if ($plan['kept'] !== []) {
                $this->line('Roles named like a team channel that stay (bot roles, keep_roles, organiser roles): ' . implode(', ', $plan['kept']));
            }
            if ($this->dryRun()) {
                return 0;
            }
            if (!$this->option('force') && !$this->confirm('Archive now? Deleted channels and roles cannot be restored.', false)) {
                $this->line('Nothing changed.');

                return 0;
            }

            $categories = [];
            foreach ($channels as $channel) {
                if ($channel['type'] === DiscordApi::CATEGORY) {
                    $categories[$channel['name']] ??= $channel['id'];
                }
            }

            foreach ($plan['steps'] as $step) {
                switch ($step['action']) {
                    case 'category':
                        $categories[$step['name']] = $api->createChannel(['name' => $step['name'], 'type' => DiscordApi::CATEGORY, 'permission_overwrites' => $step['overwrites'] ?? []])['id'];
                        break;
                    case 'move':
                        // Synced with the category, the channel is hidden like it and keeps its messages.
                        $api->modifyChannel($step['id'] ?? '', ['parent_id' => $categories[$step['category'] ?? ''], 'lock_permissions' => true]);
                        break;
                    case 'delete_channel':
                        $api->deleteChannel($step['id'] ?? '');
                        break;
                    case 'delete_role':
                        $api->deleteRole($step['id'] ?? '');
                        break;
                }
            }
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return 1;
        }

        $this->info('Done: ' . count($plan['steps']) . ' changes.');

        return 0;
    }
}
