<?php

declare(strict_types=1);

/**
 * Opens a pull request in every site that uses the engine, to update package and shared workflow to a release.
 *
 *     composer update-sites -- v0.4.11                                  every site of the organisation
 *     composer update-sites -- v0.4.11 Hagenberg-Jams/some-site     only these sites
 *
 * Needs git, composer and an authenticated gh. Each site is cloned into a temporary folder, so local checkouts,
 * linked engines and uncommitted files do not matter. A site is skipped if it is already on the release or if
 * the branch engine-<version> exists, so the script can run again after a failure.
 */

const ORGANISATION = 'Hagenberg-Jams';
const ENGINE = 'Hagenberg-Jams/jam-engine';
const PACKAGE = 'hagenberg-jams/jam-engine';

/**
 * Runs a command and returns its output. Stops the script when it fails, unless $allowFailure is set.
 *
 * @param list<string> $command
 */
function run(array $command, ?string $cwd = null, bool $allowFailure = false): string
{
    // Files instead of pipes, so that a command with a lot of output on both cannot block.
    $out = (string) tempnam(sys_get_temp_dir(), 'out');
    $err = (string) tempnam(sys_get_temp_dir(), 'err');
    $process = proc_open($command, [1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes, $cwd);
    if (!is_resource($process)) {
        fail('Could not start: ' . implode(' ', $command));
    }

    $code = proc_close($process);
    $output = (string) file_get_contents($out);
    $errors = (string) file_get_contents($err);
    unlink($out);
    unlink($err);

    if ($code !== 0 && !$allowFailure) {
        fail(implode(' ', $command) . " failed with {$code}:\n" . trim($errors . "\n" . $output));
    }

    return trim($code === 0 ? $output : '');
}

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

/**
 * The command for Composer. Run through `composer update-sites`, Composer names its own binary, which also works on
 * Windows, where a command without a shell cannot start composer.bat.
 *
 * @return list<string>
 */
function composer(): array
{
    $binary = getenv('COMPOSER_BINARY');

    return is_string($binary) && $binary !== '' ? [PHP_BINARY, $binary] : ['composer'];
}

/** Removes a folder with a git checkout, whose files Windows keeps read-only. */
function removeFolder(string $path): void
{
    if (!is_dir($path)) {
        return;
    }

    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        /** @var SplFileInfo $item */
        @chmod($item->getPathname(), 0o777);
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}

/** @return list<string> */
function sitesOfOrganisation(): array
{
    $repositories = array_filter(explode("\n", run(['gh', 'repo', 'list', ORGANISATION, '--no-archived', '--limit', '100', '--json', 'nameWithOwner', '--jq', '.[].nameWithOwner'])));

    return array_values(array_filter($repositories, function (string $repository): bool {
        $composer = json_decode(run(['gh', 'api', "repos/{$repository}/contents/composer.json", '-H', 'Accept: application/vnd.github.raw'], allowFailure: true), true);

        return is_array($composer) && is_array($composer['require'] ?? null) && isset($composer['require'][PACKAGE]);
    }));
}

function lockedVersion(string $folder): ?string
{
    $lock = json_decode((string) file_get_contents("{$folder}/composer.lock"), true);
    $packages = is_array($lock) && is_array($lock['packages'] ?? null) ? $lock['packages'] : [];
    foreach ($packages as $package) {
        if (is_array($package) && ($package['name'] ?? null) === PACKAGE) {
            return is_string($package['version'] ?? null) ? $package['version'] : null;
        }
    }

    return null;
}

/** Points the shared workflow at the release. Returns false if a workflow uses the engine with a branch instead of a release. */
function pinWorkflows(string $folder, string $version): bool
{
    $pinned = true;
    foreach (glob("{$folder}/.github/workflows/*.yml") ?: [] as $file) {
        $content = (string) file_get_contents($file);
        $pattern = '#(' . preg_quote(ENGINE, '#') . '/\.github/workflows/[\w.-]+@)([\w./-]+)#';
        $content = (string) preg_replace_callback($pattern, function (array $match) use ($version, &$pinned): string {
            if (!preg_match('/^v\d+\.\d+\.\d+$/', $match[2])) {
                $pinned = false;

                return $match[0];
            }

            return $match[1] . $version;
        }, $content);
        file_put_contents($file, $content);
    }

    return $pinned;
}

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
$version = $arguments[1] ?? '';
if (!preg_match('/^v\d+\.\d+\.\d+$/', $version)) {
    fail('Usage: composer update-sites -- vX.Y.Z [owner/site ...]');
}

// The release only exists once the release workflow has run the tests.
$release = json_decode(run(['gh', 'release', 'view', $version, '-R', ENGINE, '--json', 'url,body'], allowFailure: true), true);
if (!is_array($release) || !is_string($release['url'] ?? null)) {
    fail("There is no release {$version} of " . ENGINE . ' yet. Wait for the release workflow, or check its tests.');
}
$releaseUrl = $release['url'];
$releaseNotes = is_string($release['body'] ?? null) ? trim($release['body']) : '';

$sites = array_slice($arguments, 2) ?: sitesOfOrganisation();
$branch = "engine-{$version}";
$results = [];

foreach ($sites as $site) {
    echo "{$site}: ";
    $folder = sys_get_temp_dir() . '/update-sites-' . bin2hex(random_bytes(4));

    try {
        run(['gh', 'repo', 'clone', $site, $folder, '--', '--depth', '1', '--quiet']);

        if (run(['git', 'ls-remote', '--heads', 'origin', $branch], $folder) !== '') {
            $results[] = "{$site}: skipped, the branch {$branch} exists already";
            echo "skipped\n";

            continue;
        }
        if (lockedVersion($folder) === $version) {
            $results[] = "{$site}: skipped, already on {$version}";
            echo "skipped\n";

            continue;
        }

        run([...composer(), 'update', PACKAGE, '--no-install', '--no-scripts', '--no-interaction'], $folder);
        if (lockedVersion($folder) !== $version) {
            $results[] = "{$site}: FAILED, composer.json does not allow {$version}. Change its constraint for " . PACKAGE . ' by hand.';
            echo "failed\n";

            continue;
        }
        $pinned = pinWorkflows($folder, $version);

        run(['git', 'switch', '--quiet', '-c', $branch], $folder);
        run(['git', 'add', 'composer.lock', '.github/workflows'], $folder);
        run(['git', 'commit', '--quiet', '-m', "Update the Jam Engine to {$version}"], $folder);
        run(['git', 'push', '--quiet', '-u', 'origin', $branch], $folder);

        $body = trim("Package and shared workflow to [{$version}]({$releaseUrl}).\n\n{$releaseNotes}");
        if (!$pinned) {
            $body .= "\n\n**Note:** a workflow uses the engine with a branch instead of a release, and was left as it is.";
        }
        $url = run(['gh', 'pr', 'create', '--base', 'main', '--head', $branch, '--title', "Update the Jam Engine to {$version}", '--body', $body], $folder);
        $results[] = "{$site}: {$url}" . ($pinned ? '' : ' (workflow not pinned, see the pull request)');
        echo "done\n";
    } finally {
        removeFolder($folder);
    }
}

echo "\n" . implode("\n", $results) . "\n";
