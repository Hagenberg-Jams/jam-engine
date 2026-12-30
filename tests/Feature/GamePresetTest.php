<?php

declare(strict_types=1);

beforeAll(function (): void {
    $GLOBALS['gameSite'] = buildSite('game');
});

it('keeps the public URLs', function (string $file): void {
    page($GLOBALS['gameSite'], $file);
})->with(['index.html', '2025.html', '2024.html', '2025/space-game.html', 'people.html', 'person/ann-example.html', 'rules.html', 'imprint.html', '404.html']);

it('renders the game sections', function (): void {
    $html = page($GLOBALS['gameSite'], '2025/space-game.html');

    expect($html)->toContain('About the Game')
        ->toContain('2–4 Players')
        // The controls are Markdown: a list from the README, and plain lines keep their line breaks.
        ->toContain('<li><strong>Move:</strong> WASD</li>')
        ->toContain("Press Start<br>\nto play.")
        ->toContain('/games/2025/space-game-Windows.zip')
        // The download says what it is. It stands beside the text with the key facts, so no link has to jump to it.
        ->toContain('Download for Windows')
        ->toContain('(.zip, 84 MB)')
        ->toContain('id="download"')
        ->not->toContain('href="#download"')
        // Help for what comes after the download, only for the systems there is a download for.
        ->toContain('How to run the game')
        ->toContain('Run anyway')
        ->not->toContain('Open Anyway')
        // The award of the project stands in the header of its page.
        ->toMatch('#<h1[^>]*>Space Game</h1>.*?Winner: Jury Award\\s*</span>#s');
    expect($html)->toMatch('#<aside[^>]*aria-label="Download and key facts".*?id="download".*?<dt[^>]*>Players</dt>.*?</aside>.*?About the Game#s');
});

it('renders the filters, cards and awards on the year page', function (): void {
    $html = page($GLOBALS['gameSite'], '2025.html');

    expect($html)->toContain('data-filter=".singleplayer"')
        ->toContain('project-card multiplayer keyboard gamepad')
        // One link per card: the link of the title covers the card, and the image is decoration.
        ->toContain('after:absolute after:inset-0')
        ->not->toContain('<a href="/2025/space-game" tabindex="-1"')
        ->toContain('Jury Award')
        ->toContain('placeholder="Search games or teams…"')
        // The header names the jam. The team and the award are text in the card.
        ->toContain('Game Jam 2025</h1>')
        ->toContain('by Rockets')
        ->toContain('Winner: Jury Award')
        // A search or filter without a match says so.
        ->toContain('id="projects-empty"')
        // Filters stand in named groups and say whether they are pressed.
        ->toContain('aria-label="Players"')
        ->toContain('data-filter="*" aria-pressed="true"')
        ->toContain('data-filter=".singleplayer" aria-pressed="false"');
});

it('does not announce a jam when none is upcoming', function (): void {
    expect(page($GLOBALS['gameSite'], 'index.html'))
        ->not->toContain('id="upcoming-jam"')
        ->not->toContain('id="topic-release"');
});

it('creates no topic function without a topic release', function (): void {
    // The game fixture has the registration form on, so functions/ itself exists.
    expect(file_exists($GLOBALS['gameSite'] . '/functions/api/topic.js'))->toBeFalse()
        ->and(file_exists($GLOBALS['gameSite'] . '/functions/api/registration/index.js'))->toBeTrue();
});

it('uses the configured base URL for downloads', function (): void {
    $site = buildSite('game', prepare: function (string $site): void {
        $config = (string) file_get_contents("{$site}/config/jam.php");
        file_put_contents("{$site}/config/jam.php", str_replace("'latest_jam'", "'downloads' => ['base_url' => 'https://files.example.test'],\n    'latest_jam'", $config));
    });

    expect(page($site, '2025/space-game.html'))->toContain('https://files.example.test/games/2025/space-game-Windows.zip');
});

it('lets a site override an engine view', function (): void {
    $site = buildSite('game', prepare: function (string $site): void {
        mkdir("{$site}/resources/views/components/project", 0777, true);
        file_put_contents("{$site}/resources/views/components/project/description.blade.php", 'OVERRIDDEN BY THE SITE');
    });

    expect(page($site, '2025/space-game.html'))->toContain('OVERRIDDEN BY THE SITE');
});

it('lets a site replace a static page', function (): void {
    $site = buildSite('game', prepare: function (string $site): void {
        file_put_contents("{$site}/_pages/imprint.blade.php", 'OWN IMPRINT');
    });

    expect(page($site, 'imprint.html'))->toContain('OWN IMPRINT');
});

it('lets a site replace a static page with a Markdown page', function (): void {
    $site = buildSite('game', prepare: function (string $site): void {
        file_put_contents("{$site}/_pages/imprint.md", 'OWN MARKDOWN IMPRINT');
    });

    expect(page($site, 'imprint.html'))->toContain('OWN MARKDOWN IMPRINT');
});

