<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine;

/**
 * The admin pages of a site, for organisers behind Cloudflare Access. Which ones exist depends on what the site uses.
 */
class AdminAreas
{
    /** @return array<string, array{label: string, description: string}> Keyed by the path below /admin */
    public static function all(): array
    {
        return array_filter([
            'registrations' => Registration::enabled() ? ['label' => 'Registrations', 'description' => 'The registered teams and their members.'] : null,
            'rooms' => Rooms::enabled() ? ['label' => 'Rooms', 'description' => 'Which team sets up in which room.'] : null,
            'repos' => Repos::enabled() ? ['label' => 'Repos', 'description' => 'The team repositories and who has a seat in them.'] : null,
            'submissions' => Submission::enabled() ? ['label' => 'Submissions', 'description' => 'What the teams have uploaded.'] : null,
        ]);
    }
}
