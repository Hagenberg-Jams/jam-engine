@php
    // Expected variables:
    // $year, $jam, $projectSlug, $projectName, $description, $players, $controls, $controlsText, $videos, $images, $downloads, $headerImage, $team
    $sections = config('jam.project.sections', []);
    // The header image opens the page, when the site shows one at all. It is then left out of the sections below.
    $heroImage = in_array('header-image', $sections, true) && !empty($headerImage) && file_exists(base_path("_media/{$year}/{$headerImage}"));
    $heroSize = $heroImage ? @getimagesize(base_path("_media/{$year}/{$headerImage}")) : false;
    $hasDownloads = in_array('downloads', $sections, true) && count($downloads ?? []) > 0;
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
            <a href="/{{ $year }}" class="inline-block py-2 text-primary-100 hover:text-white transition-colors">← Back to {{ $year }}</a>
        </div>
        <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-5">
            <div class="min-w-0">
                <h1 class="text-4xl md:text-5xl font-bold mb-2 text-balance break-words">{{ $projectName }}</h1>
                @if(isset($team['name']))
                    <p class="text-xl text-primary-100 break-words">{{ $team['name'] }}</p>
                @endif
                @if(!empty($category))
                    <p class="mt-4"><span class="inline-block rounded-full bg-white/15 px-4 py-1 text-sm font-semibold" title="{{ $category['description'] }}">{{ config('jam.labels.category') }}: {{ $category['name'] }}</span></p>
                @endif
            </div>
            @if($hasDownloads)
                <a href="#download"
                   class="inline-flex items-center gap-2 rounded-lg bg-white px-6 py-3 font-semibold text-primary-700 hover:bg-primary-50 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"></path>
                    </svg>
                    Download
                </a>
            @endif
        </div>
    </div>
</section>

<!-- Project Details -->
<section class="py-16 bg-white dark:bg-gray-900">
    <div class="container mx-auto px-4">
        @foreach($sections as $section)
            @continue($heroImage && $section === 'header-image')
            @include('components.project.' . $section)
        @endforeach
    </div>
</section>

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/glightbox@3.2.0/dist/css/glightbox.min.css" rel="stylesheet">
@endpush

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/glightbox@3.2.0/dist/js/glightbox.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const lightbox = GLightbox({
                selector: '[data-lightbox="gallery-{{ $projectSlug }}"]',
                touchNavigation: true,
                loop: true,
                autoplayVideos: false,
            });
        });
    </script>
@endpush
