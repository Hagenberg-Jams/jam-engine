{{--
    The status of the current jam in the hero of the home page, so that it is seen without scrolling: the dates and
    the registration before the jam, a countdown to the topic release, and the topic from its release until the jam
    ends. The topic and its description come from the script of the topic block (components.topic-release), which
    fills #hero-topic at the release. Before the release, they are not part of this page.
--}}
@php
    use HagenbergJams\JamEngine\JamSchedule;

    $upcoming = config('jam.features.upcoming_jam') ? JamSchedule::upcoming() : null;
    $running = config('jam.features.upcoming_jam') && $upcoming === null ? JamSchedule::running() : null;
    $current = $upcoming ?? $running;

    $registrationActive = (bool) config('jam.registration.active', false);
    $registrationUrl = (string) config('jam.registration.url', '');
    $registrationForm = $registrationUrl === '' && \HagenbergJams\JamEngine\Registration::enabled();
    if ($registrationForm) {
        $registrationUrl = Hyde::relativeLink('register.html');
    }
    $registrationDeadline = JamSchedule::parse(config('jam.registration.deadline'));
    // After the deadline the button goes, with the next build at the latest. The form itself closes on time.
    if ($registrationDeadline !== null && \Carbon\CarbonImmutable::now()->greaterThan($registrationDeadline)) {
        $registrationActive = false;
    }
    if ($upcoming === null) {
        $registrationActive = false;
    }

    // The topic of this jam, while the topic block is shown: from the countdown until the jam has ended.
    $topicJam = config('jam.features.topic_release') ? JamSchedule::currentTopicJam() : null;
    if ($current === null || $topicJam === null || $topicJam['year'] !== $current['year']) {
        $topicJam = null;
    }
    $topicPending = $topicJam !== null && JamSchedule::isTopicPending($topicJam['jam']);
    $topic = $topicJam !== null && !$topicPending ? ($topicJam['jam']['topic'] ?? null) : null;
    $topicDescription = $topicJam !== null && !$topicPending ? ($topicJam['jam']['topic_description'] ?? null) : null;
    // The hero has room for the first paragraph only. The topic block further down shows all of it.
    $topicTeaser = is_string($topicDescription) ? trim((string) preg_split('/\R\s*\R/', trim($topicDescription))[0]) : '';
@endphp

@if($current)
    <section id="upcoming-jam" aria-labelledby="upcoming-jam-heading"
             class="pointer-events-auto mx-auto mb-6 md:mb-8 max-w-2xl rounded-2xl border border-white/20 bg-black/40 px-5 py-4 md:px-10 md:py-7 backdrop-blur-sm shadow-2xl">
        <p class="uppercase tracking-widest text-xs md:text-sm text-primary-200 font-semibold">
            @if($running) {{ config('jam.labels.jam') }} {{ $current['year'] }} · Happening now @else Next {{ config('jam.labels.jam') }} @endif
        </p>
        <h2 id="upcoming-jam-heading" class="text-2xl md:text-3xl font-bold mt-1 text-balance">{{ JamSchedule::formatDates($current['jam']) }}</h2>

        @if($topicJam)
            <p id="hero-topic-countdown" class="@if($topic) hidden @endif mt-3 text-lg md:text-xl text-gray-100">
                Topic reveal in <span class="font-bold tabular-nums" data-hero-countdown>--</span>
                <span class="block text-sm text-gray-300 mt-1">{{ $topicJam['release']->format('l, j F, H:i') }}</span>
            </p>
            <div id="hero-topic" class="@unless($topic) hidden @endunless mt-3 pt-3 md:mt-5 md:pt-5 border-t border-white/20" aria-live="polite">
                <p class="uppercase tracking-widest text-xs md:text-sm text-primary-200 font-semibold">Topic {{ $topicJam['year'] }}</p>
                <p id="hero-topic-text" class="text-3xl md:text-5xl font-bold mt-1 text-balance">{{ $topic }}</p>
                <p id="hero-topic-description" class="@if($topicTeaser === '') hidden @endif mt-2 md:mt-3 text-gray-100 line-clamp-2 md:line-clamp-3 whitespace-pre-line">{{ $topicTeaser }}</p>
                <a href="#topic-release"
                   class="inline-block mt-3 md:mt-4 bg-white text-primary-700 hover:bg-primary-100 active:bg-primary-200 px-6 py-2 rounded-lg font-semibold shadow-lg transition-colors">
                    More about the topic ↓
                </a>
            </div>
        @endif

        @if($registrationActive && $registrationUrl)
            <a href="{{ $registrationUrl }}" @unless($registrationForm) target="_blank" @endunless
               class="inline-block mt-5 bg-white text-primary-700 hover:bg-primary-100 active:bg-primary-200 px-10 py-4 rounded-lg text-lg font-bold shadow-lg transition-colors">
                Register for {{ $upcoming['year'] }}
            </a>
            @if($registrationDeadline)
                <p class="mt-3 text-sm text-gray-200">Registration closes on {{ $registrationDeadline->format('j F Y, H:i') }}</p>
            @endif
        @endif
    </section>
@endif
