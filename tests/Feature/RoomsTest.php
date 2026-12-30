<?php

declare(strict_types=1);

/** Turns on the registration form of the animation fixture and the room choice. */
function withRooms(array $rooms = []): callable
{
    return function (string $site) use ($rooms): void {
        withRegistrationForm()($site);
        $config = (string) file_get_contents("{$site}/config/jam.php");
        $settings = var_export(array_replace_recursive([
            'enabled' => true,
            'list' => [
                ['name' => 'GST', 'features' => 'Computers, graphic tablets', 'seats' => 25],
                ['name' => 'DMS', 'features' => 'Computers', 'seats' => 6, 'max_teams' => 1],
                ['name' => '', 'seats' => 10],
            ],
            'texts' => ['intro' => 'Pick a **room**.'],
        ], $rooms), true);
        $config = (string) preg_replace('/\];\s*$/', "    'rooms' => {$settings},\n];\n", $config);
        file_put_contents("{$site}/config/jam.php", $config);
    };
}

it('builds the room choice, its admin page and its functions', function (): void {
    $site = buildSite('animation', now: '2026-11-18T12:00:00+01:00', prepare: withRooms());
    $config = json_decode((string) file_get_contents("{$site}/functions/api/_rooms-config.json"), true);
    $registration = json_decode((string) file_get_contents("{$site}/functions/api/_registration-config.json"), true);

    expect(page($site, 'rooms.html'))->toContain('Rooms at the')->toContain('<strong>room</strong>')->toContain('noindex')->toContain('Saturday, 21 November, 09:00')
        ->and(page($site, 'admin/rooms.html'))->toContain('Rooms 2026')
        ->and(page($site, 'register/edit.html'))->toContain('id="room-link"')
        ->and(page($site, 'admin.html'))->toContain('href="/admin/rooms"')->and(page($site, 'index.html'))->toMatch('#<a[^>]+href="/?rooms\.html"[^>]*>\s*Rooms\s*</a>#')
        ->and(page($site, 'sitemap.xml'))->not->toContain('/rooms')
        ->and(file_exists("{$site}/functions/api/rooms/index.js"))->toBeTrue()
        ->and(file_exists("{$site}/functions/api/admin/rooms.js"))->toBeTrue()
        ->and(file_exists("{$site}/functions/api/_rooms-logic.js"))->toBeTrue()
        ->and($registration['rooms'])->toBeTrue()
        ->and($config)->toMatchArray(['year' => 2026, 'active' => true, 'from' => 'noreply@example.test'])
        ->and($config['closes'])->toStartWith('2026-11-21T09:00:00')
        ->and($config['teams'])->toBeNull()
        ->and($config['defaults'])->toBe([
            ['name' => 'GST', 'features' => 'Computers, graphic tablets', 'seats' => 25, 'max_teams' => 4],
            ['name' => 'DMS', 'features' => 'Computers', 'seats' => 6, 'max_teams' => 1],
        ]);
});

it('takes the teams and their people on site from the list of the upload page', function (): void {
    $site = buildSite('animation', now: '2026-11-18T12:00:00+01:00', prepare: function (string $site): void {
        withRooms()($site);
        mkdir("{$site}/_data/teams", 0755, true);
        file_put_contents("{$site}/_data/teams/2026.yaml", "teams:
  - name: Die Pixel-Piraten!
    people: 4
  - name: Remote Team
    people: 0
  - Only A Name
");
    });
    $rooms = json_decode((string) file_get_contents("{$site}/functions/api/_rooms-config.json"), true);

    expect($rooms['teams'])->toBe([
        ['name' => 'Die Pixel-Piraten!', 'slug' => 'die-pixel-piraten', 'people' => 4],
        ['name' => 'Remote Team', 'slug' => 'remote-team', 'people' => 0],
        ['name' => 'Only A Name', 'slug' => 'only-a-name', 'people' => null],
    ]);
});

it('closes the room choice at the time in the config, and drops it from the menu then', function (): void {
    $site = buildSite('animation', now: '2026-11-18T12:00:00+01:00', prepare: withRooms(['closes' => '2026-11-20T20:00:00']));
    $config = json_decode((string) file_get_contents("{$site}/functions/api/_rooms-config.json"), true);
    $closed = buildSite('animation', now: '2026-11-20T21:00:00+01:00', prepare: withRooms(['closes' => '2026-11-20T20:00:00']));

    expect($config['closes'])->toStartWith('2026-11-20T20:00:00')
        ->and(page($closed, 'index.html'))->not->toMatch('#href="/?rooms\.html"#')->and(page($closed, 'admin.html'))->toContain('href="/admin/rooms"');
});

it('builds nothing of it while it is off, or without the registration form', function (): void {
    $off = buildSite('animation', now: '2026-11-18T12:00:00+01:00', prepare: withRooms(['enabled' => false]));
    $registration = json_decode((string) file_get_contents("{$off}/functions/api/_registration-config.json"), true);

    expect(file_exists("{$off}/_site/rooms.html"))->toBeFalse()
        ->and(file_exists("{$off}/functions/api/rooms/index.js"))->toBeFalse()
        ->and(file_exists("{$off}/functions/api/_rooms-config.json"))->toBeFalse()
        ->and($registration['rooms'])->toBeFalse()
        ->and(page($off, 'register/edit.html'))->not->toContain('id="room-link"')
        ->and(file_exists(buildSite('animation') . "/_site/rooms.html"))->toBeFalse();
});

it('gives the pages of the next jam their own social preview, once and with their own address', function (): void {
    $site = buildSite('game', prepare: withRooms());
    $rooms = page($site, 'rooms.html');
    $register = page($site, 'register.html');
    $home = page($site, 'index.html');

    expect($rooms)->toContain('<meta property="og:title" content="Rooms - ')->toContain('<meta property="og:description" content="Choose the room your team works in at the ')
        ->toContain('<meta property="og:url" content="https://example.test/rooms">')->toContain('<link rel="canonical" href="https://example.test/rooms">')
        ->not->toContain('from the 2026')
        ->and(substr_count($rooms, 'rel="canonical"'))->toBe(1)
        ->and(substr_count($rooms, 'property="og:title"'))->toBe(1)
        ->and(substr_count($rooms, 'name="twitter:title"'))->toBe(1)
        ->and($register)->toContain('content="Register your team for the ')->toContain('<link rel="canonical" href="https://example.test/register">')
        ->and(substr_count($home, 'rel="canonical"'))->toBe(1);
});
