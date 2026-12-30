{{--
    Five questions about Bookflix as stacked buttons on the input gray, large type, a plus on the right that turns into a close, and the
    answer in the same gray just below with a hairline of canvas between (the pattern of big-streaming-service FAQs, drawn here in
    Bookflix's own tokens). Each question is a real button (`aria-expanded`, `aria-controls`) over a `region` named by it; one answer is
    open at a time, across both columns; Up, Down, Home and End move between the questions in order (resources/js/landing.js,
    `landingFaq`). The section ends with the questions: the closing section below carries the page's one Get started.

    A2: from 1024px the questions sit in two independent columns, the first three on the left and the last two on the right, so opening
    a card grows only its own column. "What is Bookflix?" is open on load, in the HTML itself, so there is no flash before Alpine starts
    and it reads the same without JavaScript. Ids and indexes stay global, so `open` and the keyboard order span both columns.
--}}
@php
    $faqs = [
        [__('What is Bookflix?'), __('Bookflix is a library for everything you read: comics, manga, novels and webcomics in one place, instead of one app or site for each. It pairs a catalog of stories, with their covers, creators, genres and themes, with a library filed the way a real library is filed.')],
        [__('What kinds of stories can I find?'), __('Manga, manhwa and manhua, comics and graphic novels, light novels and novels, nonfiction, webcomics and picture books. Every story has its own page with a cover, a description, who made it, what it is about and what to read next, and the most popular ones are easy to find.')],
        [__('What does “Dewey-inspired” mean?'), __('Libraries file books by class, and so does Bookflix. A story sits in a class from broad ones such as Literature (800) or Arts & Play (700) down to narrow ones such as Japanese Comics (741.52). You can walk the shelf by subject, or search and filter by genre and theme.')],
        [__('Where does the catalog come from, and what counts as popular?'), __('From open catalogs and community databases such as AniList, MangaDex, MangaUpdates and Open Library, and every story keeps its source. Popularity blends their signals, such as ratings and follows, ranking each against its own source so a large site never drowns a small one. The Top 10 is simply the highest scores.')],
        // An optional third element is a link shown after the answer (only the privacy answer has one).
        [__('Is my reading private?'), __('Yes, by default. Your profile and your library start out private, and you choose in your settings whether anyone else can see them. Suggestions that learn from what you read can be switched off at any time.'), route('legal.privacy')],
    ];

    $columns = [array_slice($faqs, 0, 3, true), array_slice($faqs, 3, null, true)];
    $openOnLoad = 0;
@endphp

<section id="faq" data-section="faq" aria-labelledby="faq-title" class="scroll-mt-[calc(4rem+1px)] py-20 lg:py-28">
    <noscript><style>.landing-faq__panel { grid-template-rows: 1fr; visibility: visible; } .landing-faq__panel > div { opacity: 1; }</style></noscript>

    <div class="px-gutter"><div class="mx-auto max-w-[52rem] lg:max-w-[72rem]">
        <h2 id="faq-title" class="landing-h2 text-center">{{ __('Frequently Asked Questions') }}</h2>

        <div x-data="landingFaq" @keydown="move($event)" class="mt-10 flex flex-col gap-2 lg:mt-12 lg:flex-row lg:items-start">
            @foreach ($columns as $column)
                <div data-faq-column class="flex min-w-0 flex-col gap-2 lg:flex-1">
                    @foreach ($column as $index => [$question, $answer])
                        @php($open = $index === $openOnLoad)
                        <div data-faq-item class="landing-faq__item">
                            <h3>
                                <button
                                    type="button"
                                    data-faq-button
                                    id="faq-question-{{ $index }}"
                                    aria-controls="faq-answer-{{ $index }}"
                                    aria-expanded="{{ $open ? 'true' : 'false' }}"
                                    :aria-expanded="(open === {{ $index }}).toString()"
                                    @click="toggle({{ $index }})"
                                    class="landing-faq__button focus-ring"
                                >
                                    <span>{{ $question }}</span>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true" @class(['landing-faq__icon', 'landing-faq__icon--open' => $open]) :class="{ 'landing-faq__icon--open': open === {{ $index }} }">
                                        <path d="M12 3v18M3 12h18" />
                                    </svg>
                                </button>
                            </h3>
                            <div
                                id="faq-answer-{{ $index }}"
                                role="region"
                                aria-labelledby="faq-question-{{ $index }}"
                                class="landing-faq__panel"
                                @if ($open) data-open @endif
                                :data-open="open === {{ $index }} ? '' : null"
                            >
                                <div>
                                    <p>{{ $answer }}</p>
                                    @if (filled($faqs[$index][2] ?? null))
                                        <div class="landing-faq__link -mt-2 px-6 pb-6"><a href="{{ $faqs[$index][2] }}" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('Read the privacy policy') }}</a></div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div></div>
</section>
