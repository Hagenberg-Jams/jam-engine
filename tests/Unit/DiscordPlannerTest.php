<?php

declare(strict_types=1);

use HagenbergJams\JamEngine\Discord\DiscordApi;
use HagenbergJams\JamEngine\Discord\Names;
use HagenbergJams\JamEngine\Discord\Permissions;
use HagenbergJams\JamEngine\Discord\Planner;

function discordChannel(string $id, string $name, int $type, ?string $parent = null, array $overwrites = []): array
{
    return ['id' => $id, 'name' => $name, 'type' => $type, 'parent_id' => $parent, 'position' => (int) $id, 'permission_overwrites' => $overwrites];
}

function discordRole(string $id, string $name, bool $managed = false, int $color = 0, bool $hoist = true): array
{
    return ['id' => $id, 'name' => $name, 'position' => 1, 'managed' => $managed, 'color' => $color, 'hoist' => $hoist];
}

it('names channels and roles of a team so that Discord keeps them as they are', function (): void {
    expect(Names::text("Santa's Reindeers 🦌"))->toBe('santas-reindeers')
        ->and(Names::text('Arbeitsgruppe Schwul und Europäisch'))->toBe('arbeitsgruppe-schwul-und-europaisch')
        ->and(Names::team(str_repeat('a', 120)))->toHaveLength(100)
        ->and(Names::category('Teams {year}', 2026, 1))->toBe('Teams 2026 (2)')
        ->and(Names::isCategory('Teams 2026 (2)', 'Teams {year}', 2026))->toBeTrue()
        ->and(Names::isCategory('Teams 2025', 'Teams {year}', 2026))->toBeFalse()
        ->and(Names::categoryYear('Archive 2024', 'Archive {year}'))->toBe(2024)
        ->and(Names::categoryYear('Archive', 'Archive {year}'))->toBeNull()
        ->and(Names::discord(' @Pixel.Pete#1234 '))->toBe('pixel.pete')
        ->and(Names::discordCandidates('Nexilon / nexilon'))->toBe(['nexilon / nexilon', 'nexilon'])
        ->and(Names::discordCandidates('Pete (@pixelpete)'))->toBe(['pete (@pixelpete)', 'pete', 'pixelpete'])
        ->and(Names::discordCandidates('Marlor - 123456789012345678'))->toBe(['marlor - 123456789012345678', 'marlor', '123456789012345678'])
        ->and(Names::discordCandidates('https://discord.com/users/123456789012345678'))->toContain('123456789012345678')
        ->and(Names::discordCandidates('Username: pixel_pete | Display name: Pete'))->toBe(['pixel_pete | display name: pete', 'pixel_pete', 'pete'])
        ->and(Names::discordCandidates('pixelpete#0'))->toBe(['pixelpete'])
        ->and(Names::discordCandidates(' / '))->toBe([])
        ->and(Names::isUserId('123456789012345678'))->toBeTrue()
        ->and(Names::isUserId('1234'))->toBeFalse()
        ->and(Names::emoji(0))->toBe('🇦')
        ->and(Names::emoji(25))->toBe('🇿');
});

it('plans a category, a role and two channels for each team on an empty server', function (): void {
    $steps = Planner::setup(['Pixel Pirates', 'Nocturnal Ducks'], [], [discordRole('1', '@everyone')], 'Teams {year}', 2026);

    expect(array_column($steps, 'label'))->toBe([
        sprintf('Create role Pixel Pirates in #%06X (shown separately)', Names::color(0)),
        'Create category Teams 2026',
        'Create #pixel-pirates in Teams 2026',
        'Create voice channel Pixel Pirates in Teams 2026',
        sprintf('Create role Nocturnal Ducks in #%06X (shown separately)', Names::color(1)),
        'Create #nocturnal-ducks in Teams 2026',
        'Create voice channel Nocturnal Ducks in Teams 2026',
    ])
        ->and($steps[2]['allow'])->toBe(Permissions::teamText())
        ->and($steps[3]['allow'])->toBe(Permissions::teamVoice());
});

it('plans nothing when everything exists, and adds a missing permission', function (): void {
    $text = ['id' => '20', 'type' => 0, 'allow' => (string) Permissions::teamText(), 'deny' => '0'];
    $channels = [
        discordChannel('10', 'Teams 2026', DiscordApi::CATEGORY),
        discordChannel('11', 'pixel-pirates', DiscordApi::TEXT, '10', [$text]),
        discordChannel('12', 'Pixel Pirates', DiscordApi::VOICE, '10'),
    ];
    $roles = [discordRole('1', '@everyone'), discordRole('20', 'Pixel Pirates', color: 0x123456)];

    $steps = Planner::setup(['Pixel Pirates'], $channels, $roles, 'Teams {year}', 2026);
    expect($steps)->toHaveCount(1)
        ->and($steps[0])->toMatchArray(['action' => 'permission', 'id' => '12', 'role' => 'Pixel Pirates', 'allow' => Permissions::teamVoice()]);

    $channels[2]['permission_overwrites'] = [['id' => '20', 'type' => 0, 'allow' => (string) Permissions::teamVoice(), 'deny' => '0']];
    expect(Planner::setup(['Pixel Pirates'], $channels, $roles, 'Teams {year}', 2026))->toBe([]);
});

