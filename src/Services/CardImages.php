<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Services;

use Hyde\Hyde;

/**
 * Small variants of an image for a card, made while the pages are built.
 *
 * They are written into the built site, not into the media folder of the sources, so no source file changes and
 * nothing new has to be committed. A copy is kept in a cache folder, so a later build only makes what is new. Without the GD extension there are no variants and the page uses the original.
 */
class CardImages
{
    /** Widths in pixels: a card is about 400 CSS pixels wide, and up to full width on a phone. */
    private const WIDTHS = [480, 960];

    private const QUALITY = 80;

    /** Where finished variants are kept between builds, relative to the site. Not committed. */
    public const CACHE = '.cache/card-images';

    /** @var array<string, array{width: int, height: int, variants: array<int, string>}|null> */
    private static array $cache = [];

    /**
     * The `src`, `srcset`, width and height for an image of the media folder, such as "2025/space-game_header.webp".
     *
     * @param  array<int, int>  $widths  The widths of the variants, smallest first
     * @return array{src: string, srcset: string|null, width: int|null, height: int|null}
     */
    public static function attributes(string $image, array $widths = self::WIDTHS): array
    {
        $image = ltrim(str_replace('\\', '/', $image), '/');
        $original = '/' . Hyde::getMediaOutputDirectory() . '/' . $image;
        $entry = self::$cache[$image . '@' . implode(',', $widths)] ??= self::make($image, $widths);

        if ($entry === null) {
            return ['src' => $original, 'srcset' => null, 'width' => null, 'height' => null];
        }

        $sources = [];
        foreach ($entry['variants'] as $width => $url) {
            $sources[] = "{$url} {$width}w";
        }
        $smallest = $entry['variants'] === [] ? $original : reset($entry['variants']);

        return [
            'src' => $smallest,
            'srcset' => $sources === [] ? null : implode(', ', [...$sources, "{$original} {$entry['width']}w"]),
            'width' => $entry['width'],
            'height' => $entry['height'],
        ];
    }

    /**
     * @param  array<int, int>  $widths
     * @return array{width: int, height: int, variants: array<int, string>}|null
     */
    private static function make(string $image, array $widths): ?array
    {
        $source = Hyde::path(Hyde::getMediaDirectory() . '/' . $image);
        $size = is_file($source) ? @getimagesize($source) : false;
        if ($size === false) {
            return null;
        }

        $entry = ['width' => $size[0], 'height' => $size[1], 'variants' => []];
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            return $entry;
        }

        $directory = dirname($image) === '.' ? '' : dirname($image) . '/';
        $name = pathinfo($image, PATHINFO_FILENAME);
        $picture = null;
        $hash = null;

        foreach ($widths as $width) {
            if ($size[0] <= $width) {
                continue;
            }
            $file = "{$directory}{$name}-{$width}w.webp";
            $target = Hyde::sitePath(Hyde::getMediaOutputDirectory() . '/' . $file);

            // A local build keeps the media of the last one. A variant older than its source is made again.
            if (!is_file($target) || filemtime($target) < filemtime($source)) {
                // Kept between builds under the content of the source, as the built site is emptied before each build.
                $hash ??= sha1_file($source);
                $kept = Hyde::path(self::CACHE . "/{$hash}-{$width}.webp");
                if (!is_file($kept)) {
                    $picture ??= @imagecreatefromstring((string) file_get_contents($source));
                    if ($picture === false || !self::write($picture, $width, $kept)) {
                        continue;
                    }
                }
                if (!is_dir(dirname($target))) {
                    mkdir(dirname($target), 0777, true);
                }
                if (!copy($kept, $target)) {
                    continue;
                }
            }
            $entry['variants'][$width] = '/' . Hyde::getMediaOutputDirectory() . '/' . $file;
        }

        return $entry;
    }

    private static function write(\GdImage $picture, int $width, string $target): bool
    {
        $scaled = imagescale($picture, $width, -1, IMG_BICUBIC);
        if ($scaled === false) {
            return false;
        }
        imagepalettetotruecolor($scaled);
        imagesavealpha($scaled, true);

        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0777, true);
        }

        return imagewebp($scaled, $target, self::QUALITY);
    }
}
