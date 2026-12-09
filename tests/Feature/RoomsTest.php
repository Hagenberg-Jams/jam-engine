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
        ->and(page($site, 'index.html'))->toContain('href="/admin/rooms"')
        ->and(page($site, 'sitemap.xml'))->not->toContain('/rooms')
        ->and(file_exists("{$site}/functions/api/rooms/index.js"))->toBeTrue()
        ->and(file_exists("{$site}/functions/api/admin/rooms.js"))->toBeTrue()
        ->and(file_exists("{$site}/functions/api/_rooms-logic.js"))->toBeTrue()
        ->and($registration['rooms'])->toBeTrue()
        ->and($config)->toMatchArray(['year' => 2026, 'active' => true, 'from' => 'noreply@example.test'])
        ->and($config['closes'])->toStartWith('2026-11-21T09:00:00')
        ->and($config['defaults'])->toBe([
            ['name' => 'GST', 'features' => 'Computers, graphic tablets', 'seats' => 25, 'max_teams' => 4],
            ['name' => 'DMS', 'features' => 'Computers', 'seats' => 6, 'max_teams' => 1],
        ]);
});

it('closes the room choice at the time in the config', function (): void {
    $site = buildSite('animation', now: '2026-11-18T12:00:00+01:00', prepare: withRooms(['closes' => '2026-11-20T20:00:00']));
    $config = json_decode((string) file_get_contents("{$site}/functions/api/_rooms-config.json"), true);

    expect($config['closes'])->toStartWith('2026-11-20T20:00:00');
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
