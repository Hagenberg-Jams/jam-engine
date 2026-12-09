<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

/**
 * Settings of the room choice at /rooms, where the teams on site choose their room before the jam.
 *
 * It uses the database of the registration form, so it needs the form. The rooms themselves live in the database,
 * organisers manage them at /admin/rooms. `rooms.list` in the config only fills an empty year.
 * The teams are the ones of the upload page, see teams().
 */
class Rooms
{
    public static function enabled(): bool
    {
        return (bool) config('jam.rooms.enabled', false) && Registration::enabled();
    }

    /** The jam of the registration form. */
    public static function year(): ?int
    {
        return Registration::year();
    }

    /** From this time on, only organisers can move teams: the setting, or else the start of the jam. */
    public static function closes(): ?CarbonImmutable
    {
        $closes = JamSchedule::parse(config('jam.rooms.closes'));
        if ($closes !== null) {
            return $closes;
        }

        $jam = JamData::getJam((int) self::year()) ?? [];

        return JamSchedule::parse($jam['startdate'] ?? null);
    }

    /** Whether teams can still choose. The menu links the page until then. */
    public static function isOpen(): bool
    {
        $closes = self::closes();

        return self::enabled() && ($closes === null || CarbonImmutable::now()->lessThanOrEqualTo($closes));
    }

    /**
     * The rooms a year starts with.
     *
     * @return array<int, array{name: string, features: string, seats: int, max_teams: int}>
     */
    public static function defaults(): array
    {
        $rooms = [];
        $defaultTeams = self::int(config('jam.rooms.max_teams', 4), 4);

        foreach ((array) config('jam.rooms.list', []) as $room) {
            $room = (array) $room;
            $name = trim(self::string($room['name'] ?? ''));
            $seats = self::int($room['seats'] ?? 0, 0);
            if ($name === '' || $seats < 1) {
                continue;
            }

            $rooms[] = [
                'name' => $name,
                'features' => trim(self::string($room['features'] ?? '')),
                'seats' => $seats,
                'max_teams' => max(1, self::int($room['max_teams'] ?? $defaultTeams, $defaultTeams)),
            ];
        }

        return $rooms;
    }

    /**
     * The teams of the upload page from `_data/teams/{year}.yaml`, with the people each team has on site (`people`).
     * Without `people`, the function takes them from the registration of the team. Without the file (null), the
     * function takes the confirmed registrations on site. Default year: the jam of the registration form.
     *
     * @return array<int, array{name: string, slug: string, people: int|null}>|null
     */
    public static function teams(?int $year = null): ?array
    {
        $file = base_path('_data/teams/' . ($year ?? self::year()) . '.yaml');
        if (!is_file($file)) {
            return null;
        }

        $data = Yaml::parseFile($file);
        $entries = is_array($data) ? ($data['teams'] ?? $data) : [];
        $teams = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            $name = trim(self::string(is_array($entry) ? ($entry['name'] ?? '') : $entry));
            $slug = Str::slug($name);
            $people = is_array($entry) && is_numeric($entry['people'] ?? null) ? max(0, (int) $entry['people']) : null;
            if ($name !== '' && $slug !== '' && !isset($teams[$slug])) {
                $teams[$slug] = ['name' => $name, 'slug' => $slug, 'people' => $people];
            }
        }

        return array_values($teams);
    }

    /**
     * The settings the Pages Functions need. They are bundled into the function, not published.
     *
     * @return array<string, mixed>
     */
    public static function functionConfig(): array
    {
        $registration = Registration::functionConfig();

        return [
            'year' => (int) self::year(),
            'siteName' => $registration['siteName'],
            'siteUrl' => $registration['siteUrl'],
            'active' => (bool) config('jam.rooms.enabled', false),
            'closes' => self::closes()?->toIso8601String(),
            'defaults' => self::defaults(),
            'teams' => self::teams(),
            'from' => $registration['from'],
            'replyTo' => $registration['replyTo'],
        ];
    }

    protected static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    protected static function int(mixed $value, int $default): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }
}