it('does not take channels of another year as the ones of the team', function (): void {
    $channels = [
        discordChannel('10', 'Teams 2025', DiscordApi::CATEGORY),
        discordChannel('11', 'pixel-pirates', DiscordApi::TEXT, '10'),
    ];

    $steps = Planner::setup(['Pixel Pirates'], $channels, [], 'Teams {year}', 2026);

    expect(array_column($steps, 'label'))->toContain('Create #pixel-pirates in Teams 2026');
});

it('starts a second category after 25 teams, because a category holds 50 channels', function (): void {
    $teams = array_map(fn(int $i): string => "Team {$i}", range(1, 30));

    $categories = array_column(array_filter(Planner::setup($teams, [], [], 'Teams {year}', 2026), fn(array $step): bool => $step['action'] === 'category'), 'name');

    expect(array_values($categories))->toBe(['Teams 2026', 'Teams 2026 (2)']);
});

it('archives text channels, deletes voice channels, team roles and the category, and keeps organiser roles', function (): void {
    $hidden = [['id' => '1', 'type' => 0, 'allow' => '0', 'deny' => (string) Permissions::VIEW_CHANNEL], ['id' => '5', 'type' => 0, 'allow' => (string) Permissions::VIEW_CHANNEL, 'deny' => '0']];
    $channels = [
        discordChannel('2', 'Archive 2023', DiscordApi::CATEGORY, null, [['id' => '1', 'type' => 0, 'allow' => '0', 'deny' => '1024']]),
        discordChannel('3', 'Archive 2024', DiscordApi::CATEGORY, null, $hidden),
        discordChannel('10', 'Game Jam Teams', DiscordApi::CATEGORY),
        discordChannel('11', '🏴pixel-pirates', DiscordApi::TEXT, '10'),
        discordChannel('12', 'Pixel Pirates', DiscordApi::VOICE, '10'),
        discordChannel('13', 'orga', DiscordApi::TEXT, '10'),
        discordChannel('14', 'mee6', DiscordApi::TEXT, '10'),
    ];
    $roles = [discordRole('1', '@everyone'), discordRole('5', 'Orga'), discordRole('6', 'Pixel Pirates'), discordRole('7', 'MEE6', true), discordRole('8', 'Unrelated')];

    $plan = Planner::archive(['Game Jam Teams'], $channels, $roles, '1', 'Archive {year}', 2025, ['orga']);

    expect(array_column($plan['steps'], 'label'))->toBe([
        'Create category Archive 2025 with the permissions of Archive 2024',
        'Move #🏴pixel-pirates to Archive 2025',
        'Move #orga to Archive 2025',
        'Move #mee6 to Archive 2025',
        'Delete voice channel Pixel Pirates',
        'Delete role Pixel Pirates',
        'Delete the empty category Game Jam Teams',
    ])
        ->and($plan['steps'][0]['overwrites'])->toBe($hidden)
        ->and($plan['kept'])->toBe(['Orga', 'MEE6'])
        ->and($plan['missing'])->toBe([]);
});

it('fills an existing archive category up to 50 channels, and reports missing categories', function (): void {
    $channels = [discordChannel('2', 'Archive 2026', DiscordApi::CATEGORY), discordChannel('10', 'Teams 2026', DiscordApi::CATEGORY)];
    foreach (range(1, 49) as $i) {
        $channels[] = discordChannel((string) (100 + $i), "old-{$i}", DiscordApi::TEXT, '2');
    }
    $channels[] = discordChannel('20', 'a', DiscordApi::TEXT, '10');
    $channels[] = discordChannel('21', 'b', DiscordApi::TEXT, '10');

    $plan = Planner::archive(['Teams 2026', 'Nope'], $channels, [], '1', 'Archive {year}', 2026);

    expect(array_column($plan['steps'], 'label'))->toBe([
        'Move #a to Archive 2026',
        'Create category Archive 2026 (2), hidden from @everyone',
        'Move #b to Archive 2026 (2)',
        'Delete the empty category Teams 2026',
    ])->and($plan['missing'])->toBe(['category Nope']);
});

