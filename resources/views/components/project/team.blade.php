<!-- Team Members -->
        @if(isset($team['members']) && count($team['members']) > 0)
            <div class="mb-12">
                <h2 class="text-3xl font-bold mb-6 dark:text-white">Team Members</h2>
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    @foreach($team['members'] as $member)
                        @php
                            $personSlug = \Illuminate\Support\Str::slug(trim(preg_replace('/\s+/', ' ', $member)));
                        @endphp
                        {{-- The whole tile is the link, not only the name in it. --}}
                        <a href="/person/{{ $personSlug }}"
                           class="flex min-h-14 items-center justify-center rounded-lg bg-gray-200 dark:bg-gray-800 p-4 text-center font-semibold dark:text-white transition-colors hover:bg-gray-300 dark:hover:bg-gray-700 hover:text-primary-700 dark:hover:text-primary-300">
                            {{ $member }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
