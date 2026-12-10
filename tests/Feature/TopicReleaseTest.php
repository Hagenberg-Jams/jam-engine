<?php

declare(strict_types=1);

const SECRET_TOPIC = 'SECRET-TOPIC-XYZ';
const SECRET_VIDEO = 'secretVideo1';
const SECRET_DESCRIPTION = "SECRET-DESCRIPTION-LINE-ONE\nSECRET-DESCRIPTION-LINE-TWO";
const SECRETS = ['JAM_TOPIC' => SECRET_TOPIC, 'JAM_TOPIC_VIDEO' => SECRET_VIDEO, 'JAM_TOPIC_DESCRIPTION' => SECRET_DESCRIPTION];
const BEFORE = '2026-11-20T17:59:59+01:00';
const AFTER = '2026-11-20T18:00:01+01:00';

it('never deploys the secrets before the release', function (): void {
    $site = buildSite('animation', SECRETS, BEFORE);

    expect(deployedFiles($site))->not->toBeEmpty()
        ->and(deployedContains($site, SECRET_TOPIC))->toBeFalse()
        ->and(deployedContains($site, SECRET_VIDEO))->toBeFalse()
        ->and(deployedContains($site, 'SECRET-DESCRIPTION'))->toBeFalse();
});

it('shows the countdown before the release', function (): void {
    $html = page(buildSite('animation', SECRETS, BEFORE), 'index.html');
    $release = (new DateTimeImmutable('2026-11-20T18:00:00+01:00'))->getTimestamp() * 1000;

    expect($html)->toContain('id="topic-release"')
        ->toContain("data-release=\"{$release}\"")
        ->toContain('data-revealed="false"')
        ->toContain('20 November 2026 at 18:00');
});

it('removes a topic from the data before the release, even if validation were skipped', function (): void {
    $site = fixtureCopy('animation');
    file_put_contents("{$site}/_data/jams/2026.yaml", "title: '2026'\ntopic: 'LEAK'\ntopic_video: 'leakVideo'\ntopic_description: 'LEAK'\ntopic_release: '2026-11-20T18:00:00+01:00'\n");
    file_put_contents("{$site}/probe.php", <<<'PHP'
        <?php
        require getenv('JAM_ENGINE_ROOT') . '/vendor/autoload.php';
        $app = require __DIR__ . '/app/bootstrap.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo json_encode(HagenbergJams\JamEngine\JamData::getJam(2026));
        PHP);

    $probe = new Symfony\Component\Process\Process(
        ['php', '-d', 'display_errors=0', 'probe.php'],
        $site,
        ['JAM_ENGINE_ROOT' => dirname(__DIR__, 2), 'JAM_TEST_NOW' => BEFORE, 'JAM_TOPIC' => SECRET_TOPIC],
    );
    $probe->mustRun();
    $jam = json_decode($probe->getOutput(), true);

    expect($jam['title'])->toBe('2026')
        ->and($jam)->not->toHaveKey('topic')
        ->and($jam)->not->toHaveKey('topic_video')
        ->and($jam)->not->toHaveKey('topic_description');
});

it('reports a topic in the data before the release', function (): void {
    $site = fixtureCopy('animation');
    file_put_contents("{$site}/_data/jams/2026.yaml", "title: '2026'\ntopic: 'LEAK'\ntopic_release: '2026-11-20T18:00:00+01:00'\n");

    $process = runHyde($site, 'jam:validate', now: BEFORE);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput() . $process->getErrorOutput())->toContain('remove topic');
});

it('reports a video or description in the data before the release', function (): void {
    $site = fixtureCopy('animation');
    file_put_contents("{$site}/_data/jams/2026.yaml", "title: '2026'\ntopic_video: 'leakVideo'\ntopic_description: 'LEAK'\ntopic_release: '2026-11-20T18:00:00+01:00'\n");

    $process = runHyde($site, 'jam:validate', now: BEFORE);
    $output = $process->getOutput() . $process->getErrorOutput();

    expect($process->getExitCode())->toBe(1)
        ->and($output)->toContain('remove topic_video')->toContain('JAM_TOPIC_VIDEO')
        ->and($output)->toContain('remove topic_description')->toContain('JAM_TOPIC_DESCRIPTION');
});

it('stops the build when the data contains the topic too early', function (): void {
    $site = fixtureCopy('animation');
    file_put_contents("{$site}/_data/jams/2026.yaml", "title: '2026'\ntopic: 'LEAK-TOPIC'\nstartdate: '2026-11-21T09:00:00+01:00'\ntopic_release: '2026-11-20T18:00:00+01:00'\n");

    $process = runHyde($site, 'build --no-interaction', now: BEFORE);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('remove topic')
        ->and(is_file("{$site}/_site/index.html"))->toBeFalse();
});