it('sorts the team roles right above the alumni role, without moving roles above the bot', function (): void {
    $roles = [
        discordRole('1', '@everyone'), discordRole('60', 'Hosts'), discordRole('50', 'Bot', true), discordRole('40', 'MEE6', true),
        discordRole('30', 'Game Jam Alum'), discordRole('20', 'Pixel Pirates'), discordRole('21', 'Nocturnal Ducks'), discordRole('10', 'Server Booster', true),
    ];
    $positions = ['1' => 0, '60' => 23, '50' => 22, '40' => 21, '30' => 2, '20' => 1, '21' => 1, '10' => 1];
    foreach ($roles as &$role) {
        $role['position'] = $positions[$role['id']];
    }
    unset($role);

    $sorted = Planner::rolePositions($roles, ['Pixel Pirates', 'Nocturnal Ducks'], 'Game Jam Alum', 22);

    // Server Booster, Game Jam Alum, Nocturnal Ducks, Pixel Pirates (first team on top), MEE6.
    expect($sorted)->toBe([
        ['id' => '10', 'position' => 1],
        ['id' => '30', 'position' => 2],
        ['id' => '21', 'position' => 3],
        ['id' => '20', 'position' => 4],
        ['id' => '40', 'position' => 21],
    ]);

    foreach ($roles as &$role) {
        foreach ($sorted as $change) {
            $role['position'] = $change['id'] === $role['id'] ? $change['position'] : $role['position'];
        }
    }
    unset($role);
    expect(Planner::rolePositions($roles, ['Pixel Pirates', 'Nocturnal Ducks'], 'Game Jam Alum', 22))->toBe([])
        ->and(Planner::rolePositions($roles, ['Pixel Pirates'], 'Missing', 22))->toBe([])
        ->and(Planner::rolePositions($roles, ['Pixel Pirates'], 'Game Jam Alum', 3))->toBeNull();
});

it('gives the members of the teams the alumni role before it deletes the team roles', function (): void {
    $channels = [discordChannel('10', 'Team Channels', DiscordApi::CATEGORY), discordChannel('11', 'pixel-pirates', DiscordApi::TEXT, '10'), discordChannel('12', 'big-quack', DiscordApi::TEXT, '10')];
    $roles = [discordRole('1', '@everyone'), discordRole('6', 'Pixel Pirates'), discordRole('7', 'Big Quack'), discordRole('9', 'Game Jam Alum')];
    $member = fn(string $id, array $roles, ?string $nick = null): array => ['user' => ['id' => $id, 'username' => "user{$id}", 'global_name' => null], 'nick' => $nick, 'roles' => $roles];
    $members = [$member('501', ['6'], 'Pete'), $member('502', ['6', '7']), $member('503', ['7', '9']), $member('504', [])];

    $plan = Planner::archive(['Team Channels'], $channels, $roles, '1', 'Archive {year}', 2025, [], $members, 'Game Jam Alum');
    $labels = array_column($plan['steps'], 'label');

    expect(array_values(array_filter($labels, fn(string $label): bool => str_starts_with($label, 'Give'))))->toBe([
        'Give Game Jam Alum to Pete (user501)',
        'Give Game Jam Alum to user502 (user502)',
    ])
        ->and(array_search('Give Game Jam Alum to Pete (user501)', $labels, true))->toBeLessThan(array_search('Delete role Pixel Pirates', $labels, true))
        ->and($plan['missing'])->toBe([])
        ->and(Planner::archive(['Team Channels'], $channels, $roles, '1', 'Archive {year}', 2025, [], $members, 'Alumni')['missing'])->toBe(['role Alumni']);
});

it('gives each team role a color of its own, or goes round the colors of the config, and colors only roles without one', function (): void {
    $colors = array_map(fn(int $index): int => Names::color($index), range(0, 22));

    expect(array_unique($colors))->toHaveCount(23)
        ->and(Names::color(0, ['#ff0000', '00FF00', 'nope']))->toBe(0xFF0000)
        ->and(Names::color(3, ['#ff0000', '00FF00']))->toBe(0x00FF00);

    $channels = [
        discordChannel('10', 'Teams 2026', DiscordApi::CATEGORY),
        discordChannel('11', 'pixel-pirates', DiscordApi::TEXT, '10', [['id' => '20', 'type' => 0, 'allow' => (string) Permissions::teamText(), 'deny' => '0']]),
        discordChannel('12', 'Pixel Pirates', DiscordApi::VOICE, '10', [['id' => '20', 'type' => 0, 'allow' => (string) Permissions::teamVoice(), 'deny' => '0']]),
    ];
    $steps = Planner::setup(['Pixel Pirates'], $channels, [discordRole('20', 'Pixel Pirates')], 'Teams {year}', 2026, palette: ['#ABCDEF']);

    expect($steps)->toBe([['action' => 'update_role', 'label' => 'Role Pixel Pirates: color it #ABCDEF', 'name' => 'Pixel Pirates', 'id' => '20', 'color' => 0xABCDEF]]);

    $roles = [discordRole('20', 'Pixel Pirates', color: 0x123456, hoist: false)];
    expect(Planner::setup(['Pixel Pirates'], $channels, $roles, 'Teams {year}', 2026))
        ->toBe([['action' => 'update_role', 'label' => 'Role Pixel Pirates: show it separately', 'name' => 'Pixel Pirates', 'id' => '20', 'hoist' => true]])
        ->and(Planner::setup(['Pixel Pirates'], $channels, $roles, 'Teams {year}', 2026, hoist: false))->toBe([]);
});
