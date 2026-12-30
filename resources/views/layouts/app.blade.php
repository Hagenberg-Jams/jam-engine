<!DOCTYPE html>
<html lang="{{ config('hyde.language', 'en') }}">
<head>
    @if(view()->exists('layouts.head'))
        @include('layouts.head')
    @else
        @include('hyde::layouts.head')
    @endif
</head>
<body id="app" class="flex flex-col min-h-screen overflow-x-hidden dark:bg-gray-900 dark:text-white">
    {{-- Hidden until it has the focus, then the first thing a keyboard user sees. Hyde's own link uses classes that are
         not in the stylesheet of the site, so it never showed. --}}
    <a href="#content" id="skip-to-content"
       class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-lg focus:bg-primary-600 focus:px-5 focus:py-3 focus:font-semibold focus:text-white focus:shadow-lg focus:outline-2 focus:outline-offset-2 focus:outline-white">Skip to content</a>
    <header class="{{ $__env->hasSection('header') ? 'h-screen flex flex-col' : '' }}">
        @if(view()->exists('layouts.navigation'))
            @include('layouts.navigation')
        @else
            @include('hyde::layouts.navigation')
        @endif

        @hasSection('header')
            <div class="flex-1 min-h-0">
                @yield('header')
            </div>
        @endif
    </header>

    <main id="content" tabindex="-1" class="flex-1 focus:outline-none">
        @yield('content')
    </main>

    @if(view()->exists('layouts.footer'))
        @include('layouts.footer')
    @else
        @include('hyde::layouts.footer')
    @endif

    @if(view()->exists('layouts.scripts'))
        @include('layouts.scripts')
    @else
        @include('hyde::layouts.scripts')
    @endif

    @include('components.cookie-banner')

    <!-- Scroll to Top Button -->
    <button id="scroll-top" class="fixed bottom-8 right-8 bg-primary-600 hover:bg-primary-700 text-white p-4 rounded-full shadow-lg hidden transition-all z-50" aria-label="Back to top">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path>
        </svg>
    </button>
</body>
</html>

