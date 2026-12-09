<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Discord;

/**
 * The calls of the Discord REST API that the jam:discord-* commands need, all for one server (guild).
 *
 * A channel is an array with id, name, type, parent_id, position and permission_overwrites
 * (each with id, type 0 for a role or 1 for a member, allow and deny as strings of the permission bits).
 * A role has id, name, position, managed, color (0 for none) and hoist (shown separately in the member list). A member has user (id, username, global_name), nick and roles.
 *
 * @phpstan-type Overwrite array{id: string, type: int, allow: string, deny: string}
 * @phpstan-type Channel array{id: string, name: string, type: int, parent_id: string|null, position: int, permission_overwrites: array<int, Overwrite>}
 * @phpstan-type Role array{id: string, name: string, position: int, managed: bool, color: int, hoist: bool}
 * @phpstan-type Member array{user: array{id: string, username: string, global_name: string|null}, nick: string|null, roles: array<int, string>}
 */
interface DiscordApi
{
    public const TEXT = 0;
    public const VOICE = 2;
    public const CATEGORY = 4;
    public const ANNOUNCEMENT = 5;
    public const STAGE = 13;
    public const FORUM = 15;

    public function guildId(): string;

    /** @return array<int, Channel> */
    public function channels(): array;

    /** @return array<int, Role> */
    public function roles(): array;

    /**
     * @param array<string, mixed> $data name, mentionable, hoist, permissions, color
     * @return Role
     */
    public function createRole(array $data): array;

    public function deleteRole(string $id): void;

    /** @param array<string, mixed> $data for example color and hoist */
    public function modifyRole(string $id, array $data): void;

    /**
     * @param array<string, mixed> $data name, type, parent_id, permission_overwrites
     * @return Channel
     */
    public function createChannel(array $data): array;

    /** @param array<string, mixed> $data for example parent_id and lock_permissions */
    public function modifyChannel(string $id, array $data): void;

    public function deleteChannel(string $id): void;

    /** Adds or replaces one permission overwrite of a channel. */
    public function setPermission(string $channelId, string $overwriteId, int $type, string $allow, string $deny): void;

    /**
     * Members whose username or nickname starts with the query.
     *
     * @return array<int, Member>
     */
    public function searchMembers(string $query): array;

    /**
     * One member by the id of the user, null when the user is not on the server.
     *
     * @return Member|null
     */
    public function memberById(string $userId): ?array;

    public function addMemberRole(string $userId, string $roleId): void;

    /**
     * Every member of the server.
     *
     * @return array<int, Member>
     */
    public function members(): array;

    /**
     * Moves roles: position 1 is just above @everyone.
     *
     * @param array<int, array{id: string, position: int}> $positions
     */
    public function setRolePositions(array $positions): void;

    /** The position of the highest role of the bot: it can only move roles below it. */
    public function botPosition(): int;
}
