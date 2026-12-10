<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Helpers;

use Symfony\Component\Yaml\Yaml;

/**
 * Writes the sponsors of _data/homepage.yaml and works out the size of a logo.
 *
 * Only the top-level `sponsors:` block of the file is replaced, so the rest keeps its formatting and comments.
 */
class SponsorFile
{
    /** The height at which the home page shows the logos. */
    public const LOGO_HEIGHT = 64;

    /**
     * @param array<mixed> $sponsors The new value of the `sponsors` key, as read from the file
     */
    public static function writeSponsors(string $file, array $sponsors): void
    {
        $content = file_exists($file) ? (string) file_get_contents($file) : '';
        $block = Yaml::dump(['sponsors' => $sponsors], 10, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);

        // From the `sponsors:` line up to the next line at the top level (a key or a comment), or the end of the file.
        $pattern = '/^sponsors:.*?(?=^[^\s-]|\z)/ms';

        if (preg_match($pattern, $content) === 1) {
            // Keeps the blank lines between the block and the next key.
            $content = (string) preg_replace_callback(
                $pattern,
                fn(array $match): string => $block . str_repeat("\n", max(0, strlen($match[0]) - strlen(rtrim($match[0], "\n")) - 1)),
                $content,
                1,
            );
        } else {
            $content = ($content === '' ? '' : rtrim($content, "\n") . "\n") . $block;
        }

        file_put_contents($file, $content);
    }

    /**
     * Width and height for a logo shown at LOGO_HEIGHT, so that the page reserves the right space.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function displaySize(string $path): ?array
    {
        $size = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg'
            ? self::svgSize($path)
            : self::pixelSize($path);

        if ($size === null || $size[0] <= 0 || $size[1] <= 0) {
            return null;
        }

        return [max(1, (int) round($size[0] * self::LOGO_HEIGHT / $size[1])), self::LOGO_HEIGHT];
    }

    /**
     * The size of an SVG from its width and height, or else from its viewBox.
     *
     * @return array{0: float, 1: float}|null
     */
    protected static function svgSize(string $path): ?array
    {
        $content = @file_get_contents($path);
        if ($content === false || preg_match('/<svg\b[^>]*>/is', $content, $tag) !== 1) {
            return null;
        }

        $attribute = function (string $name) use ($tag): ?string {
            return preg_match('/\s' . $name . '\s*=\s*["\']([^"\']*)["\']/i', $tag[0], $match) === 1 ? trim($match[1]) : null;
        };

        $width = $attribute('width');
        $height = $attribute('height');
        // Only absolute sizes count, a percentage says nothing about the aspect ratio.
        if ($width !== null && $height !== null
            && preg_match('/^([\d.]+)(px)?$/i', $width, $w) === 1 && preg_match('/^([\d.]+)(px)?$/i', $height, $h) === 1) {
            return [(float) $w[1], (float) $h[1]];
        }

        $viewBox = $attribute('viewBox');
        if ($viewBox !== null) {
            $parts = preg_split('/[\s,]+/', $viewBox) ?: [];
            if (count($parts) === 4) {
                return [(float) $parts[2], (float) $parts[3]];
            }
        }

        return null;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    protected static function pixelSize(string $path): ?array
    {
        $info = @getimagesize($path);

        return $info === false ? null : [(float) $info[0], (float) $info[1]];
    }
}