it('knows the generated pages without a build, so that the dev server serves them', function (): void {
    $process = runHyde(fixtureCopy('game'), 'route:list --no-ansi');
    $routes = $process->getOutput();

    expect($process->getExitCode())->toBe(0, $routes . $process->getErrorOutput());

    foreach (['index', '2025', '2024', '2025/space-game', 'people', 'person/ann-example', 'rules', 'imprint', '404'] as $route) {
        expect($routes)->toMatch('/\|\s' . preg_quote($route, '/') . '\s+\|/');
    }
});

it('migrates legacy data', function (): void {
    $site = fixtureCopy('game');
    (new Symfony\Component\Filesystem\Filesystem())->remove("{$site}/_data/projects");
    mkdir("{$site}/_data/games");
    file_put_contents("{$site}/_data/games/games2025.yaml", "-\n  game:\n    name: 'Legacy'\n  team: { name: 'T', members: [] }\n");
    file_put_contents("{$site}/_data/jams/2025.yaml", "title: '2025'\ndata: games2025\n");

    expect(runHyde($site, 'jam:migrate-data')->getExitCode())->toBe(0)
        ->and(file_get_contents("{$site}/_data/projects/2025.yaml"))->toContain('  project:')
        ->and(is_dir("{$site}/_data/games"))->toBeFalse()
        ->and(file_get_contents("{$site}/_data/jams/2025.yaml"))->not->toContain('data:');
});

it('keeps the old command names as aliases', function (): void {
    $site = fixtureCopy('game');
    $output = runHyde($site, 'list jam')->getOutput();

    expect($output)->toContain('jam:add-project')->toContain('gamejam:add-game');
});

it('marks the year of a project in the menu, on its project pages too', function (): void {
    $year = page($GLOBALS['gameSite'], '2025.html');
    $project = page($GLOBALS['gameSite'], '2025/space-game.html');

    expect($year)->toMatch('#<a href="/2025(\.html)?"\s+class="[^"]*font-bold[^"]*"\s+aria-current="page"#');
    expect($project)->toMatch('#<a href="/2025(\.html)?"\s+class="[^"]*font-bold[^"]*"\s+aria-current="true"#')
        ->not->toContain('aria-current="page"');
});

it('titles a tab with the name as written in the data, before the name of the site', function (string $file, string $title): void {
    expect(page($GLOBALS['gameSite'], $file))->toContain("<title>{$title}</title>");
})->with([
    ['2025/space-game.html', 'Space Game - Test Jam 2025'],
    ['person/ann-example.html', 'Ann Example - Test Jam'],
    ['index.html', 'Test Jam'],
]);

it('answers a missing page in the look of the site, with links from the root', function (): void {
    $html = page($GLOBALS['gameSite'], '404.html');

    expect($html)->toContain('Game over')->toContain('<a href="/" class=')->toContain('href="/2025"')
        ->toContain('id="main-navigation"')->toContain('noindex')
        // The page is served for addresses at any depth, so nothing on it may be relative.
        ->not->toMatch('#(href|src)="(?!/|https?:|\#|mailto:|data:)[^"]#');
});

it('links the imprint in the footer, not in the menu', function (): void {
    $html = page($GLOBALS['gameSite'], 'index.html');
    $menu = substr($html, (int) strpos($html, 'id="main-navigation"'), (int) strpos($html, '</nav>') - (int) strpos($html, 'id="main-navigation"'));

    expect($menu)->toContain('People')->not->toContain('Imprint')
        ->and($html)->toContain('<a href="/imprint"');
});

it('links the projects before and after a project, in the order of the year page', function (): void {
    $site = buildSite('game', prepare: function (string $site): void {
        $more = '';
        foreach (['Second Game', 'Third Game'] as $name) {
            $more .= "- project:\n    name: '{$name}'\n    description: 'More.'\n  team: { name: 'Team of {$name}', members: ['Ann Example'] }\n";
        }
        file_put_contents("{$site}/_data/projects/2024.yaml", $more, FILE_APPEND);
    });

    $first = page($site, '2024/old-game.html');
    $middle = page($site, '2024/second-game.html');
    $last = page($site, '2024/third-game.html');

    expect($first)->toContain('href="/2024/second-game" rel="next"')->not->toContain('rel="prev"')
        ->and($middle)->toContain('href="/2024/old-game" rel="prev"')->toContain('href="/2024/third-game" rel="next"')
        ->toContain('by Team of Third Game')
        ->and($last)->toContain('href="/2024/second-game" rel="prev"')->not->toContain('rel="next"')
        // The only project of a year has no neighbours.
        ->and(page($GLOBALS['gameSite'], '2025/space-game.html'))->not->toContain('rel="prev"')->not->toContain('rel="next"');
});
