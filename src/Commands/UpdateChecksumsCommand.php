<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Commands;

use function file_exists;
use function file_put_contents;
use function filesize;
use function glob;
use function hash_file;

use Illuminate\Console\Command;

use function is_array;
use function is_string;
use function preg_match;

use Symfony\Component\Yaml\Yaml;

/**
 * Command to calculate and update SHA256 checksums and sizes for project download files in YAML data files.
 *
 * Run this command after adding or updating project ZIP files to update the checksums in the YAML files.
 * This allows the build task to skip copying unchanged files by comparing checksums.
 */
class UpdateChecksumsCommand extends Command
{
    /** @var array<int, string> */
    protected $aliases = ['gamejam:update-checksums'];

    protected $signature = 'jam:update-checksums {--year= : Only update checksums for a specific year}';

    protected $description = 'Calculate and update SHA256 checksums and sizes for project download files in YAML data files';

    public function handle(): int
    {
        $years = $this->getYears();

        if (empty($years)) {
            $this->error('No project data files found');
            return 1;
        }

        $this->info('Updating checksums and sizes for project download files...');
        $this->newLine();

        $totalUpdated = 0;

        foreach ($years as $year) {
            $updated = $this->updateChecksumsForYear($year);
            $totalUpdated += $updated;

            if ($updated > 0) {
                $this->info("Updated {$updated} download(s) for year {$year}");
            }
        }

        $this->newLine();

        if ($totalUpdated > 0) {
            $this->info("Successfully updated {$totalUpdated} download(s) total");
        } else {
            $this->info('All checksums and sizes are up to date');
        }

        return 0;
    }

    /**
     * @return array<int>
     */
    protected function getYears(): array
    {
        if ($this->option('year')) {
            $year = (int) $this->option('year');
            $yamlFile = base_path("_data/projects/{$year}.yaml");
            if (file_exists($yamlFile)) {
                return [$year];
            }
            $this->error("No project data file found for year {$year}");
            return [];
        }

        $files = glob(base_path('_data/projects/*.yaml')) ?: [];
        $years = [];

        foreach ($files as $file) {
            if (preg_match('/(\d{4})\.yaml$/', $file, $matches)) {
                $years[] = (int) $matches[1];
            }
        }

        sort($years);
        return $years;
    }

    protected function updateChecksumsForYear(int $year): int
    {
        $yamlFile = base_path("_data/projects/{$year}.yaml");

        if (!file_exists($yamlFile)) {
            return 0;
        }

        $data = Yaml::parseFile($yamlFile) ?? [];

        if (!is_array($data)) {
            return 0;
        }

        $updated = 0;
        $downloadsDir = base_path("games/{$year}");

        $hasChanges = false;

        foreach ($data as $index => $entry) {
            if (!is_array($entry) || !isset($entry['project']) || !isset($entry['download'])) {
                continue;
            }

            $downloads = $entry['download'];
            if (!is_array($downloads)) {
                continue;
            }

            foreach ($downloads as $downloadIndex => $download) {
                if (!is_array($download) || !isset($download['file'])) {
                    continue;
                }

                $fileName = $download['file'];
                if (!is_string($fileName) || $fileName === '') {
                    continue;
                }

                // Skip URLs
                if (str_starts_with($fileName, 'http://') || str_starts_with($fileName, 'https://')) {
                    continue;
                }

                $filePath = $downloadsDir . '/' . $fileName;

                if (!file_exists($filePath)) {
                    continue;
                }

                $checksum = hash_file('sha256', $filePath);

                if ($checksum === false) {
                    $this->warn("Failed to calculate checksum for {$filePath}");
                    continue;
                }

                // The size in bytes is stored next to the checksum, for the download button.
                $size = filesize($filePath);

                // Update the entry if its checksum or its size is missing or different
                $existingChecksum = $download['checksum'] ?? null;
                $checksumDiffers = !isset($download['checksum']) || (is_string($existingChecksum) && $existingChecksum !== $checksum);
                $sizeDiffers = $size !== false && ($download['size'] ?? null) !== $size;
                if ($checksumDiffers || $sizeDiffers) {
                    if (!is_array($data[$index]) || !is_array($data[$index]['download'] ?? null)) {
                        continue;
                    }
                    if (!is_array($data[$index]['download'][$downloadIndex] ?? null)) {
                        continue;
                    }
                    if ($checksumDiffers) {
                        $data[$index]['download'][$downloadIndex]['checksum'] = $checksum;
                    }
                    if ($sizeDiffers) {
                        $data[$index]['download'][$downloadIndex]['size'] = $size;
                    }
                    $hasChanges = true;
                    $updated++;
                }
            }
        }

        if ($hasChanges) {
            // Write back to YAML file with proper formatting
            $yamlContent = Yaml::dump($data, 10, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
            file_put_contents($yamlFile, $yamlContent);
        }

        return $updated;
    }
}
