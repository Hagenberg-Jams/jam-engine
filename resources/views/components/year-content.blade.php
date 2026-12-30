@php
    // $year, $jam, $projects, $siteConfig are passed from the parent
    use Carbon\Carbon;
    use Illuminate\Support\Str;

    $projectFilters = config('jam.project.filters', []);
    $cardMeta = config('jam.project.card_meta', []);
    // How wide a card image is shown: one, two or three cards in a row, and no wider than a third of the container.
    $cardImageSizes = '(min-width: 1536px) 480px, (min-width: 1024px) 33vw, (min-width: 768px) 50vw, 100vw';

    // The categories of the jam that its projects use, as filters next to the others.
    $yearCategories = \HagenbergJams\JamEngine\JamData::categories((int) $year);
    $usedCategories = collect($projects)->pluck('category')->filter(fn($key) => is_string($key) && isset($yearCategories[$key]))->unique()->all();
    foreach (array_keys($yearCategories) as $categoryKey) {
        if (in_array($categoryKey, $usedCategories, true)) {
            $projectFilters[] = ['label' => $yearCategories[$categoryKey]['name'], 'selector' => '.category-' . $categoryKey, 'group' => config('jam.labels.category')];
        }
    }

    // Filters that share a `group` stand together under its name; one of a group can be active at a time.
    $filterGroups = [];
    foreach ($projectFilters as $projectFilter) {
        $filterGroups[(string) ($projectFilter['group'] ?? '')][] = $projectFilter;
    }
    $filterButtonClasses = 'filter-btn group shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 px-4 py-2.5 rounded-lg border font-semibold transition-colors '
        . 'bg-white border-gray-300 text-gray-800 hover:bg-gray-100 dark:bg-gray-700 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-600 '
        . 'aria-pressed:bg-primary-600 aria-pressed:border-primary-600 aria-pressed:text-white aria-pressed:hover:bg-primary-700 '
        . 'dark:aria-pressed:bg-primary-600 dark:aria-pressed:border-primary-600 dark:aria-pressed:text-white dark:aria-pressed:hover:bg-primary-700';
@endphp

        <!-- Page Header -->
@php
    $jamFacts = [];
    if ($jam && isset($jam['startdate'])) {
        $startDate = Carbon::parse($jam['startdate']);
        $endDate = isset($jam['enddate']) ? Carbon::parse($jam['enddate']) : null;
        if ($endDate === null || $endDate->isSameDay($startDate)) {
            $jamFacts[] = $startDate->format('j F Y');
        } elseif ($endDate->format('Y-m') === $startDate->format('Y-m')) {
            $jamFacts[] = $startDate->format('j') . '–' . $endDate->format('j F Y');
        } else {
            $jamFacts[] = $startDate->format('j F') . ' – ' . $endDate->format('j F Y');
        }
    }
    if ($jam && isset($jam['hours'])) {
        $jamFacts[] = $jam['hours'] . ' hours';
    }
    if (count($projects) > 0) {
        $jamFacts[] = count($projects) . ' ' . (count($projects) === 1 ? config('jam.labels.project_lower') : config('jam.labels.projects_lower'));
    }
@endphp
<section class="bg-primary-600 text-white py-10 md:py-12">
    <div class="container mx-auto px-4">
        <h1 class="text-4xl md:text-5xl font-bold mb-2 text-balance">{{ config('jam.labels.jam') }} {{ $year }}</h1>
        @if($jam && isset($jam['topic']))
            <p class="text-2xl font-semibold mb-3 text-balance">{{ $jam['topic'] }}</p>
        @endif
        @if($jam && !empty($jam['topic_description']) && is_string($jam['topic_description']))
            <p class="max-w-3xl text-primary-100 mb-4 whitespace-pre-line">{{ $jam['topic_description'] }}</p>
        @endif
        @if(count($jamFacts) > 0)
            <p class="text-primary-100">{{ implode(' · ', $jamFacts) }}</p>
        @endif
    </div>
