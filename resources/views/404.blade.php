@extends('layouts.app')

@push('meta')
<meta name="robots" content="noindex">
@endpush

@section('content')
@php
    // This page answers for any address, at any depth. Every link on it starts at the root of the site.
    $notFound = config('jam.labels.not_found', []);
    $latestJam = (string) config('jam.latest_jam', '');
@endphp
<section class="bg-primary-600 text-white">
    <div class="container mx-auto px-4 py-16 md:py-24 text-center">
        <p class="font-mono text-7xl md:text-9xl font-bold leading-none tracking-tight" aria-hidden="true">404</p>
        <h1 class="mt-6 text-3xl md:text-5xl font-bold text-balance">{{ $notFound['title'] ?? 'Page not found' }}</h1>
        <p class="mx-auto mt-4 max-w-xl text-lg md:text-xl text-primary-100 text-pretty">{{ $notFound['text'] ?? 'The page you are looking for has moved or never existed.' }}</p>
    </div>
</section>

<section class="py-12 bg-white dark:bg-gray-900">
    <div class="container mx-auto px-4 text-center">
        <h2 class="text-xl font-semibold dark:text-white">{{ $notFound['next'] ?? 'Where to go from here' }}</h2>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="/" class="inline-flex items-center rounded-lg bg-primary-600 px-6 py-3 font-semibold text-white transition-colors hover:bg-primary-700">Back to the start</a>
            @if($latestJam !== '')
                <a href="/{{ $latestJam }}" class="inline-flex items-center rounded-lg border border-gray-300 dark:border-gray-600 px-6 py-3 font-semibold text-gray-800 dark:text-gray-100 transition-colors hover:bg-gray-100 dark:hover:bg-gray-800">{{ config('jam.labels.projects') }} of {{ $latestJam }}</a>
            @endif
            @if(config('jam.features.people'))
                <a href="/people" class="inline-flex items-center rounded-lg border border-gray-300 dark:border-gray-600 px-6 py-3 font-semibold text-gray-800 dark:text-gray-100 transition-colors hover:bg-gray-100 dark:hover:bg-gray-800">People</a>
            @endif
        </div>
    </div>
</section>
@endsection
