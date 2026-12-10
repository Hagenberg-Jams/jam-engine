<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine\Commands;

use function array_filter;
use function exec;
use function file_exists;
use function glob;

use HagenbergJams\JamEngine\Helpers\SponsorFile;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

use function is_array;
use function is_dir;
use function mkdir;
use function pathinfo;
use function preg_match;

use Symfony\Component\Yaml\Yaml;

/**
 * Command to add a new sponsor to the homepage.
 *
 * This command:
 * - Interactively asks for sponsor name and URL
 * - Searches for graphics in _input/sponsor
 * - Asks which graphic to use if multiple are found
 * - Resizes and converts pixel images to WebP with ImageMagick (max height 192, three times the shown height)
 * - Copies SVG files to _media (preserved as vector)
 * - Stores the size at which the logo is shown (height 64)
 * - Updates only the sponsors section of homepage.yaml
 * - Copies the logo to _media
 */
class AddSponsorCommand extends Command
{
    /** @var array<int, string> */
    protected $aliases = ['gamejam:add-sponsor'];

    protected $signature = 'jam:add-sponsor';

    protected $description = 'Add a new sponsor with logo processing';

    protected string $inputDir;

    protected string $mediaDir;

    protected string $homepageYaml;

    public function handle(): int
    {
        $this->info('Adding a new sponsor...');
        $this->newLine();

        $this->inputDir = base_path('_input/sponsor');
        $this->mediaDir = base_path('_media');
        $this->homepageYaml = base_path('_data/homepage.yaml');

        if (!file_exists($this->homepageYaml)) {
            $this->error('homepage.yaml not found.');
            return 1;
        }

        $name = $this->ask('Sponsor name');
        if (!is_string($name) || trim($name) === '') {
            $this->error('Sponsor name is required.');
            return 1;
        }
        $name = trim($name);

        $url = $this->ask('Sponsor URL', 'https://');
        if (!is_string($url) || trim($url) === '' || $url === 'https://') {
            $this->error('Sponsor URL is required.');
            return 1;
        }
        $url = trim($url);

        // Ensure URL has protocol
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        $graphics = $this->findGraphics();
        if (empty($graphics)) {
            $this->error("No graphics found in {$this->inputDir}");
            $this->info('Please place the sponsor logo (jpg, png, webp, svg) in _input/sponsor/');
            return 1;
        }

        $selectedPath = $this->selectGraphic($graphics);
        if ($selectedPath === null) {
            $this->info('Cancelled.');
            return 0;
        }

        $slug = Str::slug($name);
        $ext = strtolower(pathinfo($selectedPath, PATHINFO_EXTENSION));
        $isSvg = $ext === 'svg';

        if ($isSvg) {
            $outputFilename = "sponsor_{$slug}.svg";
        } else {
            $outputFilename = "sponsor_{$slug}.webp";
        }

        $outputPath = "{$this->mediaDir}/{$outputFilename}";

        if (!$this->processLogo($selectedPath, $outputPath, $isSvg)) {
            return 1;
        }

        // The size at which the home page shows the logo, so that wide and square logos get the right space.
        [$width, $height] = SponsorFile::displaySize($outputPath) ?? [200, SponsorFile::LOGO_HEIGHT];

        $sponsorEntry = [
            'name' => $name,
            'url' => $url,
            'logo' => $outputFilename,
            'width' => $width,
            'height' => $height,
        ];

        if (!$this->addToHomepage($sponsorEntry)) {
            return 1;
        }

        $this->newLine();
        $this->info("Successfully added sponsor '{$name}'!");
        $this->info("  - Logo: {$outputFilename} → _media/");
        $this->info("  - Entry added to _data/homepage.yaml");

        return 0;
    }

    /**
     * @return array<string>
     */
    protected function findGraphics(): array
    {
        if (!is_dir($this->inputDir)) {
            mkdir($this->inputDir, 0755, true);
            return [];
        }

        $files = glob($this->inputDir . '/*.{jpg,jpeg,png,webp,svg,JPG,JPEG,PNG,WEBP,SVG}', GLOB_BRACE) ?: [];
        $files = array_filter($files, 'is_file');
        sort($files);

        return $files;
    }

