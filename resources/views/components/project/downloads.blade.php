<!-- Downloads -->
        @if(count($downloads) > 0)
            @php
                $hasWebArchive = false;
                // A project that is only played in the browser has nothing to download.
                $onlyHosted = collect($downloads)->every(function ($download) {
                    $file = $download['file'] ?? '';
                    $extension = strtolower(pathinfo((string) parse_url($file, PHP_URL_PATH), PATHINFO_EXTENSION));

                    return strtolower($download['platform'] ?? '') === 'web'
                        && (str_starts_with($file, 'http://') || str_starts_with($file, 'https://'))
                        && !in_array($extension, ['zip', '7z', 'rar', 'gz', 'tgz'], true);
                });
            @endphp
            <div class="mb-8 last:mb-0 scroll-mt-24" id="download">
                <h2 class="text-2xl font-bold mb-4 dark:text-white">{{ $onlyHosted ? 'Play' : 'Download' }}</h2>
                <div class="grid grid-cols-1 sm:max-lg:grid-cols-2 gap-3">
                    @foreach($downloads as $download)
                        @php
                            $file = $download['file'] ?? '';
                            $platform = $download['platform'] ?? '';
                            $isUrl = str_starts_with($file, 'http://') || str_starts_with($file, 'https://');
                            $base = config('jam.downloads.base_url');
                            $downloadPath = config('jam.downloads.path', 'games');
                            $downloadUrl = $isUrl ? $file : ($base ? rtrim($base, '/') . '/' . $downloadPath . '/' . $year . '/' . $file : "/{$downloadPath}/{$year}/{$file}");
                            $extension = strtolower(pathinfo((string) parse_url($file, PHP_URL_PATH), PATHINFO_EXTENSION));
                            $isArchive = in_array($extension, ['zip', '7z', 'rar', 'gz', 'tgz'], true);
                            $isWeb = strtolower($platform) === 'web';
                            // A web build is played in the browser only when it is hosted. As an archive it is a download like the others.
                            $playsInBrowser = $isWeb && $isUrl && !$isArchive;
                            $hasWebArchive = $hasWebArchive || ($isWeb && !$playsInBrowser);
                            if ($playsInBrowser) {
                                $label = 'Play in the browser';
                            } elseif ($isWeb) {
                                $label = 'Download the web build';
                            } elseif ($platform !== '') {
                                $label = 'Download for ' . $platform;
                            } else {
                                $label = 'Download';
                            }
                            // File type and size, as far as the data has them. The size is in bytes.
                            $details = [];
                            if (!$playsInBrowser && $extension !== '') {
                                $details[] = '.' . $extension;
                            }
                            if (!$playsInBrowser && is_int($download['size'] ?? null) && $download['size'] > 0) {
                                $details[] = \HagenbergJams\JamEngine\FileSize::format($download['size']);
                            }
                        @endphp
                        <a href="{{ $downloadUrl }}"
                           class="flex items-center gap-3 bg-primary-600 hover:bg-primary-700 text-white px-4 py-3.5 rounded-lg font-semibold transition-colors"
                           @if(!$isUrl) download @endif>
                            @if($playsInBrowser)
                                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 4l14 8-14 8V4z"></path>
                                </svg>
                            @else
                                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"></path>
                                </svg>
                            @endif
                            <span>{{ $label }}@if(count($details) > 0) <span class="whitespace-nowrap font-normal">({{ implode(', ', $details) }})</span>@endif</span>
                        </a>
                    @endforeach
                </div>
                @if($hasWebArchive)
                    <p class="mt-4 text-sm text-gray-700 dark:text-gray-300">The web build is a download. It does not start when you open its file directly: unzip it and serve the folder with a local web server.</p>
                @endif
                @php
                    // What to do after the download, for the systems this project has a download for.
                    $runHelp = [
                        'windows' => ['Windows', 'Windows may warn that it protected your PC, because the app is not signed. Choose "More info", then "Run anyway".'],
                        'macos' => ['macOS', 'macOS blocks apps that are not signed. Try to open the app once, then allow it under System Settings, Privacy & Security, with "Open Anyway".'],
                        'linux' => ['Linux', 'Allow the file to run as a program first: in its properties under Permissions, or with chmod +x in a terminal.'],
                    ];
                    $downloadPlatforms = collect($downloads)->pluck('platform')->map(fn ($platform) => strtolower((string) $platform))->all();
                    $runHelp = array_intersect_key($runHelp, array_flip($downloadPlatforms));
                @endphp
                @if(count($runHelp) > 0)
                    <details class="mt-4 text-sm text-gray-700 dark:text-gray-300">
                        <summary class="-mx-2 w-fit cursor-pointer rounded px-2 py-3 font-semibold hover:bg-gray-200 dark:hover:bg-gray-700">How to run the {{ config('jam.labels.project_lower') }}</summary>
                        <p class="mt-2">Unzip the download first, then start the {{ config('jam.labels.project_lower') }} from the unzipped folder. It does not run from inside the ZIP file.</p>
                        <dl class="mt-3 space-y-3">
                            @foreach($runHelp as [$system, $advice])
                                <div>
                                    <dt class="font-semibold dark:text-white">{{ $system }}</dt>
                                    <dd>{{ $advice }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>
                @endif
            </div>
        @endif
