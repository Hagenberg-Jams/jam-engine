<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Commands;

use HagenbergJams\JamEngine\Discord\DiscordApi;
use HagenbergJams\JamEngine\Discord\FakeDiscordApi;
use HagenbergJams\JamEngine\Discord\HttpDiscordApi;
use HagenbergJams\JamEngine\Rooms;
use HagenbergJams\JamEngine\Submission;
use Illuminate\Console\Command;

/**
 * What the jam:discord-* commands share: the connection to the server and the teams of the year.
 *
 * They need DISCORD_BOT_TOKEN and DISCORD_GUILD_ID in .env. With JAM_DISCORD_FAKE=<file>, they use a server in a
 * JSON file instead, see FakeDiscordApi.
 *
 * @phpstan-import-type Step from \HagenbergJams\JamEngine\Discord\Planner
 */
abstract class DiscordCommand extends Command
{
    protected function api(): ?DiscordApi
    {
        $fake = env('JAM_DISCORD_FAKE');
        if (is_string($fake) && $fake !== '') {
            return new FakeDiscordApi($fake);
        }

        $token = env('DISCORD_BOT_TOKEN');
        $guild = env('DISCORD_GUILD_ID');
        if (!is_string($token) || $token === '' || !is_scalar($guild) || (string) $guild === '') {
            $this->error('Set DISCORD_BOT_TOKEN and DISCORD_GUILD_ID in .env, see the README of the engine.');

            return null;
        }

        return new HttpDiscordApi($token, (string) $guild, "{$this->getName()}");
    }

    protected function year(): ?int
    {
        $year = $this->option('year');

        return is_numeric($year) ? (int) $year : Submission::year();
    }

    /**
     * The team names of the year from `_data/teams/{year}.yaml`, the list of the upload page and the rooms.
     *
     * @return array<int, string>|null
     */
    protected function teams(int $year): ?array
    {
        $teams = Rooms::teams($year);
        if ($teams === null || $teams === []) {
            $this->error("No teams in _data/teams/{$year}.yaml.");

            return null;
        }

        return array_column($teams, 'name');
    }

    protected function setting(string $key, string $default): string
    {
        $value = config("jam.discord.{$key}");

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /** @param array<int, Step> $steps */
    protected function showSteps(array $steps): void
    {
        foreach ($steps as $step) {
            $this->line("  - {$step['label']}");
        }
    }

    protected function dryRun(): bool
    {
        return (bool) $this->option('dry-run');
    }
}
