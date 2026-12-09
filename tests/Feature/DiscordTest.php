<?php

declare(strict_types=1);

/** A site with teams for 2026, and a fake Discord server in a JSON file. */
function discordSite(array $server = []): array
{
    $site = fixtureCopy('animation');
    mkdir("{$site}/_data/teams", 0755, true);
    file_put_contents("{$site}/_data/teams/2026.yaml", "teams:\n  - name: \"Pixel Pirates\"\n    people: 3\n  - name: \"Santa's Reindeers\"\n    people: 0\n");

    $file = "{$site}/discord.json";
    file_put_contents($file, json_encode(['guild_id' => '1', ...$server]));

    return [$site, $file];
}

/** @return array<string, mixed> */
function discordState(string $file): array
{
    return json_decode((string) file_get_contents($file), true);
}

it('sets up a role and two channels per team, and changes nothing on a second run', function (): void {
    [$site, $file] = discordSite();

    $dry = runHyde($site, 'jam:discord-setup --dry-run', ['JAM_DISCORD_FAKE' => $file]);
    expect($dry->getExitCode())->toBe(0, $dry->getOutput() . $dry->getErrorOutput())
        ->and($dry->getOutput())->toContain('Create #santas-reindeers in Teams 2026')
        ->and(discordState($file))->not->toHaveKey('log');

    $run = runHyde($site, 'jam:discord-setup', ['JAM_DISCORD_FAKE' => $file]);
    $state = discordState($file);
    expect($run->getExitCode())->toBe(0, $run->getOutput() . $run->getErrorOutput())
        ->and(array_column($state['channels'], 'name'))->toBe(['Teams 2026', 'pixel-pirates', 'Pixel Pirates', 'santas-reindeers', "Santa's Reindeers"])
        ->and(array_column($state['roles'], 'name'))->toBe(['@everyone', 'Pixel Pirates', "Santa's Reindeers"])
        ->and($state['roles'][1]['color'])->toBeGreaterThan(0)->not->toBe($state['roles'][2]['color'])
        ->and($state['roles'][1]['hoist'])->toBeTrue()
        ->and($state['channels'][1]['parent_id'])->toBe($state['channels'][0]['id'])
        ->and($state['channels'][1]['permission_overwrites'][0]['id'])->toBe($state['roles'][1]['id'])
        ->and($run->getOutput())->toContain('Message 1:')->toContain("🇧  Santa's Reindeers");

    $again = runHyde($site, 'jam:discord-setup', ['JAM_DISCORD_FAKE' => $file]);
    expect($again->getOutput())->toContain('2 teams, everything is set up on Discord.')
        ->and(discordState($file)['log'])->toHaveCount(count($state['log']));
});

