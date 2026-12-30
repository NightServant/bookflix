{{-- After an application is sent (Task 9.9): shown once, see PublishController::thanks(). --}}
<x-layouts::landing :title="__('Application sent')" :description="__('Bookflix has your application.')" :sticky-cta="false">
    <section class="px-gutter pt-28 pb-20 lg:pt-36 lg:pb-28">
        <div class="mx-auto max-w-[40rem]">
            <h1 class="text-[clamp(2rem,4vw,3rem)] leading-[1.08] font-extrabold tracking-tight text-balance text-ink">{{ __('Thanks, We Have Your Application') }}</h1>
            <p class="mt-6 text-lead leading-snug text-ink text-pretty">{{ __('We will read it and reply by email.') }}</p>
            {{-- TODO(owner): response time and what happens next --}}
            <x-cta variant="outline" :href="route('landing')" class="mt-10">{{ __('Back to Bookflix') }}</x-cta>
        </div>
    </section>
</x-layouts::landing>
