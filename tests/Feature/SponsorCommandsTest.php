<?php

declare(strict_types=1);

const SPONSOR_HOMEPAGE = <<<'YAML'
    hero: { title: 'Test Jam', description: 'A test.', images: [] }
    # Highlights in the short form, which a full dump of the file would rewrite.
    highlights:
      - icon: document
        title: '1 Topic'
        text: 'One.'
    sponsors:
      title: 'Our Sponsors'
      items:
        -
          name: 'Old Sponsor'
          url: 'https://old.example.test/'
          logo: sponsor_old-sponsor.svg
          width: 247
          height: 64

    # A key after the sponsors stays where it is.
    about: { title: 'About it', markdown: 'Some text.' }

    YAML;

/** The part of SPONSOR_HOMEPAGE before the sponsors, which the commands must not touch. */
function sponsorHead(): string
{
    return substr(SPONSOR_HOMEPAGE, 0, (int) strpos(SPONSOR_HOMEPAGE, 'sponsors:'));
}

function sponsorSite(): string
{
    $site = fixtureCopy('animation');
    file_put_contents("{$site}/_data/homepage.yaml", SPONSOR_HOMEPAGE);
    mkdir("{$site}/_input/sponsor", 0755, true);
    file_put_contents("{$site}/_media/sponsor_old-sponsor.svg", '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 166 43"/>');

    return $site;
}

it('adds an SVG sponsor at the height of the page and leaves the rest of the file alone', function (): void {
    $site = sponsorSite();
    file_put_contents("{$site}/_input/sponsor/logo.svg", '<?xml version="1.0"?>' . "\n" . '<svg id="a" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 365.159 376.949"><path d="M0 0h1"/></svg>');

    $process = runWithInput($site, 'jam:add-sponsor', ['Softwarepark Hagenberg', 'https://www.softwarepark-hagenberg.at/', '1']);
    $yaml = (string) file_get_contents("{$site}/_data/homepage.yaml");
    $sponsors = Symfony\Component\Yaml\Yaml::parse($yaml)['sponsors']['items'];

    expect($process->getExitCode())->toBe(0, $process->getOutput() . $process->getErrorOutput())
        ->and($yaml)->toStartWith(sponsorHead())
        ->and($yaml)->toEndWith("\n\n# A key after the sponsors stays where it is.\nabout: { title: 'About it', markdown: 'Some text.' }\n")
        ->and(file_exists("{$site}/_media/sponsor_softwarepark-hagenberg.svg"))->toBeTrue()
        ->and($sponsors)->toHaveCount(2)
        ->and($sponsors[1])->toBe([
            'name' => 'Softwarepark Hagenberg',
            'url' => 'https://www.softwarepark-hagenberg.at/',
            'logo' => 'sponsor_softwarepark-hagenberg.svg',
            'width' => 62,
            'height' => 64,
        ]);
});

it('takes the size of an SVG from its width and height before its viewBox', function (): void {
    $site = sponsorSite();
    file_put_contents("{$site}/_input/sponsor/wide.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="166px" height="43px" viewBox="0 0 10 10"/>');

    $process = runWithInput($site, 'jam:add-sponsor', ['Wide Sponsor', 'wide.example.test', '0']);
    $sponsors = Symfony\Component\Yaml\Yaml::parseFile("{$site}/_data/homepage.yaml")['sponsors']['items'];

    expect($process->getExitCode())->toBe(0, $process->getOutput() . $process->getErrorOutput())
        ->and($sponsors[0])->toMatchArray(['name' => 'Wide Sponsor', 'url' => 'https://wide.example.test', 'width' => 247, 'height' => 64]);
});

it('removes a sponsor with its logo and leaves the rest of the file alone', function (): void {
    $site = sponsorSite();

    $process = runWithInput($site, 'jam:remove-sponsor', ['Old Sponsor (sponsor_old-sponsor.svg)', 'yes']);
    $yaml = (string) file_get_contents("{$site}/_data/homepage.yaml");

    expect($process->getExitCode())->toBe(0, $process->getOutput() . $process->getErrorOutput())
        ->and($yaml)->toStartWith(sponsorHead())
        ->and($yaml)->toContain("about: { title: 'About it', markdown: 'Some text.' }")
        ->and($yaml)->not->toContain('Old Sponsor')
        ->and(Symfony\Component\Yaml\Yaml::parse($yaml)['sponsors'])->toBe(['title' => 'Our Sponsors', 'items' => []])
        ->and(file_exists("{$site}/_media/sponsor_old-sponsor.svg"))->toBeFalse();
});

it('adds the sponsors section to a home page without one', function (): void {
    $site = fixtureCopy('animation');
    $before = (string) file_get_contents("{$site}/_data/homepage.yaml");
    mkdir("{$site}/_input/sponsor", 0755, true);
    file_put_contents("{$site}/_input/sponsor/logo.svg", '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 64"/>');

    $process = runWithInput($site, 'jam:add-sponsor', ['First Sponsor', 'https://first.example.test']);
    $yaml = (string) file_get_contents("{$site}/_data/homepage.yaml");

    expect($process->getExitCode())->toBe(0, $process->getOutput() . $process->getErrorOutput())
        ->and($yaml)->toStartWith(rtrim($before, "\n") . "\nsponsors:\n")
        ->and(Symfony\Component\Yaml\Yaml::parse($yaml)['sponsors']['items'][0])->toMatchArray(['logo' => 'sponsor_first-sponsor.svg', 'width' => 128, 'height' => 64]);
});

it('keeps a pixel logo at three times the shown height, so that it stays sharp', function (): void {
    $site = sponsorSite();
    exec('magick -size 1200x600 xc:red "' . $site . '/_input/sponsor/logo.png"');

    $process = runWithInput($site, 'jam:add-sponsor', ['Pixel Sponsor', 'https://pixel.example.test', '1']);
    $sponsor = Symfony\Component\Yaml\Yaml::parseFile("{$site}/_data/homepage.yaml")['sponsors']['items'][1];
    $size = getimagesize("{$site}/_media/sponsor_pixel-sponsor.webp");

    expect($process->getExitCode())->toBe(0, $process->getOutput() . $process->getErrorOutput())
        ->and([$size[0], $size[1]])->toBe([384, 192])
        ->and($sponsor)->toMatchArray(['logo' => 'sponsor_pixel-sponsor.webp', 'width' => 128, 'height' => 64]);
})->skip(fn(): bool => !magickAvailable(), 'ImageMagick (magick) is not installed');

it('gives square and wide logos about the same area on the home page', function (): void {
    $site = buildSite('animation', prepare: function (string $site): void {
        file_put_contents("{$site}/_data/homepage.yaml", "sponsors:\n  items:\n"
            . "    - { name: 'Square', logo: square.svg, width: 64, height: 64 }\n"
            . "    - { name: 'Wide', logo: wide.svg, width: 256, height: 64 }\n"
            . "    - { name: 'Very Wide', logo: very-wide.svg, width: 640, height: 64 }\n", FILE_APPEND);
    });
    $html = page($site, 'index.html');

    expect($html)->toMatch('/alt="Square"\s+width="100" height="100"/')
        ->toMatch('/alt="Wide"\s+width="202" height="51"/')
        // Very wide logos are limited in width rather than drawn wider than a slide.
        ->toMatch('/alt="Very Wide"\s+width="240" height="24"/');
});
