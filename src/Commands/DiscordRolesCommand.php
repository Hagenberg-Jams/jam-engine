<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Commands;

use HagenbergJams\JamEngine\Discord\DiscordApi;
use HagenbergJams\JamEngine\Discord\Names;
use HagenbergJams\JamEngine\Discord\Planner;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gives the people of each team its role on Discord, by the Discord names in the registrations. It reads the CSV
 * export of the admin page of the registrations, which stays in `_input/` and out of the repo. People it cannot find
 * on the server take their role themselves, for example with reaction roles. A second run only adds missing roles.
 * `--role` gives everyone in the file one role instead, for example the alumni role from a list of an earlier year.
 */
class DiscordRolesCommand extends DiscordCommand
{
    protected $signature = 'jam:discord-roles
                            {--year= : Year of the jam, default: the latest}
                            {--csv= : The CSV export of the registrations, default: _input/registrations-{year}.csv}
                            {--role= : Give everyone in the file this role instead of the role of their team}
                            {--dry-run : Only show what would change}';

    protected $description = 'Give the people of each team its Discord role, by the Discord names of the registrations';

    public function handle(): int
    {
        $option = $this->option('role');
        $fixed = is_string($option) && $option !== '' ? $option : null;

        // With --role, the teams do not matter, so a list of an earlier year works without its teams file.
        $year = $this->year();
        $teams = $year !== null && $fixed === null ? $this->teams($year) : [];
        if ($year === null || $teams === null) {
            return 1;
        }

        $csv = $this->option('csv');
        $file = is_string($csv) && $csv !== '' ? $csv : base_path("_input/registrations-{$year}.csv");
        $people = $this->read($file);
        if ($people === null) {
            return 1;
        }

        $api = $this->api();
        if ($api === null) {
            return 1;
        }

        $teamNames = [];
        foreach ($teams as $team) {
            $teamNames[Str::slug($team)] = Names::team($team);
        }

        $rows = [];
        $counts = [];
        try {
            $roles = $api->roles();
            if ($fixed !== null && Planner::byName($roles, $fixed) === null) {
                $this->error("No role {$fixed} on the server.");

                return 1;
            }
            foreach ($people as [$team, $discord]) {
                $name = $fixed ?? $teamNames[Str::slug($team)] ?? null;
                $role = $name !== null ? Planner::byName($roles, $name) : null;
                $status = match (true) {
                    $name === null => 'team not in the list',
                    $role === null => 'no role, run jam:discord-setup',
                    default => $this->assign($api, $role['id'], Names::discord($discord)),
                };
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                $rows[] = [$fixed !== null ? $team : ($name ?? $team), $discord, $status];
            }
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return 1;
        }

        $this->table(['Team', 'Discord', 'Result'], $rows);
        ksort($counts);
        $this->line(implode(', ', array_map(fn(string $status, int $count): string => "{$count} {$status}", array_keys($counts), $counts)));
        if (array_diff(array_keys($counts), ['assigned', 'has the role', 'would assign']) !== []) {
            $this->line('People who are not found take their role themselves, or an organiser gives it. Run this again once more have joined.');
        }

        return 0;
    }

    protected function assign(DiscordApi $api, string $roleId, string $discord): string
    {
        $matches = [];
        foreach ($api->searchMembers($discord) as $member) {
            if (mb_strtolower($member['user']['username']) === $discord) {
                // The username is unique on Discord, so it wins over display names.
                $matches = [$member];
                break;
            }
            foreach ([$member['user']['global_name'], $member['nick']] as $name) {
                if ($name !== null && mb_strtolower($name) === $discord) {
                    $matches[$member['user']['id']] = $member;
                }
            }
        }

        if ($matches === []) {
            return 'not found on the server';
        }
        if (count($matches) > 1) {
            return 'ambiguous';
        }

        $member = array_values($matches)[0];
        if (in_array($roleId, $member['roles'], true)) {
            return 'has the role';
        }
        if ($this->dryRun()) {
            return 'would assign';
        }
        $api->addMemberRole($member['user']['id'], $roleId);

        return 'assigned';
    }

    /**
     * Team and Discord name of each person with a Discord name in a registration that is not cancelled.
     *
     * @return array<int, array{0: string, 1: string}>|null
     */
    protected function read(string $file): ?array
    {
        $handle = is_file($file) ? fopen($file, 'r') : false;
        if ($handle === false) {
            $this->error("{$file} not found. Export the CSV on the admin page of the registrations and save it there, or give --csv.");

            return null;
        }

        // The export starts with a byte order mark for Excel, which would hide the quotes of the first cell.
        if (fread($handle, 3) !== "\u{FEFF}") {
            rewind($handle);
        }
        $header = fgetcsv($handle, escape: '');
        $header = array_map(fn(?string $cell): string => mb_strtolower(trim((string) $cell)), is_array($header) ? $header : []);
        $columns = array_flip($header);
        if (!isset($columns['team'], $columns['discord'])) {
            fclose($handle);
            $this->error("{$file} has no columns Team and Discord.");

            return null;
        }

        $people = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $team = trim((string) ($row[$columns['team']] ?? ''));
            $discord = trim((string) ($row[$columns['discord']] ?? ''));
            $status = isset($columns['status']) ? trim((string) ($row[$columns['status']] ?? '')) : '';
            if ($team !== '' && Names::discord($discord) !== '' && $status !== 'cancelled') {
                $people[] = [$team, $discord];
            }
        }
        fclose($handle);

        return $people;
    }
}