</section>

<!-- Filter Buttons -->
@if(count($projects) > 0)
<section class="py-5 md:py-8 bg-gray-200 dark:bg-gray-800" aria-labelledby="filter-heading">
    <h2 id="filter-heading" class="sr-only">Filter {{ config('jam.labels.projects_lower') }}</h2>
    <div class="container mx-auto px-4">
        <div class="flex flex-wrap items-center justify-center gap-4">
            <div class="relative flex flex-wrap items-center justify-center gap-2">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
                    </svg>
                    <input type="search" id="project-search-input" placeholder="{{ config('jam.labels.search_placeholder') }}"
                           class="w-64 max-w-full pl-10 pr-4 py-2.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-200 placeholder-gray-500 dark:placeholder-gray-300 focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                           aria-label="Search {{ config('jam.labels.projects_lower') }} or teams by name">
                </div>
                {{-- Resets the search and every filter. Shown only while one of them is set. --}}
                <button type="button" id="project-search-clear" hidden
                        class="md:absolute md:left-full md:top-1/2 md:-translate-y-1/2 md:ml-2 whitespace-nowrap px-4 py-2.5 text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white hover:bg-gray-300 dark:hover:bg-gray-600 rounded-lg font-medium transition-colors">
                    Reset
                </button>
            </div>
            @if(count($projectFilters) > 0)
            <div class="flex w-full items-center gap-x-8 gap-y-3 overflow-x-auto md:overflow-visible md:flex-wrap md:justify-center pb-2 md:pb-0" id="filter-buttons">
                <button type="button" class="{{ $filterButtonClasses }}" data-filter="*" aria-pressed="true">
                    <svg class="hidden group-aria-pressed:block w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    All {{ config('jam.labels.projects') }}
                </button>
                @foreach($filterGroups as $groupLabel => $groupFilters)
                <div class="flex shrink-0 items-center gap-2" role="group" @if($groupLabel !== '') aria-label="{{ $groupLabel }}" @endif>
                    @if($groupLabel !== '')
                    <span class="text-sm font-semibold text-gray-700 dark:text-gray-300" aria-hidden="true">{{ $groupLabel }}</span>
                    @endif
                    @foreach($groupFilters as $projectFilter)
                    <button type="button" class="{{ $filterButtonClasses }}" data-filter="{{ $projectFilter['selector'] }}" aria-pressed="false">
                        <svg class="hidden group-aria-pressed:block w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        {{ $projectFilter['label'] }}
                    </button>
                    @endforeach
                </div>
                @endforeach
            </div>
            @endif
        </div>
        {{-- What the categories of this jam mean, in the words of the jam data. Closed until asked for. --}}
        @php
            $explainedCategories = collect($yearCategories)->filter(fn($category) => is_string($category['description'] ?? null) && $category['description'] !== '');
        @endphp
        @if($explainedCategories->isNotEmpty())
        <details class="mx-auto mt-4 max-w-5xl text-sm text-gray-700 dark:text-gray-300">
            <summary class="mx-auto w-fit cursor-pointer rounded-lg px-3 py-3 font-semibold hover:bg-gray-300 dark:hover:bg-gray-700">{{ config('jam.labels.category') }}: what do the categories mean?</summary>
            <dl class="mt-3 grid gap-x-8 gap-y-4 md:grid-cols-3">
                @foreach($explainedCategories as $category)
                <div>
                    <dt class="font-semibold text-gray-900 dark:text-white">{{ $category['name'] }}</dt>
                    <dd class="mt-1">{{ $category['description'] }}</dd>
                </div>
                @endforeach
            </dl>
        </details>
        @endif
    </div>
</section>
@endif

