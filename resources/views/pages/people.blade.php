@extends('layouts.app')

@section('content')
@php
    $persons = $persons ?? [];
    $totalJams = count(\HagenbergJams\JamEngine\JamData::getAvailableYears());
@endphp

<!-- Page Header -->
<section class="bg-primary-600 text-white py-16">
    <div class="container mx-auto px-4">
        <h1 class="text-4xl md:text-5xl font-bold mb-2">People of the {{ config('hyde.name') }}</h1>
        <p class="text-xl text-primary-100">
            {{ count($persons) }} Participant{{ count($persons) !== 1 ? 's' : '' }} in {{ $totalJams }} {{ $totalJams !== 1 ? config('jam.labels.jams') : config('jam.labels.jam') }}
        </p>
    </div>
</section>

<!-- Filter and Sort -->
<section class="py-8 bg-gray-200 dark:bg-gray-800" aria-labelledby="filter-heading">
    <h2 id="filter-heading" class="sr-only">Filter and sort people</h2>
    <div class="container mx-auto px-4">
        <div class="flex flex-wrap items-center justify-center gap-4">
            <div class="flex flex-wrap items-center justify-center gap-2">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
                    </svg>
                <input type="search" id="people-search-input" placeholder="Search by name…"
                       class="w-64 max-w-full pl-10 pr-4 py-2.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-200 placeholder-gray-500 dark:placeholder-gray-300 focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                       aria-label="Search people by name">
                </div>
                {{-- Empties the search. Visible only while there is one, but always takes its place, so that nothing moves. --}}
                <button type="button" id="people-search-clear"
                        class="invisible whitespace-nowrap px-4 py-2.5 text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white hover:bg-gray-300 dark:hover:bg-gray-600 rounded-lg font-medium transition-colors">
                    Reset
                </button>
            </div>
            <div class="flex items-center gap-2">
                <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12"></path>
                </svg>
                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Sort by:</span>
            </div>
            <div class="flex flex-wrap justify-center gap-4" id="sort-buttons">
                <button class="sort-btn active px-6 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700 transition-colors" data-sort="name-asc">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4h13M3 8h9m-9 4h9m5-4v12m0 0l-4-4m4 4l4-4"></path>
                        </svg>
                        Name (A-Z)
                    </span>
                </button>
                <button class="sort-btn px-6 py-2.5 bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200 rounded-lg font-semibold hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors" data-sort="name-desc">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12"></path>
                        </svg>
                        Name (Z-A)
                    </span>
                </button>
                <button class="sort-btn px-6 py-2.5 bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200 rounded-lg font-semibold hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors" data-sort="jams-desc">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                        </svg>
                        Most Jams
                    </span>
                </button>
                <button class="sort-btn px-6 py-2.5 bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200 rounded-lg font-semibold hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors" data-sort="jams-asc">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"></path>
                        </svg>
                        Fewest Jams
                    </span>
                </button>
            </div>
        </div>
    </div>
</section>

