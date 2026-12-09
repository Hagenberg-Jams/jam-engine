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
 * An entry may hold several names, such as "Nexilon / nexilon", or a user id, see Names::discordCandidates().
 * The CSV may be separated by commas, semicolons or tabs, and only needs a column for the team and one for Discord.
 * `--role` gives everyone in the file one role instead, for example the alumni role from a list of an earlier year.
 *
 * @phpstan-import-type Member from DiscordApi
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
                [$status, $found] = match (true) {
                    $name === null => ['team not in the list', ''],
                    $role === null => ['no role, run jam:discord-setup', ''],
                    default => $this->assign($api, $role['id'], $discord),
                };
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                $rows[] = [$fixed !== null ? $team : ($name ?? $team), $discord, $found, $status];
            }
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return 1;
        }

        $this->table(['Team', 'Discord', 'Member', 'Result'], $rows);
        ksort($counts);
        $this->line(implode(', ', array_map(fn(string $status, int $count): string => "{$count} {$status}", array_keys($counts), $counts)));
        if (array_diff(array_keys($counts), ['assigned', 'has the role', 'would assign']) !== []) {
            $this->line('People who are not found take their role themselves, or an organiser gives it. Run this again once more have joined.');
        }

        return 0;
    }

    /**
     * Gives the role to the member of the entry: the first of its names that fits exactly one member.
     *
     * @return array{0: string, 1: string} The result and the username of the member
     */
    protected function assign(DiscordApi $api, string $roleId, string $discord): array
    {
        $member = null;
        $ambiguous = false;
        foreach (Names::discordCandidates($discord) as $candidate) {
            $matches = $this->find($api, $candidate);
            if (count($matches) === 1) {
                $member = $matches[0];
                break;
            }
            $ambiguous = $ambiguous || $matches !== [];
        }

        if ($member === null) {
            return [$ambiguous ? 'ambiguous' : 'not found on the server', ''];
        }

        $username = $member['user']['username'];
        if (in_array($roleId, $member['roles'], true)) {
            return ['has the role', $username];
        }
        if ($this->dryRun()) {
            return ['would assign', $username];
        }
        $api->addMemberRole($member['user']['id'], $roleId);

        return ['assigned', $username];
    }

    /**
     * The members a name fits: the user id, else the username, which is unique on Discord, else display names and
     * nicknames, which may fit several.
     *
     * @return array<int, Member>
     */
    protected function find(DiscordApi $api, string $name): array
    {
        if (Names::isUserId($name)) {
            $member = $api->memberById($name);

            return $member === null ? [] : [$member];
        }

        $matches = [];
        foreach ($api->searchMembers($name) as $member) {
            if (mb_strtolower($member['user']['username']) === $name) {
                return [$member];
            }
            foreach ([$member['user']['global_name'], $member['nick']] as $shown) {
                if ($shown !== null && mb_strtolower($shown) === $name) {
                    $matches[$member['user']['id']] = $member;
                }
            }
        }

        return array_values($matches);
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
        $start = (int) ftell($handle);
        $line = (string) fgets($handle);
        fseek($handle, $start);
        // Excel saves with semicolons in many languages, a copy from a sheet has tabs.
        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);
        $separator = (string) array_key_first($counts);

        $header = fgetcsv($handle, separator: $separator, escape: '');
        $header = array_map(fn(?string $cell): string => mb_strtolower(trim((string) $cell)), is_array($header) ? $header : []);
        $team = $this->column($header, 'team');
        $discord = $this->column($header, 'discord');
        $status = $this->column($header, 'status');
        if ($team === null || $discord === null) {
            fclose($handle);
            $this->error("{$file} has no columns Team and Discord.");

            return null;
        }

        $people = [];
        while (($row = fgetcsv($handle, separator: $separator, escape: '')) !== false) {
            $name = trim((string) ($row[$team] ?? ''));
            $entry = trim((string) ($row[$discord] ?? ''));
            $state = $status !== null ? mb_strtolower(trim((string) ($row[$status] ?? ''))) : '';
            if ($name !== '' && Names::discordCandidates($entry) !== [] && !in_array($state, ['cancelled', 'declined'], true)) {
                $people[] = [$name, $entry];
            }
        }
        fclose($handle);

        return $people;
    }

    /**
     * The column of the header called $name, or else the first one that holds it, such as "Discord username".
     *
     * @param array<int, string> $header
     */
    protected function column(array $header, string $name): ?int
    {
        $exact = array_search($name, $header, true);
        if ($exact !== false) {
            return $exact;
        }
        foreach ($header as $index => $cell) {
            if (str_contains($cell, $name)) {
                return $index;
            }
        }

        return null;
    }
}
