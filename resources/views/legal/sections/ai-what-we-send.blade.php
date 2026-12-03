{{--
    What the AI service receives, from config('bookflix.legal.ai_sends') (ledger inventory 5, P3-R4). Shown in Settings › Privacy and in the
    privacy policy, so the two can never say different things. Kept neutral: the callers add their own links.
--}}
<h3 class="text-body font-medium text-ink">{{ __('What we send') }}</h3>
<ul class="list-disc space-y-2 ps-5">
    @foreach (config('bookflix.legal.ai_sends') as $item)
        <li><span class="text-ink">{{ __($item['feature']) }}</span> {{ __($item['sends']) }}</li>
    @endforeach
</ul>
<p>{{ __('We never send your name or email.') }}</p>