<!-- People List -->
<section class="py-16 bg-white dark:bg-gray-900">
    <div class="container mx-auto px-4">
        @if(empty($persons))
            <div class="text-center py-12">
                <p class="text-gray-600 dark:text-gray-400 text-lg">No participants found.</p>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4" id="people-grid">
                @foreach($persons as $person)
                    <div class="person-card relative bg-gray-200 dark:bg-gray-800 rounded-lg p-6 hover:shadow-lg transition-shadow text-center" 
                         data-name="{{ strtolower($person['name']) }}" 
                         data-jams="{{ count($person['years']) }}">
                        <a href="/person/{{ $person['slug'] }}" 
                           class="text-xl font-bold text-primary-600 dark:text-primary-400 hover:underline block mb-2 after:absolute after:inset-0 after:rounded-lg after:content-[''] focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-primary-500">
                            {{ $person['name'] }}
                        </a>
                        <p class="text-sm text-gray-600 dark:text-gray-400">
                            {{ $person['totalProjects'] }} {{ $person['totalProjects'] !== 1 ? config('jam.labels.projects') : config('jam.labels.project') }}
                            @if(count($person['years']) > 0)
                                · {{ count($person['years']) }} Jam{{ count($person['years']) !== 1 ? 's' : '' }}
                                @php $ys = $person['years']; $activeRange = min($ys) === max($ys) ? (string) max($ys) : min($ys) . '–' . max($ys); @endphp
                                · Active: {{ $activeRange }}
                            @endif
                        </p>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const sortButtons = document.querySelectorAll('.sort-btn');
    const peopleGrid = document.getElementById('people-grid');
    const personCards = Array.from(document.querySelectorAll('.person-card'));
    const searchInput = document.getElementById('people-search-input');
    const clearBtn = document.getElementById('people-search-clear');

    if (!peopleGrid || personCards.length === 0) {
        return;
    }

    function applyNameFilter() {
        const searchTerm = (searchInput ? searchInput.value : '').trim().toLowerCase();
        personCards.forEach(card => {
            const name = (card.getAttribute('data-name') || '');
            const show = !searchTerm || name.includes(searchTerm);
            card.style.display = show ? '' : 'none';
        });
        if (clearBtn) {
            clearBtn.classList.toggle('invisible', searchTerm === '');
        }
    }

    function sortPeople(sortType) {
        const sorted = [...personCards];

        switch(sortType) {
            case 'name-asc':
                sorted.sort((a, b) => {
                    const nameA = a.getAttribute('data-name');
                    const nameB = b.getAttribute('data-name');
                    return nameA.localeCompare(nameB);
                });
                break;
            case 'name-desc':
                sorted.sort((a, b) => {
                    const nameA = a.getAttribute('data-name');
                    const nameB = b.getAttribute('data-name');
                    return nameB.localeCompare(nameA);
                });
                break;
            case 'jams-desc':
                sorted.sort((a, b) => {
                    const jamsA = parseInt(a.getAttribute('data-jams')) || 0;
                    const jamsB = parseInt(b.getAttribute('data-jams')) || 0;
                    if (jamsB !== jamsA) {
                        return jamsB - jamsA;
                    }
                    // If same number of jams, sort alphabetically
                    return a.getAttribute('data-name').localeCompare(b.getAttribute('data-name'));
                });
                break;
            case 'jams-asc':
                sorted.sort((a, b) => {
                    const jamsA = parseInt(a.getAttribute('data-jams')) || 0;
                    const jamsB = parseInt(b.getAttribute('data-jams')) || 0;
                    if (jamsA !== jamsB) {
                        return jamsA - jamsB;
                    }
                    // If same number of jams, sort alphabetically
                    return a.getAttribute('data-name').localeCompare(b.getAttribute('data-name'));
                });
                break;
        }

        // Animate and reorder
        personCards.forEach(card => {
            card.style.opacity = '0';
            card.style.transform = 'scale(0.95)';
        });

        setTimeout(() => {
            sorted.forEach(card => {
                peopleGrid.appendChild(card);
            });

            setTimeout(() => {
                personCards.forEach(card => {
                    card.style.opacity = '1';
                    card.style.transform = 'scale(1)';
                });
            }, 50);
        }, 300);
    }

    sortButtons.forEach(button => {
        button.addEventListener('click', function() {
            sortButtons.forEach(btn => {
                btn.classList.remove('active', 'bg-primary-600', 'text-white');
                btn.classList.add('bg-gray-200', 'dark:bg-gray-700', 'text-gray-800', 'dark:text-gray-200');
            });
            this.classList.add('active', 'bg-primary-600', 'text-white');
            this.classList.remove('bg-gray-200', 'dark:bg-gray-700', 'text-gray-800', 'dark:text-gray-200');

            const sortType = this.getAttribute('data-sort');
            sortPeople(sortType);
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', applyNameFilter);
    }

    if (clearBtn && searchInput) {
        clearBtn.addEventListener('click', function() {
            searchInput.value = '';
            searchInput.focus();
            applyNameFilter();
        });
    }

    // Initialize transitions
    personCards.forEach(card => {
        card.style.transition = 'opacity 0.3s, transform 0.3s';
        card.style.opacity = '1';
        card.style.transform = 'scale(1)';
    });
});
</script>
@endpush
@endsection

