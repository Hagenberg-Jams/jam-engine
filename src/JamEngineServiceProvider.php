<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine;

use HagenbergJams\JamEngine\Actions\ACleanSiteDirectoryBuildTask;
use HagenbergJams\JamEngine\Actions\AValidateDataBuildTask;
use HagenbergJams\JamEngine\Actions\CopyGamesBuildTask;
use HagenbergJams\JamEngine\Actions\CopyHtaccessBuildTask;
use HagenbergJams\JamEngine\Actions\CopyRobotsTxtBuildTask;
use HagenbergJams\JamEngine\Actions\PreBuildTasks\TransferMediaAssets;
use HagenbergJams\JamEngine\Actions\PrepareFunctionsBuildTask;
use HagenbergJams\JamEngine\Actions\PrepareRegistrationBuildTask;
use HagenbergJams\JamEngine\Actions\PrepareSubmissionBuildTask;
use HagenbergJams\JamEngine\Commands\AddProjectCommand;
use HagenbergJams\JamEngine\Commands\AddSponsorCommand;
use HagenbergJams\JamEngine\Commands\CheckLinksCommand;
use HagenbergJams\JamEngine\Commands\ConvertImagesCommand;
use HagenbergJams\JamEngine\Commands\CreateJamCommand;
use HagenbergJams\JamEngine\Commands\DiscordArchiveCommand;
use HagenbergJams\JamEngine\Commands\DiscordRolesCommand;
use HagenbergJams\JamEngine\Commands\DiscordSetupCommand;
use HagenbergJams\JamEngine\Commands\FetchSubmissionsCommand;
use HagenbergJams\JamEngine\Commands\MigrateDataCommand;
use HagenbergJams\JamEngine\Commands\PrintProjectSheetsCommand;
use HagenbergJams\JamEngine\Commands\RemoveSponsorCommand;
use HagenbergJams\JamEngine\Commands\SyncR2Command;
use HagenbergJams\JamEngine\Commands\TopicReleaseCommand;
use HagenbergJams\JamEngine\Commands\UpdateChecksumsCommand;
use HagenbergJams\JamEngine\Commands\ValidateCommand;
use Hyde\Foundation\HydeKernel;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class JamEngineServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /** @var array<mixed> $site */
        $site = (array) config('jam', []);
        config(['jam' => JamConfig::resolve($site)]);

        // The order matters: the clean task must run before the tasks that write into _site.
        $engineTasks = [
            AValidateDataBuildTask::class,
            ACleanSiteDirectoryBuildTask::class,
            TransferMediaAssets::class,
            CopyGamesBuildTask::class,
            CopyHtaccessBuildTask::class,
            CopyRobotsTxtBuildTask::class,
            PrepareFunctionsBuildTask::class,
            PrepareRegistrationBuildTask::class,
            PrepareSubmissionBuildTask::class,
        ];

        /** @var array<int, string> $siteTasks */
        $siteTasks = (array) config('hyde.build_tasks', []);

        config(['hyde.build_tasks' => array_merge($engineTasks, $siteTasks)]);

        // Pages come from Hyde's discovery, not from a build task, so that `php hyde serve` has them too.
        $this->app->make(HydeKernel::class)->registerExtension(JamPagesExtension::class);
    }

    public function boot(): void
    {
        $views = __DIR__ . '/../resources/views';

        // Added after the site's own view path, so a site can override any view by using the same path.
        View::addLocation($views);
        View::prependNamespace('hyde', $views . '/vendor/hyde');

        if ($this->app->runningInConsole()) {
            $this->commands([
                AddProjectCommand::class,
                AddSponsorCommand::class,
                CheckLinksCommand::class,
                ConvertImagesCommand::class,
                CreateJamCommand::class,
                DiscordArchiveCommand::class,
                DiscordRolesCommand::class,
                DiscordSetupCommand::class,
                FetchSubmissionsCommand::class,
                MigrateDataCommand::class,
                PrintProjectSheetsCommand::class,
                RemoveSponsorCommand::class,
                SyncR2Command::class,
                TopicReleaseCommand::class,
                UpdateChecksumsCommand::class,
                ValidateCommand::class,
            ]);
        }
    }
}