it('gives people their team role by the Discord name of the registration', function (): void {
    $member = fn(string $id, string $username, ?string $global = null): array => ['user' => ['id' => $id, 'username' => $username, 'global_name' => $global], 'nick' => null, 'roles' => []];
    [$site, $file] = discordSite(['members' => [
        $member('501', 'pixelpete'),
        $member('502', 'anna', 'Rudolph'),
        $member('503', 'sam1', 'Sam'),
        $member('504', 'sam2', 'Sam'),
    ]]);
    runHyde($site, 'jam:discord-setup', ['JAM_DISCORD_FAKE' => $file]);
    mkdir("{$site}/_input");
    file_put_contents("{$site}/_input/registrations-2026.csv", "\u{FEFF}" . implode("\r\n", [
        '"Team","Status","Placement","Real name","Shown as","Remote","Programme","Discord","Contact"',
        '"Pixel Pirates","confirmed","onsite","Peter","Pete","no","","@PixelPete","a@example.test"',
        '"Santa\'s Reindeers","pending","remote","Anna","Anna","yes","","rudolph","b@example.test"',
        '"Santa\'s Reindeers","pending","remote","Sam","Sam","yes","","Sam","b@example.test"',
        '"Pixel Pirates","confirmed","onsite","Nobody","Nobody","no","","ghost","a@example.test"',
        '"Pixel Pirates","confirmed","onsite","No Discord","No Discord","no","","","a@example.test"',
        '"Old Team","cancelled","onsite","Old","Old","no","","pixelpete","c@example.test"',
        '"Renamed Team","confirmed","onsite","Renamed","Renamed","no","","sam1","d@example.test"',
    ]) . "\r\n");

    $dry = runHyde($site, 'jam:discord-roles --dry-run', ['JAM_DISCORD_FAKE' => $file]);
    expect($dry->getOutput())->toContain('2 would assign');

    $run = runHyde($site, 'jam:discord-roles', ['JAM_DISCORD_FAKE' => $file]);
    $state = discordState($file);
    $roles = array_column($state['roles'], 'id', 'name');
    $byId = [];
    foreach ($state['members'] as $entry) {
        $byId[$entry['user']['id']] = $entry['roles'];
    }

    expect($run->getExitCode())->toBe(0, $run->getOutput() . $run->getErrorOutput())
        ->and($byId['501'])->toBe([$roles['Pixel Pirates']])
        ->and($byId['502'])->toBe([$roles["Santa's Reindeers"]])
        ->and($byId['503'])->toBe([])
        ->and($run->getOutput())->toContain('2 assigned')->toContain('1 ambiguous')->toContain('1 not found on the server')->toContain('1 team not in the list');

    $again = runHyde($site, 'jam:discord-roles', ['JAM_DISCORD_FAKE' => $file]);
    expect($again->getOutput())->toContain('2 has the role');
});

it('reads several names in one entry, user ids and a CSV with semicolons', function (): void {
    $member = fn(string $id, string $username, ?string $global = null): array => ['user' => ['id' => $id, 'username' => $username, 'global_name' => $global], 'nick' => null, 'roles' => []];
    [$site, $file] = discordSite(['members' => [
        $member('501', 'nexilon', 'Nexilon'),
        $member('123456789012345678', 'marlor'),
        $member('503', 'pete', 'Pete'),
    ]]);
    runHyde($site, 'jam:discord-setup', ['JAM_DISCORD_FAKE' => $file]);
    file_put_contents("{$site}/people.csv", implode("\n", [
        'Team name;Discord username;Status',
        'Pixel Pirates;Nexilon / nexilon;confirmed',
        'Pixel Pirates;Marlor - 123456789012345678;confirmed',
        "Santa's Reindeers;Pete (unknown_handle);pending",
        "Santa's Reindeers;Ghost / ghost;pending",
        "Santa's Reindeers;pete;declined",
    ]));

    $run = runHyde($site, "jam:discord-roles --csv={$site}/people.csv", ['JAM_DISCORD_FAKE' => $file]);
    $roles = array_column(discordState($file)['roles'], 'id', 'name');
    expect($run->getExitCode())->toBe(0, $run->getOutput() . $run->getErrorOutput())
        ->and($run->getOutput())->toContain('3 assigned')->toContain('1 not found on the server')->toContain('marlor')
        ->and(array_column(discordState($file)['members'], 'roles'))->toBe([[$roles['Pixel Pirates']], [$roles['Pixel Pirates']], [$roles["Santa's Reindeers"]]]);
});