<!-- Winners Section -->
@php
    $categoryNames = \HagenbergJams\JamEngine\JamData::awards((int) $year);
    $categoryOrder = array_keys($categoryNames);

    // One entry per winning project with its awards, in the order of the awards: first by the highest award.
    $winnerCards = collect($projects)
        ->map(function ($entry) use ($categoryOrder) {
            $awards = array_values(array_filter(array_map('trim', explode(',', (string) ($entry['winner'] ?? 'no'))), fn($award) => $award !== '' && $award !== 'no'));
            $rank = fn($award) => ($position = array_search($award, $categoryOrder, true)) === false ? count($categoryOrder) : $position;
            usort($awards, fn($a, $b) => $rank($a) <=> $rank($b));
            $name = $entry['project']['name'] ?? 'Unknown ' . config('jam.labels.project');

            return [
                'project' => $name,
                'team' => $entry['team']['name'] ?? 'Unknown Team',
                'slug' => Str::slug($name),
                'image' => is_string($entry['headerimage'] ?? null) ? $entry['headerimage'] : '',
                'awards' => $awards,
                'rank' => $awards === [] ? null : $rank($awards[0]),
            ];
        })
        ->filter(fn($card) => $card['awards'] !== [])
        ->sortBy('rank')
        ->values();
@endphp

