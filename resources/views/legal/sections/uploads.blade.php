{{--
    Your uploaded books (ledger inventory 1 `content_sources`, 2 files). Sizes and the quota come from config('bookflix.reader.upload').
--}}
@php($size = fn (string $key): string => \Illuminate\Support\Number::fileSize((int) ((float) config('bookflix.reader.upload.'.$key) * 1048576), precision: 0))

<x-legal.section id="uploads" :title="__('Books you upload')">
    <p>{{ __('Books you upload are private. Only you can open them, through links that stop working after a few minutes, and they are kept in Bookflix\'s private storage.') }}</p>
    <p>{{ __('A file can be up to :epub for EPUB, :pdf for PDF and :cbz for comic archives, and you can keep up to :quota in total.', ['epub' => $size('epub_mb'), 'pdf' => $size('pdf_mb'), 'cbz' => $size('cbz_mb'), 'quota' => $size('quota_mb')]) }}</p>
    <p>{{ __('They are deleted when you delete them, or with your account (see below).') }}</p>

    @if (filled(config('bookflix.legal.contact_email')))
        <p>
            {{ __('If you believe a file on Bookflix infringes your rights, write to') }}
            <a href="mailto:{{ config('bookflix.legal.contact_email') }}" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ config('bookflix.legal.contact_email') }}</a>.
        </p>
    @else
        {{-- TODO(owner): takedown contact address (BOOKFLIX_LEGAL_CONTACT_EMAIL). --}}
    @endif

    {{-- Phase 7 adds the jurisdiction and DRM lines here. --}}
    {{-- Phase 9: followed series --}}
</x-legal.section>