it('archives the team channels of a year and deletes voice channels and roles', function (): void {
    [$site, $file] = discordSite(['channels' => [
        ['id' => '3', 'name' => 'Archive 2024', 'type' => 4, 'parent_id' => null, 'position' => 0, 'permission_overwrites' => [['id' => '1', 'type' => 0, 'allow' => '0', 'deny' => '1024']]],
    ]]);
    runHyde($site, 'jam:discord-setup', ['JAM_DISCORD_FAKE' => $file]);

    $dry = runHyde($site, 'jam:discord-archive --dry-run', ['JAM_DISCORD_FAKE' => $file]);
    expect($dry->getOutput())->toContain('Create category Archive 2026 with the permissions of Archive 2024')
        ->and(array_column(discordState($file)['channels'], 'name'))->toContain('Teams 2026');

    $run = runHyde($site, 'jam:discord-archive --force', ['JAM_DISCORD_FAKE' => $file]);
    $state = discordState($file);
    $archive = array_values(array_filter($state['channels'], fn(array $channel): bool => $channel['name'] === 'Archive 2026'))[0];

    expect($run->getExitCode())->toBe(0, $run->getOutput() . $run->getErrorOutput())
        ->and(array_column($state['channels'], 'name'))->toBe(['Archive 2024', 'pixel-pirates', 'santas-reindeers', 'Archive 2026'])
        ->and($state['channels'][1]['parent_id'])->toBe($archive['id'])
        ->and($state['channels'][1]['permission_overwrites'])->toBe($archive['permission_overwrites'])
        ->and($archive['permission_overwrites'][0]['deny'])->toBe('1024')
        ->and(array_column($state['roles'], 'name'))->toBe(['@everyone']);
});

it('asks for the bot token without the fake server', function (): void {
    [$site] = discordSite();

    $process = runHyde($site, 'jam:discord-setup', ['DISCORD_BOT_TOKEN' => '', 'DISCORD_GUILD_ID' => '']);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput() . $process->getErrorOutput())->toContain('Set DISCORD_BOT_TOKEN and DISCORD_GUILD_ID');
});

it('gives one role to everyone in a list of an earlier year, and the alumni role to the teams when archiving', function (): void {
    $member = fn(string $id, string $username): array => ['user' => ['id' => $id, 'username' => $username, 'global_name' => null], 'nick' => null, 'roles' => []];
    [$site, $file] = discordSite([
        'roles' => [['id' => '9', 'name' => 'Alumni', 'position' => 1]],
        'members' => [$member('501', 'der.kek'), $member('502', 'pixelpete')],
    ]);
    file_put_contents("{$site}/alumni.csv", "Team,Discord
Big Duck Energy,der.kek
Big Duck Energy,aletob
");

    // Without a teams file for 2025: --role does not need the teams.
    $run = runHyde($site, "jam:discord-roles --year=2025 --role=Alumni --csv={$site}/alumni.csv", ['JAM_DISCORD_FAKE' => $file]);
    expect($run->getExitCode())->toBe(0, $run->getOutput() . $run->getErrorOutput())
        ->and($run->getOutput())->toContain('1 assigned')->toContain('1 not found on the server')
        ->and(discordState($file)['members'][0]['roles'])->toBe(['9']);

    $missing = runHyde($site, "jam:discord-roles --role=Nope --csv={$site}/alumni.csv", ['JAM_DISCORD_FAKE' => $file]);
    expect($missing->getExitCode())->toBe(1)->and($missing->getOutput() . $missing->getErrorOutput())->toContain('No role Nope on the server.');

    runHyde($site, 'jam:discord-setup', ['JAM_DISCORD_FAKE' => $file]);
    $state = discordState($file);
    $pixel = array_column($state['roles'], 'id', 'name')['Pixel Pirates'];
    $state['members'][1]['roles'] = [$pixel];
    file_put_contents($file, json_encode($state));

    $archive = runHyde($site, 'jam:discord-archive --force --alumni-role=Alumni', ['JAM_DISCORD_FAKE' => $file]);
    $state = discordState($file);
    expect($archive->getExitCode())->toBe(0, $archive->getOutput() . $archive->getErrorOutput())
        ->and($archive->getOutput())->toContain('Give Alumni to pixelpete (pixelpete)')
        ->and($state['members'][1]['roles'])->toBe(['9'])
        ->and(array_column($state['roles'], 'name'))->toBe(['@everyone', 'Alumni']);
});
