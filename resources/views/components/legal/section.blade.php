@props(['id', 'title'])

{{-- One section of a legal page: an anchored h2 and its body, in the page's prose styles. --}}
<section id="{{ $id }}" aria-labelledby="{{ $id }}-title" {{ $attributes->class('scroll-mt-24 border-t border-hairline pt-10') }}>
    <h2 id="{{ $id }}-title" class="text-section text-ink">{{ $title }}</h2>
    <div class="mt-4 space-y-4 text-body leading-relaxed text-ink-subtle text-pretty">
        {{ $slot }}
    </div>
</section>
