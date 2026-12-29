<!-- Gallery -->
        @if(count($images) > 0)
            <div class="mb-12">
                <h2 class="text-3xl font-bold mb-6 dark:text-white">{{ config('jam.labels.gallery') }}</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    @php $imageCount = count(array_filter($images, fn ($image) => ($image['file'] ?? '') !== '')); $imageNumber = 0; @endphp
                    @foreach($images as $image)
                        @php
                            $imageFile = $image['file'] ?? '';
                            $imageThumb = $image['thumb'] ?? '';
                            if ($imageFile !== '') {
                                $imageNumber++;
                                // The stored thumbnail is small. A wider variant of the full image keeps the preview sharp.
                                $preview = \HagenbergJams\JamEngine\Services\CardImages::attributes("{$year}/{$imageFile}", [960]);
                                $thumbSize = $imageThumb !== '' ? @getimagesize(base_path("_media/{$year}/{$imageThumb}")) : false;
                                $previewSources = array_filter([
                                    $thumbSize ? "/media/{$year}/{$imageThumb} {$thumbSize[0]}w" : null,
                                    $preview['srcset'],
                                ]);
                            }
                        @endphp

                        @if($imageFile)
                            <div class="group relative overflow-hidden rounded-lg shadow-lg hover:shadow-xl transition-shadow">
                                {{-- Opened by the lightbox of the site's own script. The images of a project form one gallery. --}}
                                <a href="/media/{{ $year }}/{{ $imageFile }}" class="glightbox block"
                                   data-gallery="gallery-{{ $projectSlug }}"
                                   data-title="{{ $projectName }} by {{ $team['name'] ?? 'Unknown Team' }}"
                                   data-description="{{ config('jam.labels.image') }} {{ $imageNumber }} of {{ $imageCount }}">
                                    <img src="/media/{{ $year }}/{{ $imageThumb ?: $imageFile }}"
                                         @if($preview['srcset']) srcset="{{ implode(', ', $previewSources) }}" sizes="(min-width: 1536px) 480px, (min-width: 1024px) 33vw, (min-width: 768px) 50vw, 100vw" @endif
                                         alt="{{ config('jam.labels.image') }} {{ $imageNumber }} of {{ $imageCount }} of {{ $projectName }}"
                                         loading="lazy" decoding="async"
                                         class="w-full h-64 object-cover group-hover:scale-105 transition-transform duration-300">
                                </a>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
