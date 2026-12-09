<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Discord;

use Illuminate\Support\Str;

/** How teams, categories and people are named on Discord. */
class Names
{
    /** Discord allows 100 characters for names of roles and channels. */
    public const MAX = 100;

    /** Channels per category, a limit of Discord. Each team has two. */
    public const CHANNELS_PER_CATEGORY = 50;

    /** Role and voice channel keep the name of the team. */
    public static function team(string $team): string
    {
        return mb_substr(trim($team), 0, self::MAX);
    }

    /** Text channels are lower case without spaces, so they take the slug of the team, like the upload page. */
    public static function text(string $team): string
    {
        return mb_substr(Str::slug($team), 0, self::MAX);
    }

    /** The key to compare channels and roles of one team: "Pixel Pirates", "pixel-pirates" and "🏴‍☠️ Pixel Pirates" are one. */
    public static function key(string $name): string
    {
        return Str::slug($name);
    }

    /** `Teams {year}`, and `Teams {year} (2)` and so on once the first category is full. */
    public static function category(string $pattern, int $year, int $index = 0): string
    {
        $name = str_replace('{year}', (string) $year, $pattern);

        return $index === 0 ? $name : $name . ' (' . ($index + 1) . ')';
    }

    /** Whether a category belongs to the pattern for this year, the first one or a later one. */
    public static function isCategory(string $name, string $pattern, int $year): bool
    {
        $base = self::category($pattern, $year);

        return $name === $base || preg_match('/^' . preg_quote($base, '/') . ' \(\d+\)$/', $name) === 1;
    }

    /** The year in the name of a category of the pattern, for example 2024 for "Archive 2024". */
    public static function categoryYear(string $name, string $pattern): ?int
    {
        $regex = '/^' . str_replace(preg_quote('{year}', '/'), '(\d{4})', preg_quote($pattern, '/')) . '(?: \(\d+\))?$/';

        return preg_match($regex, $name, $match) === 1 ? (int) $match[1] : null;
    }

    /**
     * A Discord name from the registration, as the admin page compares them: lower case, without a leading @,
     * and without the old #1234 suffix.
     */
    public static function discord(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = ltrim($name, '@');

        return trim((string) preg_replace('/#\d{1,4}$/', '', $name));
    }

    /**
     * The names to look for, from what someone wrote into the Discord field: the whole entry first, then each part.
     * People write "Nexilon / nexilon", "nexilon (Nexilon)", "Pete, pixelpete", "Pete - 123456789012345678" or
     * "username: pixelpete". A user id, 17 to 20 digits or a link discord.com/users/<id>, is one of the parts.
     *
     * @return array<int, string>
     */
    public static function discordCandidates(string $entry): array
    {
        $entry = (string) preg_replace('~https?://(?:www\.)?discord(?:app)?\.com/users/(\d+)\S*~i', ' / $1 / ', $entry);
        $parts = preg_split('~[/,;|+()\[\]{}<>\r\n]|\s[-–&]\s|\s(?:or|oder|and|und)\s~iu', $entry) ?: [];

        $candidates = [];
        foreach ([$entry, ...$parts] as $part) {
            $part = (string) preg_replace('~^\s*(?:discord|user\s?name|display\s?name|global\s?name|name|nick(?:name)?|id)\s*[:=]\s*~iu', '', $part);
            $name = self::discord($part);
            if (preg_match('/[\p{L}\p{N}]/u', $name) === 1) {
                $candidates[] = $name;
            }
        }

        return array_values(array_unique($candidates));
    }

    /** Whether a name is the id of a Discord user rather than a name. */
    public static function isUserId(string $name): bool
    {
        return preg_match('/^\d{17,20}$/', $name) === 1;
    }

    /**
     * The color of the role of the team at $index: round robin through $palette (hex like #1ABC9C), or else a color of
     * its own. Those spread the hue by the golden angle, so that neighbours differ, with a saturation and lightness
     * that read well on the light and the dark theme of Discord.
     *
     * @param array<int, string> $palette
     */
    public static function color(int $index, array $palette = []): int
    {
        $palette = array_values(array_filter(array_map(fn(string $hex): string => ltrim(trim($hex), '#'), $palette), fn(string $hex): bool => preg_match('/^[0-9a-f]{6}$/i', $hex) === 1));
        if ($palette !== []) {
            return (int) hexdec($palette[$index % count($palette)]);
        }

        $hue = fmod(15 + $index * 137.508, 360) / 360;
        [$saturation, $lightness] = [0.65, 0.58];
        $q = $lightness + $saturation - $lightness * $saturation;
        $p = 2 * $lightness - $q;
        $channel = function (float $t) use ($p, $q): int {
            $t = $t < 0 ? $t + 1 : ($t > 1 ? $t - 1 : $t);
            $value = match (true) {
                $t < 1 / 6 => $p + ($q - $p) * 6 * $t,
                $t < 1 / 2 => $q,
                $t < 2 / 3 => $p + ($q - $p) * (2 / 3 - $t) * 6,
                default => $p,
            };

            return (int) round($value * 255);
        };

        return ($channel($hue + 1 / 3) << 16) | ($channel($hue) << 8) | $channel($hue - 1 / 3);
    }

    /** Emoji for the reaction roles: the letters 🇦 to 🇿, then 0️⃣ to 9️⃣, then none. */
    public static function emoji(int $index): string
    {
        if ($index < 26) {
            return (string) mb_chr(0x1F1E6 + $index);
        }

        return $index < 36 ? ($index - 26) . "\u{FE0F}\u{20E3}" : '';
    }
}
