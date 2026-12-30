<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Actions;

use HagenbergJams\JamEngine\Registration;
use HagenbergJams\JamEngine\Repos;
use HagenbergJams\JamEngine\Rooms;
use Hyde\Framework\Features\BuildTasks\PostBuildTask;

/**
 * Adds the Pages Functions of the registration form to functions/, with the settings they need.
 *
 * The admin and edit pages are left out of the sitemap, because they are of no use to search engines.
 */
class PrepareRegistrationBuildTask extends PostBuildTask
{
    protected static string $message = 'Preparing the registration functions';

    /** Function files, relative to resources/functions/api. */
    protected const FILES = [
        '_shared.js',
        '_registration-logic.js',
        '_access.js',
        'registration/index.js',
        'registration/self.js',
        'admin/_middleware.js',
        'admin/registrations.js',
        'admin/export.js',
    ];

    /** Function files of the room choice, which uses the database of the registration. */
    protected const ROOM_FILES = [
        '_rooms-logic.js',
        'rooms/index.js',
        'admin/rooms.js',
    ];

    /** Function files of the team repositories, which use the database and the mails of the registration. */
    protected const REPO_FILES = [
        '_repos-logic.js',
        'repos/index.js',
        'admin/repos.js',
    ];

    public function handle(): void
    {
        $target = base_path('functions/api');

        if (!Registration::enabled()) {
            // Remove the files of an earlier build, so a disabled form cannot be reached.
            // The upload page, which runs after this task, brings back the admin files it shares.
            foreach ([...array_diff(self::FILES, ['_shared.js']), ...self::ROOM_FILES, ...self::REPO_FILES, '_registration-config.json', '_rooms-config.json', '_repos-config.json', '_access-config.json'] as $file) {
                if (is_file("{$target}/{$file}")) {
                    unlink("{$target}/{$file}");
                }
            }

            $this->skip('The registration form is disabled');

            return;
        }

        $source = dirname(__DIR__, 2) . '/resources/functions/api';

        $rooms = Rooms::enabled();
        $repos = Repos::enabled();
        foreach ([...self::FILES, ...self::ROOM_FILES, ...self::REPO_FILES] as $file) {
            if ((!$rooms && in_array($file, self::ROOM_FILES, true)) || (!$repos && in_array($file, self::REPO_FILES, true))) {
                if (is_file("{$target}/{$file}")) {
                    unlink("{$target}/{$file}");
                }

                continue;
            }

            if (!is_dir(dirname("{$target}/{$file}"))) {
                mkdir(dirname("{$target}/{$file}"), 0755, true);
            }

            copy("{$source}/{$file}", "{$target}/{$file}");
        }

        // Read by the middleware of all admin functions.
        file_put_contents("{$target}/_access-config.json", json_encode(Registration::functionConfig()['access'], JSON_PRETTY_PRINT) . "\n");

        file_put_contents(
            "{$target}/_registration-config.json",
            json_encode(Registration::functionConfig(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
        );

        if ($rooms) {
            file_put_contents(
                "{$target}/_rooms-config.json",
                json_encode(Rooms::functionConfig(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
            );
        } elseif (is_file("{$target}/_rooms-config.json")) {
            unlink("{$target}/_rooms-config.json");
        }

        if ($repos) {
            file_put_contents(
                "{$target}/_repos-config.json",
                json_encode(Repos::functionConfig(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
            );
        } elseif (is_file("{$target}/_repos-config.json")) {
            unlink("{$target}/_repos-config.json");
        }

        $this->removeFromSitemap(['admin', 'admin/registrations', 'register/edit', 'rooms', 'admin/rooms', 'repo', 'admin/repos']);
    }

    /** @param array<string> $paths */
    protected function removeFromSitemap(array $paths): void
    {
        $sitemap = base_path('_site/sitemap.xml');
        $content = is_file($sitemap) ? file_get_contents($sitemap) : false;

        if ($content === false) {
            return;
        }

        foreach ($paths as $path) {
            $content = (string) preg_replace('#<url>\s*<loc>[^<]*/' . preg_quote($path, '#') . '(\.html)?</loc>.*?</url>\s*#s', '', $content);
        }

        file_put_contents($sitemap, $content);
    }
}