@if($winnerCards->isNotEmpty())
    <section class="py-12 bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700" aria-labelledby="winners-heading">
        <div class="container mx-auto px-4">
            <h2 id="winners-heading" class="text-3xl font-bold mb-6 dark:text-white">Winners</h2>
            <ul class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($winnerCards as $card)
                    <li class="group relative flex flex-col overflow-hidden rounded-lg bg-white dark:bg-gray-800 shadow-lg ring-2 ring-amber-400 transition hover:shadow-xl motion-safe:hover:-translate-y-1 focus-within:shadow-xl">
                        <div class="shrink-0 aspect-[48/13] bg-gray-200 dark:bg-gray-700 overflow-hidden">
                            @if($card['image'] !== '' && file_exists(base_path("_media/{$year}/{$card['image']}")))
                                @php $cardImage = \HagenbergJams\JamEngine\Services\CardImages::attributes("{$year}/{$card['image']}"); @endphp
                                <img src="{{ $cardImage['src'] }}" alt=""
                                     @if($cardImage['srcset']) srcset="{{ $cardImage['srcset'] }}" sizes="{{ $cardImageSizes }}" @endif
                                     @if($cardImage['width']) width="{{ $cardImage['width'] }}" height="{{ $cardImage['height'] }}" @endif
                                     @if($loop->index >= 3) loading="lazy" @endif decoding="async"
                                     class="w-full h-full object-cover">
                            @endif
                        </div>
                        <div class="flex flex-1 flex-col p-5">
                            <p class="mb-2 flex flex-wrap gap-2">
                                @foreach($card['awards'] as $award)
                                    <span class="inline-flex items-center gap-1.5 rounded bg-amber-300 px-2 py-1 text-sm font-semibold text-gray-900">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 21h8m-4-4v4m-5-17h10v5a5 5 0 01-10 0V4zm0 2H4a3 3 0 003 4m10-4h3a3 3 0 01-3 4"></path>
                                        </svg>
                                        {{ $categoryNames[$award] ?? ucfirst($award) }}
                                    </span>
                                @endforeach
                            </p>
                            <h3 class="text-xl font-bold dark:text-white">
                                <a href="/{{ $year }}/{{ $card['slug'] }}"
                                   class="group-hover:text-primary-600 dark:group-hover:text-primary-400 transition-colors after:absolute after:inset-0 after:rounded-lg after:content-[''] focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-primary-500">{{ $card['project'] }}</a>
                            </h3>
                            <p class="mt-1 text-sm font-semibold text-gray-700 dark:text-gray-300 break-words">by {{ $card['team'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif

<!-- Projects Grid -->
<section class="py-16 bg-white dark:bg-gray-900" aria-labelledby="projects-heading">
    <h2 id="projects-heading" class="sr-only">{{ config('jam.labels.projects') }}</h2>
    <div class="container mx-auto px-4">
        @if(count($projects) === 0)
            <p class="text-center text-gray-600 dark:text-gray-400 text-lg">No {{ config('jam.labels.projects_lower') }} have been published for this year yet.</p>
        @endif
        @if(count($projects) > 0)
            {{-- How many projects the filters and the search leave. Empty while nothing is set; its height stays, so the grid does not jump. --}}
            <p id="projects-count" role="status" class="mb-6 min-h-6 text-center text-gray-700 dark:text-gray-300"
               data-total="{{ count($projects) }}" data-singular="{{ config('jam.labels.project_lower') }}" data-plural="{{ config('jam.labels.projects_lower') }}"></p>
        @endif
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8" id="projects-grid">
            @foreach($projects as $entry)
                @php
                    $project = $entry['project'] ?? [];
                    $team = $entry['team'] ?? [];
                    $projectName = $project['name'] ?? 'Unknown ' . config('jam.labels.project');
                    $projectSlug = Str::slug($projectName ?? 'unknown');
                    $players = $project['players'] ?? 1;
                    // Extract minimum player count for filtering (handle ranges like "3-8")
                    $minPlayers = 1;
                    if (preg_match('/^(\d+)-(\d+)$/', (string) $players, $matches)) {
                        $minPlayers = (int) $matches[1];
                    } else {
                        $minPlayers = (int) $players;
                    }
                    $playerClass = in_array('players', $cardMeta, true) ? ($minPlayers == 1 ? 'singleplayer' : 'multiplayer') : '';
                    $controls = $project['controls'] ?? [];
                    $controlClasses = implode(' ', array_map('strtolower', $controls));
                    $description = $project['description'] ?? '';
                    $headerImage = $entry['headerimage'] ?? '';
                    $imagePath = $headerImage ? "{$year}/{$headerImage}" : '';
                    $winner = $entry['winner'] ?? 'no';
                    $isWinner = $winner !== 'no' && $winner !== '';
                    $category = is_string($entry['category'] ?? null) && isset($yearCategories[$entry['category']]) ? $entry['category'] : null;
                @endphp
                <div class="project-card {{ $playerClass }} {{ $controlClasses }} {{ $category ? 'category-' . $category : '' }} group relative flex flex-col bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-hidden hover:shadow-xl motion-safe:hover:-translate-y-1 focus-within:shadow-xl"
                     data-project-name="{{ strtolower($projectName) }}" data-team-name="{{ strtolower($team['name'] ?? '') }}">
                    {{-- The link of the title covers the whole card, so image and text lead to the project with one link. --}}
                    <div class="relative shrink-0 aspect-[48/13] bg-gray-200 dark:bg-gray-700 overflow-hidden">
                        @if($imagePath && file_exists(base_path("_media/{$year}/{$headerImage}")))
                            {{-- A small variant for the card. Only the first row loads at once, and not even that below a row of winners. --}}
                            @php $cardImage = \HagenbergJams\JamEngine\Services\CardImages::attributes("{$year}/{$headerImage}"); @endphp
                            <img src="{{ $cardImage['src'] }}" alt=""
                                 @if($cardImage['srcset']) srcset="{{ $cardImage['srcset'] }}" sizes="{{ $cardImageSizes }}" @endif
                                 @if($cardImage['width']) width="{{ $cardImage['width'] }}" height="{{ $cardImage['height'] }}" @endif
                                 @if($loop->index >= 3 || $winnerCards->isNotEmpty()) loading="lazy" @endif decoding="async"
                                 class="w-full h-full object-cover">
                        @else
                            <div class="w-full h-full flex items-center justify-center text-gray-400">
                                <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                </svg>
                            </div>
                        @endif
                        @if($isWinner)
                            {{-- The award sits on the image, so that the text of every card starts at the same height. --}}
                            <p class="absolute left-3 top-3 right-3 flex flex-wrap gap-2">
                                @foreach(array_filter(array_map('trim', explode(',', $winner))) as $award)
                                    <span class="inline-flex items-center gap-1.5 rounded bg-amber-300 px-2 py-1 text-xs font-semibold text-gray-900 shadow">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 21h8m-4-4v4m-5-17h10v5a5 5 0 01-10 0V4zm0 2H4a3 3 0 003 4m10-4h3a3 3 0 01-3 4"></path>
                                        </svg>
                                        Winner: {{ $categoryNames[$award] ?? ucfirst($award) }}
                                    </span>
                                @endforeach
                            </p>
                        @endif
                    </div>
                    <div class="flex flex-1 flex-col p-6">
                        <h3 class="text-xl font-bold dark:text-white">
                            <a href="/{{ $year }}/{{ $projectSlug }}"
                               class="group-hover:text-primary-600 dark:group-hover:text-primary-400 transition-colors after:absolute after:inset-0 after:rounded-lg after:content-[''] focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-primary-500">{{ $projectName }}</a>
                        </h3>
                        <p class="text-sm font-semibold text-gray-700 dark:text-gray-300 mt-1 mb-3 break-words">by {{ $team['name'] ?? 'Unknown Team' }}</p>
                        {{-- The layout cuts the teaser after three lines, at the end of a word. The limit only keeps the page small. --}}
                        <p class="text-gray-600 dark:text-gray-300 mb-4 line-clamp-3">{{ Str::words(\HagenbergJams\JamEngine\Markdown::plainText($description), 60) }}</p>
                        {{-- Tags and link sit at the bottom, so that they line up across the cards of a row. --}}
                        <div class="mt-auto flex gap-2 flex-wrap">
                        @if($category)
                        <span class="text-xs bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-100 px-2 py-1 rounded font-semibold" title="{{ config('jam.labels.category') }}">{{ $yearCategories[$category]['name'] }}</span>
                        @endif
                        @if(in_array('players', $cardMeta, true))
                        <span class="text-xs bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 px-2 py-1 rounded">
                            @php
                                // Format players display: support ranges like "3-8" or single numbers
                                if (preg_match('/^(\d+)-(\d+)$/', (string) $players, $matches)) {
                                    echo $matches[1] . '–' . $matches[2] . ' Players';
                                } else {
                                    $playerCount = (int) $players;
                                    echo $playerCount . ' Player' . ($playerCount !== 1 ? 's' : '');
                                }
                            @endphp
                        </span>
                        @endif
                            @foreach(in_array('controls', $cardMeta, true) ? $controls : [] as $control)
                                <span class="text-xs bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 px-2 py-1 rounded capitalize">{{ $control }}</span>
                            @endforeach
                            @php
                                $downloads = $entry['download'] ?? [];
                                $platforms = collect($downloads)->pluck('platform')->unique()->values();
                            @endphp
                            @foreach(in_array('platforms', $cardMeta, true) ? $platforms : [] as $platform)
                                <span class="text-xs bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 px-2 py-1 rounded">{{ $platform }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        @if(count($projects) > 0)
            <div id="projects-empty" class="text-center py-8" role="status" hidden>
                <p class="text-lg text-gray-700 dark:text-gray-300 mb-4">No {{ config('jam.labels.projects_lower') }} match your search or filter.</p>
                <button type="button" id="projects-reset" class="px-6 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg font-semibold transition-colors">Show all {{ config('jam.labels.projects_lower') }}</button>
            </div>
        @endif
    </div>
</section>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const filterButtons = document.querySelectorAll('.filter-btn');
            const projectCards = document.querySelectorAll('.project-card');
            const searchInput = document.getElementById('project-search-input');
            const clearBtn = document.getElementById('project-search-clear');
            const emptyMessage = document.getElementById('projects-empty');
            const resetBtn = document.getElementById('projects-reset');

            const allButton = document.querySelector('.filter-btn[data-filter="*"]');
            const countLine = document.getElementById('projects-count');

            // The selectors of the pressed filters, one per group at most. A card has to match all of them.
            function getActiveFilters() {
                return Array.from(filterButtons)
                    .filter(button => button !== allButton && button.getAttribute('aria-pressed') === 'true')
                    .map(button => button.getAttribute('data-filter'));
            }

            function applyFilters() {
                const activeFilters = getActiveFilters();
                const searchTerm = (searchInput ? searchInput.value : '').trim().toLowerCase();
                let shown = 0;

                projectCards.forEach(card => {
                    const matchesCategory = activeFilters.every(selector => card.matches(selector));
                    const matchesSearch = !searchTerm || (
                        (card.getAttribute('data-project-name') || '').includes(searchTerm) ||
                        (card.getAttribute('data-team-name') || '').includes(searchTerm)
                    );
                    const show = matchesCategory && matchesSearch;
                    if (show) {
                        shown++;
                    }

                    if (show) {
                        card.style.display = '';
                        setTimeout(() => {
                            card.style.opacity = '1';
                            card.style.transform = 'scale(1)';
                        }, 10);
                    } else {
                        card.style.opacity = '0';
                        card.style.transform = 'scale(0.95)';
                        setTimeout(() => {
                            card.style.display = 'none';
                        }, 300);
                    }
                });

                if (emptyMessage) {
                    emptyMessage.hidden = shown > 0;
                }
                const narrowed = searchTerm !== '' || activeFilters.length > 0;
                if (clearBtn) {
                    clearBtn.hidden = !narrowed;
                }
                if (countLine) {
                    const total = Number(countLine.dataset.total);
                    const noun = total === 1 ? countLine.dataset.singular : countLine.dataset.plural;
                    const text = narrowed ? `Showing ${shown} of ${total} ${noun}` : '';
                    if (countLine.textContent !== text) {
                        countLine.textContent = text;
                    }
                }
            }

            // Pressing a filter releases the others of its group, pressing it again releases it. "All" releases every filter.
            function selectFilter(button) {
                if (button === allButton) {
                    filterButtons.forEach(other => other.setAttribute('aria-pressed', 'false'));
                } else {
                    const wasPressed = button.getAttribute('aria-pressed') === 'true';
                    const group = button.closest('[role="group"]');
                    (group ? group.querySelectorAll('.filter-btn') : [button]).forEach(other => other.setAttribute('aria-pressed', 'false'));
                    button.setAttribute('aria-pressed', wasPressed ? 'false' : 'true');
                }
                if (allButton) {
                    allButton.setAttribute('aria-pressed', getActiveFilters().length === 0 ? 'true' : 'false');
                }
                applyFilters();
            }

            filterButtons.forEach(button => {
                button.addEventListener('click', function () {
                    selectFilter(this);
                });
            });

            // Empties the search and releases every filter, then moves the focus to where the visitor goes on.
            function resetAll(focusTarget) {
                if (searchInput) {
                    searchInput.value = '';
                }
                if (allButton) {
                    selectFilter(allButton);
                } else {
                    applyFilters();
                }
                if (focusTarget) {
                    focusTarget.focus();
                }
            }

            if (resetBtn) {
                resetBtn.addEventListener('click', () => resetAll(allButton || searchInput));
            }

            if (searchInput) {
                searchInput.addEventListener('input', applyFilters);
            }

            if (clearBtn) {
                clearBtn.addEventListener('click', () => resetAll(searchInput));
            }

            projectCards.forEach(card => {
                card.style.transition = 'opacity 0.3s, transform 0.3s, translate 0.2s, box-shadow 0.2s';
                card.style.opacity = '1';
                card.style.transform = 'scale(1)';
            });
        });
    </script>
@endpush