it('accepts the topic in the data after the release', function (): void {
    $site = fixtureCopy('animation');
    file_put_contents("{$site}/_data/jams/2026.yaml", "title: '2026'\ntopic: 'Public Now'\nstartdate: '2026-11-21T09:00:00+01:00'\nenddate: '2026-11-22T21:00:00+01:00'\ntopic_release: '2026-11-20T18:00:00+01:00'\n");

    expect(runHyde($site, 'jam:validate', now: AFTER)->getExitCode())->toBe(0);
});

it('renders the topic into the page in the first build after the release', function (): void {
    $site = buildSite('animation', SECRETS, AFTER);

    expect(page($site, 'index.html'))->toContain(SECRET_TOPIC)->toContain('data-revealed="true"')->toContain(SECRET_VIDEO)->toContain(SECRET_DESCRIPTION)
        ->and(page($site, '2026.html'))->toContain(SECRET_TOPIC)->toContain(SECRET_DESCRIPTION);
});

it('escapes the description and keeps its line breaks', function (): void {
    $site = buildSite('animation', ['JAM_TOPIC' => SECRET_TOPIC, 'JAM_TOPIC_DESCRIPTION' => "First line\n<b>Second</b> line"], AFTER);
    $escaped = "First line\n&lt;b&gt;Second&lt;/b&gt; line";

    expect(page($site, 'index.html'))->toContain($escaped)->not->toContain('<b>Second</b>')
        ->and(page($site, '2026.html'))->toContain($escaped);
});

it('hides the description block without a description', function (): void {
    $html = page(buildSite('animation', ['JAM_TOPIC' => SECRET_TOPIC], AFTER), 'index.html');

    expect($html)->toMatch('/id="topic-description" class="\\s*hidden/');
});

it('does not apply the secret to older jams', function (): void {
    expect(page(buildSite('animation', SECRETS, AFTER), '2025.html'))
        ->toContain('Earlier Topic')
        ->not->toContain(SECRET_TOPIC);
});

it('hides the block after the jam has ended', function (): void {
    expect(page(buildSite('animation', SECRETS, '2026-11-23T12:00:00+01:00'), 'index.html'))->not->toContain('id="topic-release"');
});

it('generates the function configuration from the jam data', function (): void {
    $site = buildSite('animation', SECRETS, BEFORE);
    $config = json_decode((string) file_get_contents("{$site}/functions/api/_topic-config.json"), true);

    expect($config['year'])->toBe(2026)
        ->and((new DateTimeImmutable($config['release']))->getTimestamp())->toBe((new DateTimeImmutable('2026-11-20T18:00:00+01:00'))->getTimestamp())
        ->and(file_exists("{$site}/functions/api/topic.js"))->toBeTrue()
        ->and(file_exists("{$site}/functions/api/_topic-logic.js"))->toBeTrue();
});

it('counts down to the topic in the hero box before the release, without the topic', function (): void {
    $html = page(buildSite('animation', SECRETS, BEFORE), 'index.html');
    $hero = substr($html, (int) strpos($html, 'id="upcoming-jam"'), (int) strpos($html, '<main') - (int) strpos($html, 'id="upcoming-jam"'));

    expect($hero)->toContain('id="hero-topic-countdown"')->toContain('Topic reveal in')->toContain('Friday, 20 November, 18:00')
        ->toMatch('/id="hero-topic" class="\s*hidden/')
        ->and(deployedContains(buildSite('animation', SECRETS, BEFORE), SECRET_TOPIC))->toBeFalse();
});

it('shows the topic and the first paragraph of its description in the hero box after the release', function (): void {
    $secrets = ['JAM_TOPIC' => SECRET_TOPIC, 'JAM_TOPIC_DESCRIPTION' => "HERO-PARAGRAPH-ONE\n\nBLOCK-PARAGRAPH-TWO"];
    $html = page(buildSite('animation', $secrets, AFTER), 'index.html');
    $start = (int) strpos($html, 'id="upcoming-jam"');
    $hero = substr($html, $start, (int) strpos($html, '<main') - $start);

    expect($hero)->toMatch('/id="hero-topic" class="\s*mt-3/')->toContain(SECRET_TOPIC)
        ->toContain('HERO-PARAGRAPH-ONE')->not->toContain('BLOCK-PARAGRAPH-TWO')
        ->toContain('href="#topic-release"')
        ->toMatch('/id="hero-topic-countdown" class="\s*hidden/')
        // The topic block further down keeps the whole description.
        ->and($html)->toContain("HERO-PARAGRAPH-ONE\n\nBLOCK-PARAGRAPH-TWO");
});

it('keeps the topic in the hero box while the jam is running', function (): void {
    $html = page(buildSite('animation', SECRETS, '2026-11-21T14:00:00+01:00'), 'index.html');
    $start = (int) strpos($html, 'id="upcoming-jam"');

    expect($start)->toBeGreaterThan(0)
        ->and(substr($html, $start, (int) strpos($html, '<main') - $start))->toContain('Happening now')->toContain(SECRET_TOPIC);
});
