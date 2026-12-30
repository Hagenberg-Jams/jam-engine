@php
    // Expected variables:
    // $year, $jam, $projectSlug, $projectName, $description, $players, $controls, $controlsText, $videos, $images, $downloads, $headerImage, $team, $category, $awards, $previousProject, $nextProject
    $sections = config('jam.project.sections', []);
    // The header image opens the page, when the site shows one at all. It is then left out of the sections below.
    $heroImage = in_array('header-image', $sections, true) && !empty($headerImage) && file_exists(base_path("_media/{$year}/{$headerImage}"));
    $heroSize = $heroImage ? @getimagesize(base_path("_media/{$year}/{$headerImage}")) : false;
    // The downloads and the key facts stand beside the text on wide screens and above it on narrow ones, so the
    // download is in view without a jump link. A site without these sections keeps one column.
    $sections = array_values(array_filter($sections, fn ($section) => !($heroImage && $section === 'header-image')));
    $asideSections = array_values(array_intersect(['downloads', 'info'], $sections));
    $textSections = array_values(array_intersect($sections, ['description', 'controls']));
    $twoColumns = count($asideSections) > 0 && count($textSections) > 0;
    $firstText = $twoColumns ? array_search($textSections[0], $sections, true) : null;
@endphp

<!-- Page Header -->
@if($heroImage)
    <div class="bg-gray-900">
        <img src="/media/{{ $year }}/{{ $headerImage }}" alt=""
             @if($heroSize) width="{{ $heroSize[0] }}" height="{{ $heroSize[1] }}" @endif
             class="block w-full h-auto min-h-40 max-h-[34rem] object-cover">
    </div>
@endif
<section class="bg-primary-600 text-white py-8 md:py-10">
    <div class="container mx-auto px-4">
        <div class="mb-3">
            <a href="/{{ $year }}" class="inline-block py-2.5 text-primary-100 hover:text-white transition-colors">← Back to {{ $year }}</a>
        </div>
        <div>
            <div class="min-w-0">
                <h1 class="text-4xl md:text-5xl font-bold mb-2 text-balance break-words">{{ $projectName }}</h1>
                @if(isset($team['name']))
                    <p class="text-xl text-primary-100 break-words">{{ $team['name'] }}</p>
                @endif
                @if(!empty($awards) || !empty($category))
                    <p class="mt-4 flex flex-wrap gap-2">
                        @foreach($awards ?? [] as $award)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-300 px-4 py-1 text-sm font-semibold text-gray-900">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 21h8m-4-4v4m-5-17h10v5a5 5 0 01-10 0V4zm0 2H4a3 3 0 003 4m10-4h3a3 3 0 01-3 4"></path>
                                </svg>
                                Winner: {{ $award }}
                            </span>
                        @endforeach
                        @if(!empty($category))
                            <span class="inline-block rounded-full bg-white/15 px-4 py-1 text-sm font-semibold" title="{{ $category['description'] }}">{{ config('jam.labels.category') }}: {{ $category['name'] }}</span>
                        @endif
                    </p>
                @endif
            </div>
        </div>
    </div>
</section>

<!-- Project Details -->
<section class="py-16 bg-white dark:bg-gray-900">
    <div class="container mx-auto px-4">
        @if($twoColumns)
            @foreach($sections as $index => $section)
                @continue(in_array($section, $asideSections, true) || in_array($section, $textSections, true))
                @if($index < $firstText)
                    @include('components.project.' . $section)
                @endif
            @endforeach
            <div class="mb-12 grid gap-x-12 gap-y-10 lg:grid-cols-[minmax(0,1fr)_26rem] lg:items-start">
                <aside class="rounded-lg bg-gray-100 dark:bg-gray-800 p-6 lg:sticky lg:top-24 lg:col-start-2 lg:row-start-1" aria-label="Download and key facts">
                    @foreach($asideSections as $section)
                        @include('components.project.' . $section)
                    @endforeach
                </aside>
                <div class="min-w-0 lg:col-start-1 lg:row-start-1 [&>*:last-child]:mb-0">
                    @foreach($textSections as $section)
                        @include('components.project.' . $section)
                    @endforeach
                </div>
            </div>
            @foreach($sections as $index => $section)
                @continue(in_array($section, $asideSections, true) || in_array($section, $textSections, true))
                @if($index > $firstText)
                    @include('components.project.' . $section)
                @endif
            @endforeach
        @else
            @foreach($sections as $section)
                @include('components.project.' . $section)
            @endforeach
        @endif

        {{-- On to the neighbours of this project, without the way back over the year page. --}}
        @if(!empty($previousProject) || !empty($nextProject))
            <nav class="mt-4 grid gap-4 border-t border-gray-200 dark:border-gray-700 pt-8 sm:grid-cols-2" aria-label="More {{ config('jam.labels.projects_lower') }} of {{ $year }}">
                @foreach(['previous' => $previousProject ?? null, 'next' => $nextProject ?? null] as $direction => $other)
                    @if($other)
                        <a href="{{ $other['url'] }}" rel="{{ $direction === 'previous' ? 'prev' : 'next' }}"
                           class="group flex flex-col rounded-lg bg-gray-100 dark:bg-gray-800 p-5 transition-colors hover:bg-gray-200 dark:hover:bg-gray-700 {{ $direction === 'next' ? 'sm:col-start-2 sm:items-end sm:text-right' : '' }}">
                            <span class="text-sm text-gray-600 dark:text-gray-400">{{ $direction === 'previous' ? '← Previous' : 'Next →' }}</span>
                            <span class="mt-1 text-lg font-bold break-words group-hover:text-primary-700 dark:text-white dark:group-hover:text-primary-300">{{ $other['name'] }}</span>
                            @if($other['team'] !== '')
                                <span class="text-sm text-gray-700 dark:text-gray-300 break-words">by {{ $other['team'] }}</span>
                            @endif
                        </a>
                    @endif
                @endforeach
            </nav>
        @endif
    </div>
</section>
