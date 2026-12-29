<?php

declare(strict_types=1);

use HagenbergJams\JamEngine\FileSize;

it('formats the size of a download', function (int $bytes, string $expected): void {
    expect(FileSize::format($bytes))->toBe($expected);
})->with([
    [300, '1 kB'],
    [512_000, '512 kB'],
    [1_000_000, '1 MB'],
    [8_440_000, '8.4 MB'],
    [84_300_000, '84 MB'],
    [999_600_000, '1000 MB'],
    [1_420_000_000, '1.4 GB'],
    [12_000_000_000, '12 GB'],
]);
