<?php

declare(strict_types=1);

it('announces the next jam with its dates and registration', function (): void {
    $html = page(buildSite('animation'), 'index.html');

    expect($html)->toContain('id="upcoming-jam"')
        ->toContain('21–22 November 2026, 09:00–21:00')
        ->toContain('Register for 2026')
        ->toContain('15 November 2026, 23:59');
});

it('keeps the box while the jam is running, without the registration, and removes it after the jam', function (): void {
    $running = page(buildSite('animation', now: '2026-11-21T09:00:01+01:00'), 'index.html');
    $after = page(buildSite('animation', now: '2026-11-22T21:00:01+01:00'), 'index.html');

    expect($running)->toContain('id="upcoming-jam"')->toContain('Happening now')->toContain('21–22 November 2026')
        ->not->toContain('Register for 2026')
        ->and($after)->not->toContain('id="upcoming-jam"');
});

it('can be turned off', function (): void {
    $site = buildSite('animation', prepare: function (string $site): void {
        $config = (string) file_get_contents("{$site}/config/jam.php");
        file_put_contents("{$site}/config/jam.php", str_replace("'latest_jam'", "'features' => ['upcoming_jam' => false],\n    'latest_jam'", $config));
    });

    expect(page($site, 'index.html'))->not->toContain('id="upcoming-jam"');
});

it('shows the announcement in the hero, and drops the register button after the registration deadline', function (): void {
    $open = page(buildSite('animation'), 'index.html');
    $late = page(buildSite('animation', now: '2026-11-16T10:00:00+01:00'), 'index.html');

    // The call to action comes before the end of the hero, so it is seen without scrolling.
    expect(strpos($open, 'id="upcoming-jam"'))->toBeLessThan(strpos($open, '<main'))
        ->and($late)->toContain('id="upcoming-jam"')->toContain('21–22 November 2026')
        ->not->toContain('Register for 2026')->not->toContain('Registration closes');
});
