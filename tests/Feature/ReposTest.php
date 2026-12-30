<?php

declare(strict_types=1);

/** Turns on the registration form of the animation fixture and the team repositories. */
function withRepos(array $repos = []): callable
{
    return function (string $site) use ($repos): void {
        withRegistrationForm()($site);
        $config = (string) file_get_contents("{$site}/config/jam.php");
        $settings = var_export(array_replace_recursive([
            'enabled' => true,
            'org' => 'test-jam-org',
            'engines' => ['gamemaker' => ['label' => 'GameMaker', 'template' => '']],
            'texts' => ['intro' => 'Use **Git**.'],
        ], $repos), true);
        $config = (string) preg_replace('/\];\s*$/', "    'repos' => {$settings},\n];\n", $config);
        file_put_contents("{$site}/config/jam.php", $config);
    };
}

it('builds the repository page, its admin page and its functions', function (): void {
    $site = buildSite('animation', now: '2026-11-18T12:00:00+01:00', prepare: function (string $site): void {
        withRepos()($site);
        mkdir("{$site}/_data/teams", 0755, true);
        file_put_contents("{$site}/_data/teams/2026.yaml", "teams:\n  - name: Die Pixel-Piraten!\n    people: 4\n  - name: Remote Team\n    people: 0\n");
    });
    $config = json_decode((string) file_get_contents("{$site}/functions/api/_repos-config.json"), true);

    expect(page($site, 'repo.html'))->toContain('Request a team repository')->toContain('<strong>Git</strong>')->toContain('noindex')
        ->toContain('Sunday, 22 November, 21:00')->toContain('content="Request a GitHub repository for your team at the ')
        ->and(page($site, 'admin/repos.html'))->toContain('Team repositories 2026')
        ->and(page($site, 'admin.html'))->toContain('href="/admin/repos"')->and(page($site, 'index.html'))->toMatch('#<a[^>]+href="/?repo\.html"[^>]*>\s*Repo\s*</a>#')
        ->and(page($site, 'sitemap.xml'))->not->toContain('/repo')
        ->and(file_exists("{$site}/functions/api/repos/index.js"))->toBeTrue()
        ->and(file_exists("{$site}/functions/api/admin/repos.js"))->toBeTrue()
        ->and(file_exists("{$site}/functions/api/_repos-logic.js"))->toBeTrue()
        ->and($config)->toMatchArray(['year' => 2026, 'active' => true, 'org' => 'test-jam-org', 'name' => '{year}-{team}', 'maxUsers' => 10])
        ->and($config['closes'])->toStartWith('2026-11-22T21:00:00')
        ->and(array_column($config['engines'], 'template', 'key'))->toBe(['unity' => 'template-unity', 'unreal' => 'template-unreal', 'godot' => 'template-godot'])
        ->and($config['teams'])->toBe([
            ['name' => 'Die Pixel-Piraten!', 'slug' => 'die-pixel-piraten'],
            ['name' => 'Remote Team', 'slug' => 'remote-team'],
        ]);
});

it('closes requests at the time in the config, and drops the page from the menu then', function (): void {
    $closed = buildSite('animation', now: '2026-11-20T21:00:00+01:00', prepare: withRepos(['closes' => '2026-11-20T20:00:00']));

    expect(page($closed, 'index.html'))->not->toMatch('#href="/?repo\.html"#')->and(page($closed, 'admin.html'))->toContain('href="/admin/repos"');
});

it('builds nothing of it while it is off', function (): void {
    $off = buildSite('animation', now: '2026-11-18T12:00:00+01:00', prepare: withRepos(['enabled' => false]));

    expect(file_exists("{$off}/_site/repo.html"))->toBeFalse()
        ->and(file_exists("{$off}/functions/api/repos/index.js"))->toBeFalse()
        ->and(file_exists("{$off}/functions/api/_repos-config.json"))->toBeFalse()
        ->and(page($off, 'admin.html'))->not->toContain('href="/admin/repos"');
});
