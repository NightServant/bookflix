@props(['used', 'quota'])

{{--
    How much of a reader's storage their own files take: "38 MB of 2 GB used" and a thin meter. Shared by the upload page's Your files and the
    Settings summary card (Task 7.8), so both always show the same numbers (UploadQuota).
--}}
@php
    // "1.2 MB", "38 MB", "2 GB": one decimal only when it says something.
    $size = fn (int $bytes): string => (string) preg_replace('/\.0(?= )/', '', \Illuminate\Support\Number::fileSize($bytes, precision: 1));
    $percent = $quota > 0 ? min(100, (int) round($used / $quota * 100)) : 0;
    $usage = __(':used of :quota used', ['used' => $size((int) $used), 'quota' => $size((int) $quota)]);
@endphp

<div {{ $attributes }} data-upload-quota>
    <p class="text-meta text-ink">{{ $usage }}</p>
    <div role="progressbar" aria-label="{{ __('Storage used') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-valuetext="{{ $usage }}" class="mt-2 h-1 overflow-hidden rounded-full bg-ink-muted/35">
        <div class="h-full bg-ink" style="width: {{ $percent }}%"></div>
    </div>
</div>
