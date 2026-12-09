<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine;

use Carbon\CarbonImmutable;

/**
 * Settings of the room choice at /rooms, where confirmed teams on site choose their room before the jam.
 *
 * It uses the database of the registration form, so it needs the form. The rooms themselves live in the database,
 * organisers manage them at /admin/rooms. `rooms.list` in the config only fills an empty year.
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