    /**
     * @param array<string> $graphics
     */
    protected function selectGraphic(array $graphics): ?string
    {
        if (count($graphics) === 1) {
            $this->info('Using: ' . basename($graphics[0]));
            return $graphics[0];
        }

        $choices = array_map('basename', $graphics);
        $selected = $this->choice('Which graphic should be used?', $choices);

        foreach ($graphics as $path) {
            if (basename($path) === $selected) {
                return $path;
            }
        }

        return null;
    }

    protected function processLogo(string $inputPath, string $outputPath, bool $isSvg): bool
    {
        if ($isSvg) {
            if (!copy($inputPath, $outputPath)) {
                $this->error("Failed to copy SVG: {$inputPath}");
                return false;
            }
            $this->info('SVG copied to _media (vector preserved).');
            return true;
        }

        exec('magick -version', $output, $returnCode);
        if ($returnCode !== 0) {
            $this->error('ImageMagick is not installed or not available in PATH.');
            return false;
        }

        $cmd = 'magick';
        $cmd .= ' "' . str_replace('"', '\\"', $inputPath) . '"';
        // Three times the height at which the page shows logos, so that they stay sharp on high-resolution screens.
        $cmd .= ' -resize "x' . (SponsorFile::LOGO_HEIGHT * 3) . '>"';
        $cmd .= ' -quality 90';
        $cmd .= ' "' . str_replace('"', '\\"', $outputPath) . '"';

        exec($cmd, $output, $returnCode);

        if ($returnCode !== 0 || !file_exists($outputPath)) {
            $this->error("Failed to process image: {$inputPath}");
            return false;
        }

        $this->info('Image resized and converted to WebP.');

        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $existingItems
     */
    protected function askInsertPosition(array $existingItems): int
    {
        if (empty($existingItems)) {
            return 0;
        }

        $this->info('Current sponsors:');
        foreach ($existingItems as $index => $item) {
            if (is_array($item) && isset($item['name'])) {
                $name = is_string($item['name']) ? $item['name'] : 'Unknown';
                $this->line('  ' . ($index + 1) . '. ' . $name);
            }
        }

        $this->newLine();
        $choices = ['At the beginning'];
        foreach ($existingItems as $item) {
            if (is_array($item) && isset($item['name'])) {
                $name = is_string($item['name']) ? $item['name'] : 'Unknown';
                $choices[] = 'After ' . $name;
            }
        }

        $selected = $this->choice('Where should the new sponsor be inserted?', $choices);
        if (is_string($selected)) {
            $index = array_search($selected, $choices, true);
            if ($index !== false) {
                return $index;
            }
        }

        return count($existingItems);
    }

    /**
     * @param array{name: string, url: string, logo: string, width: int, height: int} $sponsor
     */
    protected function addToHomepage(array $sponsor): bool
    {
        $data = Yaml::parseFile($this->homepageYaml) ?? [];

        if (!is_array($data)) {
            $data = [];
        }

        if (!isset($data['sponsors']) || !is_array($data['sponsors'])) {
            $data['sponsors'] = [
                'title' => 'Our Sponsors',
                'description' => "Hagenberg jam wouldn't be possible without the support of our partners.",
                'items' => [],
            ];
        }

        if (!isset($data['sponsors']['items']) || !is_array($data['sponsors']['items'])) {
            $data['sponsors']['items'] = [];
        }

        /** @var array<int, array<string, mixed>> $items */
        $items = $data['sponsors']['items'];
        $position = $this->askInsertPosition($items);

        array_splice($items, $position, 0, [$sponsor]);
        $data['sponsors']['items'] = $items;

        SponsorFile::writeSponsors($this->homepageYaml, $data['sponsors']);

        return true;
    }
}
