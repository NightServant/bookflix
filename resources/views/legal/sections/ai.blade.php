{{--
    AI features (ledger inventory 5, P3-R3 and P3-R4). The service is named by the host of config('bookflix.ai.base_url') through
    App\Legal\ThirdParties, so it is only named while AI is on and configured. What it receives is the shared partial Settings shows.
--}}
@php($service = collect(\App\Legal\ThirdParties::all())->firstWhere('key', 'ai'))

<x-legal.section id="ai" :title="__('AI features')">
    @if ($service)
        <p>{{ __('Ask, the "Why this?" notes on recommendations, story summaries and AI-assisted search use an outside AI service at :host.', ['host' => implode(', ', $service['hosts'])]) }}</p>

        <div class="space-y-3 rounded-card bg-surface-deep p-5 text-meta">
            @include('legal.sections.ai-what-we-send')
        </div>

        <p>
            {{ __('You can turn AI explanations off in') }}
            <a href="{{ route('settings.edit') }}#ai" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('Settings › Privacy') }}</a>.
            {{ __('Ask only sends something when you write to it. Search has no separate switch while AI is on, as the list above says. Turning Personalization off stops suggestions based on your activity.') }}
        </p>
        {{-- Task 3.7: App\Ai\Safety\SafetyCheck runs before any model call (tests/Feature/Ai/AssistantSafetyTest.php). --}}
        <p>{{ __('A message to Ask that reads as being about suicide or self-harm is answered by Bookflix itself, with a list of helplines, and is not sent to the AI service.') }}</p>
    @else
        <p>{{ __('AI features are switched off on this Bookflix. Nothing you type is sent to an AI service.') }}</p>
    @endif
</x-legal.section>
