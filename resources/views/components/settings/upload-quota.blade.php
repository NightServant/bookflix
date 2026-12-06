{{--
    The Settings summary card for a reader's own files (Task 7.8): the storage they use against their quota, with the same numbers and meter as
    the upload page (UploadQuota), and a link to manage the files there.
--}}
@php($quota = app(\App\Reader\Uploads\UploadQuota::class))

<x-settings.summary-card :title="__('Your files')" data-test="summary-files">
    <x-upload-quota-meter :used="$quota->used(auth()->user())" :quota="$quota->limit()" />

    <a href="{{ route('library.upload') }}" wire:navigate class="focus-ring mt-3 inline-flex min-h-11 items-center gap-1 rounded-control text-body text-ink underline-offset-4 hover:underline">
        {{ __('Manage your files') }}
        <flux:icon name="chevron-right" variant="micro" />
    </a>
</x-settings.summary-card>
