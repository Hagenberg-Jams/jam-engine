<!-- Key facts: short terms and values in one row, not a tile each -->
        <dl class="mb-12 flex flex-wrap gap-x-12 gap-y-4 border-y border-gray-200 dark:border-gray-700 py-5">
            <div>
                <dt class="text-sm text-gray-600 dark:text-gray-400">Players</dt>
                <dd class="mt-1 text-lg font-semibold dark:text-white">
                    @php
                        // Format players display: support ranges like "3-8" or single numbers
                        if (preg_match('/^(\d+)-(\d+)$/', (string) $players, $matches)) {
                            echo $matches[1] . '–' . $matches[2] . ' Players';
                        } else {
                            $playerCount = (int) $players;
                            echo $playerCount . ' Player' . ($playerCount !== 1 ? 's' : '');
                        }
                    @endphp
                </dd>
            </div>
            <div>
                <dt class="text-sm text-gray-600 dark:text-gray-400">Input</dt>
                <dd class="mt-1 text-lg font-semibold dark:text-white">{{ implode(', ', array_map('ucfirst', $controls)) }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-600 dark:text-gray-400">Versions</dt>
                <dd class="mt-1 text-lg font-semibold dark:text-white">
                    @php
                        $platforms = collect($downloads)->pluck('platform')->unique()->values();
                    @endphp
                    {{ $platforms->implode(', ') }}
                </dd>
            </div>
        </dl>
