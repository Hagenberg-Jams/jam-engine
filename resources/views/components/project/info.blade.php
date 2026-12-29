<!-- Key facts: terms and values, one per line -->
        @php
            // Format players display: support ranges like "3-8" or single numbers
            if (preg_match('/^(\d+)-(\d+)$/', (string) $players, $matches)) {
                $playersText = $matches[1] . '–' . $matches[2] . ' Players';
            } else {
                $playerCount = (int) $players;
                $playersText = $playerCount . ' Player' . ($playerCount !== 1 ? 's' : '');
            }
            $facts = [
                'Players' => $playersText,
                'Input' => implode(', ', array_map('ucfirst', $controls)),
                'Versions' => collect($downloads)->pluck('platform')->unique()->values()->implode(', '),
            ];
        @endphp
        <dl class="mb-8 last:mb-0 divide-y divide-gray-300 dark:divide-gray-700">
            @foreach($facts as $term => $value)
                @continue($value === '')
                <div class="flex items-baseline justify-between gap-6 py-2.5 first:pt-0 last:pb-0">
                    <dt class="text-gray-600 dark:text-gray-400">{{ $term }}</dt>
                    <dd class="text-right font-semibold dark:text-white">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
