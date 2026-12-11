<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine;

use Carbon\CarbonImmutable;

/**
 * Settings of the team repositories at /repo, where a team requests a private GitHub repository made from the
 * template of its engine.
 *
 * It uses the database and the mails of the registration form, so it needs the form. The teams are the ones of the
 * upload page, see Rooms::teams(). Organisers move or release repositories at /admin/repos.
 */
class Repos
{
    public static function enabled(): bool
    {
        return (bool) config('jam.repos.enabled', false) && Registration::enabled();
    }

    /** The jam of the registration form. */
    public static function year(): ?int
    {
        return Registration::year();
    }

    /** From this time on, no team can request a repository: the setting, or else the end of the jam. */
    public static function closes(): ?CarbonImmutable
    {
        $closes = JamSchedule::parse(config('jam.repos.closes'));
        if ($closes !== null) {
            return $closes;
        }

        $jam = JamData::getJam((int) self::year()) ?? [];

        return JamSchedule::parse($jam['enddate'] ?? null);
    }

    /** Whether teams can still request. The menu links the page until then. */
    public static function isOpen(): bool
    {
        $closes = self::closes();

        return self::enabled() && ($closes === null || CarbonImmutable::now()->lessThanOrEqualTo($closes));
    }

    /**
     * The engines to choose from, each with its template repository. Entries without a template are left out.
     *
     * @return array<int, array{key: string, label: string, template: string}>
     */
    public static function engines(): array
    {
        $engines = [];

        foreach ((array) config('jam.repos.engines', []) as $key => $engine) {
            $engine = (array) $engine;
            $template = trim(self::string($engine['template'] ?? ''));
            if (!is_string($key) || $template === '') {
                continue;
            }

            $engines[] = ['key' => $key, 'label' => trim(self::string($engine['label'] ?? $key)) ?: $key, 'template' => $template];
        }

        return $engines;
    }

    /**
     * The settings the Pages Functions need. They are bundled into the function, not published.
     *
     * @return array<string, mixed>
     */
    public static function functionConfig(): array
    {
        $registration = Registration::functionConfig();
        $teams = Rooms::teams();
        $max = config('jam.repos.max_users');

        return [
            'year' => (int) self::year(),
            'siteName' => $registration['siteName'],
            'siteUrl' => $registration['siteUrl'],
            'active' => (bool) config('jam.repos.enabled', false),
            'closes' => self::closes()?->toIso8601String(),
            'org' => trim(self::string(config('jam.repos.org', ''))),
            'name' => trim(self::string(config('jam.repos.name', ''))) ?: '{year}-{team}',
            'maxUsers' => max(1, is_numeric($max) ? (int) $max : 10),
            'engines' => self::engines(),
            'teams' => $teams === null ? null : array_map(fn(array $team): array => ['name' => $team['name'], 'slug' => $team['slug']], $teams),
            'from' => $registration['from'],
            'replyTo' => $registration['replyTo'],
        ];
    }

    protected static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
