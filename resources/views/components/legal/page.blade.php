@props(['title', 'description', 'contents' => []])

{{--
    The frame of /privacy and /terms: the landing layout, one prose column, the h1, the last-updated date from
    config('bookflix.legal.updated_at') and a short "On this page" list. Plain text-ink links only, never red.
--}}
<x-layouts::landing :title="$title" :description="$description">
    <article class="px-gutter pt-28 pb-20 lg:pt-36 lg:pb-28">
        <div class="mx-auto max-w-[52rem]">
            <header>
                <h1 class="text-[clamp(2rem,4vw,3rem)] leading-[1.08] font-extrabold tracking-tight text-balance text-ink">{{ $title }}</h1>
                <p class="mt-3 text-meta text-ink-subtle">
                    {{ __('Last updated :date', ['date' => \Illuminate\Support\Carbon::parse(config('bookflix.legal.updated_at'))->format('j F Y')]) }}
                </p>
                <p class="mt-6 text-lead leading-snug text-ink text-pretty">{{ $description }}</p>
            </header>

            @if ($contents !== [])
                <nav aria-label="{{ __('On this page') }}" class="mt-10 rounded-card bg-surface-deep p-6">
                    <h2 class="text-legal font-medium tracking-[0.18em] text-ink-subtle uppercase">{{ __('On this page') }}</h2>
                    <ul class="mt-3 grid gap-x-8 sm:grid-cols-2">
                        @foreach ($contents as $anchor => $label)
                            <li><a href="#{{ $anchor }}" class="focus-ring inline-flex min-h-11 items-center rounded-control text-body text-ink underline-offset-4 hover:underline">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif

            <div class="mt-12 space-y-12">
                {{ $slot }}
            </div>
        </div>
    </article>
</x-layouts::landing>
