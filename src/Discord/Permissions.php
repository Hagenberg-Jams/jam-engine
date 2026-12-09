<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Discord;

/** Permission bits of Discord, and the ones a team gets in its own channels. */
class Permissions
{
    public const VIEW_CHANNEL = 1 << 10;
    public const SEND_MESSAGES = 1 << 11;
    public const MANAGE_MESSAGES = 1 << 13;
    public const CONNECT = 1 << 20;
    public const SPEAK = 1 << 21;
    public const MUTE_MEMBERS = 1 << 22;
    public const DEAFEN_MEMBERS = 1 << 23;
    public const MOVE_MEMBERS = 1 << 24;
    /** In a channel, Discord calls it "Manage Permissions": it edits the permission overwrites of the channel. */
    public const MANAGE_ROLES = 1 << 28;
    public const PIN_MESSAGES = 1 << 51;

    /**
     * Everyone can read and write in every team channel. The team moderates its own: it deletes and pins messages,
     * and with Manage Permissions it can shut a single person out of its channel. Discord only lets it grant what it
     * has itself.
     */
    public static function teamText(): int
    {
        return self::MANAGE_MESSAGES | self::PIN_MESSAGES | self::MANAGE_ROLES;
    }

    /** In its voice channel, the team also mutes, deafens and disconnects people (Move Members). */
    public static function teamVoice(): int
    {
        return self::MANAGE_MESSAGES | self::MUTE_MEMBERS | self::DEAFEN_MEMBERS | self::MOVE_MEMBERS | self::MANAGE_ROLES;
    }

    /** Whether all bits of $needed are in $bits, both as Discord sends them: decimal strings. */
    public static function contains(string $bits, int $needed): bool
    {
        return ((int) $bits & $needed) === $needed;
    }
}
