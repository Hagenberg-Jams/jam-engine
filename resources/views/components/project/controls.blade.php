<!-- Controls -->
        @if(!empty($controlsText))
            <div class="mb-12">
                <h2 class="text-3xl font-bold mb-6 dark:text-white">Controls</h2>
                <div class="max-w-2xl bg-gray-100 dark:bg-gray-800 rounded-lg p-6">
                    {{-- Markdown, so that lists, bold keys and tables from a README are rendered. Plain text keeps its line breaks. --}}
                    <div class="prose prose-lg dark:prose-invert max-w-none text-gray-700 dark:text-gray-300">{!! \HagenbergJams\JamEngine\Markdown::render($controlsText) !!}</div>
                </div>
            </div>
        @endif
