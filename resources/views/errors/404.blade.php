@extends('errors::layout')

@php
    // The only query an error page runs (P6-R2): the main shelves a guest would see, busiest first. A failing database leaves them out.
    try {
        $shelves = app(\App\Classification\DeweyCounts::class)->rootsWithCounts(null)->sortByDesc('stories_count')->take(4)->values();
    } catch (\Throwable) {
        $shelves = collect();
    }
@endphp

@section('title', __('Page not found'))
@section('code', '404')
@section('heading', __("We can't find that page"))
@section('body', __('The link may be old or mistyped. Search the library, or start from one of its shelves.'))

@section('extra')
    <div class="mt-12 max-w-2xl">
        <form method="get" action="{{ route('search') }}" role="search" class="flex flex-wrap items-end gap-3" data-test="error-search">
            {{-- A plain label tied by `for`, so the field is named even when the page's scripts fail. --}}
            <div class="min-w-0 flex-1 basis-64">
                <label for="error-search-q" class="mb-3 block text-meta font-medium text-ink">{{ __('Search the library') }}</label>
                <flux:input id="error-search-q" name="q" type="search" icon="magnifying-glass" :placeholder="__('Title, author or subject')" />
            </div>
            <x-cta type="submit" variant="secondary">{{ __('Search') }}</x-cta>
        </form>
    </div>

    @if ($shelves->isNotEmpty())
        <section class="mt-12" aria-labelledby="popular-shelves">
            <h2 id="popular-shelves" class="text-lead text-ink">{{ __('Popular shelves') }}</h2>
            <ul class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($shelves as $shelf)
                    <li><x-subject-tile :dewey-class="$shelf" fluid /></li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
