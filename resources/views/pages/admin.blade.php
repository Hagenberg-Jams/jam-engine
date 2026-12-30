@extends('layouts.app')

@push('meta')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<section class="bg-primary-600 text-white py-12">
    <div class="container mx-auto px-4">
        <h1 class="text-3xl md:text-4xl font-bold mb-2">Organisers</h1>
        <p class="text-primary-100">These pages are for the organisers of the {{ config('hyde.name') }}. They open only after signing in through Cloudflare Access.</p>
    </div>
</section>

<section class="py-12">
    <div class="container mx-auto px-4">
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach(\HagenbergJams\JamEngine\AdminAreas::all() as $path => $area)
                <li class="group relative rounded-lg bg-gray-100 dark:bg-gray-800 p-6 transition-colors hover:bg-gray-200 dark:hover:bg-gray-700">
                    <h2 class="text-xl font-bold">
                        <a href="/admin/{{ $path }}" rel="nofollow" class="after:absolute after:inset-0 after:rounded-lg after:content-[''] focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-primary-500">{{ $area['label'] }}</a>
                    </h2>
                    <p class="mt-2 text-gray-700 dark:text-gray-300">{{ $area['description'] }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endsection
