<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Services;

use Hyde\Hyde;

/**
 * Small variants of an image for a card, made while the pages are built.
 *
 * They are written into the built site, not into the media folder of the sources, so no source file changes and
 * nothing new has to be committed. Without the GD extension there are no variants and the page uses the original.
 */
class CardImages
{
    /** Widths in pixels: a card is about 400 CSS pixels wide, and up to full width on a phone. */
    private const WIDTHS = [480, 960];

    private const QUALITY = 80;

    /** @var array<string, array{width: int, height: int, variants: array<int, string>}|null> */
    private static array $cache = [];

    /**
     * The `src`, `srcset`, width and height for an image of the media folder, such as "2025/space-game_header.webp".
     *
     * @return array{src: string, srcset: string|null, width: int|null, height: int|null}
     */
    public static function attributes(string $image): array
    {
        $image = ltrim(str_replace('\\', '/', $image), '/');
        $original = '/' . Hyde::getMediaOutputDirectory() . '/' . $image;
        $entry = self::$cache[$image] ??= self::make($image);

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

    /** @return array{width: int, height: int, variants: array<int, string>}|null */
    private static function make(string $image): ?array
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

        foreach (self::WIDTHS as $width) {
            if ($size[0] <= $width) {
                continue;
            }
            $file = "{$directory}{$name}-{$width}w.webp";
            $target = Hyde::sitePath(Hyde::getMediaOutputDirectory() . '/' . $file);

            if (!is_file($target)) {
                $picture ??= @imagecreatefromstring((string) file_get_contents($source));
                if ($picture === false || !self::write($picture, $width, $target)) {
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
