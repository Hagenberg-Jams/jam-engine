<?php

declare(strict_types=1);

it('gives a project card a small image that loads late, and leaves the source untouched', function (): void {
    if (!function_exists('imagewebp')) {
        $this->markTestSkipped('The GD extension with WebP is needed to make the variants.');
    }

    $site = buildSite('game', prepare: function (string $site): void {
        mkdir("{$site}/_media/2025", 0777, true);
        imagepng(imagecreatetruecolor(1920, 520), "{$site}/_media/2025/space-game_header.png");
        $data = "{$site}/_data/projects/2025.yaml";
        file_put_contents($data, str_replace("  winner: jury\n", "  headerimage: space-game_header.png\n  winner: jury\n", (string) file_get_contents($data)));
    });
    $html = page($site, '2025.html');

    expect($html)
        ->toContain('src="/media/2025/space-game_header-480w.webp"')
        ->toContain('/media/2025/space-game_header-480w.webp 480w, /media/2025/space-game_header-960w.webp 960w, /media/2025/space-game_header.png 1920w')
        ->toContain('width="1920" height="520"')
        ->toContain('loading="lazy"');

    expect(getimagesize("{$site}/_site/media/2025/space-game_header-480w.webp"))->toMatchArray([0 => 480, 1 => 130])
        ->and(getimagesize("{$site}/_site/media/2025/space-game_header-960w.webp"))->toMatchArray([0 => 960, 1 => 260])
        ->and(glob("{$site}/_media/2025/*"))->toHaveCount(1)
        // The variants are kept for the next build.
        ->and(glob("{$site}/.cache/card-images/*.webp"))->toHaveCount(2);
});
