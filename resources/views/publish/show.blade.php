{{--
    "Publish on Bookflix" (Task 9.9): public, on the landing layout like /privacy. A plain form with one red button; the phone's own Get started bar is
    left out so nothing lies over it. `novalidate`: the messages are ours, by each field. `autocomplete="off"` on the form stops the browser from
    putting back what was typed; the name and email still offer the person's own.
--}}
@php($first = $errors->keys()[0] ?? null)

<x-layouts::landing :title="__('Publish on Bookflix')" :description="__('Tell us about your comic, novel or webcomic and the rights you hold.')" :sticky-cta="false">
    <section class="px-gutter pt-28 pb-20 lg:pt-36 lg:pb-28">
        <div class="mx-auto max-w-[40rem]">
            <h1 class="text-[clamp(2rem,4vw,3rem)] leading-[1.08] font-extrabold tracking-tight text-balance text-ink">{{ __('Publish on Bookflix') }}</h1>
            <p class="mt-6 text-lead leading-snug text-ink text-pretty">{{ __('Tell us about your work and the rights you hold. We read every application and reply by email.') }}</p>
            {{-- TODO(owner): response time, what happens next, licence terms; no contract text is written here --}}

            <form method="POST" action="{{ route('publish') }}" class="mt-10 space-y-6" autocomplete="off" novalidate>
                @csrf

                <x-publish.field name="name" :label="__('Name')" maxlength="120" autocomplete="name" :first="$first === 'name'" />
                <x-publish.field name="email" type="email" :label="__('Email')" maxlength="255" autocomplete="email" :first="$first === 'email'" />
                <x-publish.field name="works" :label="__('Your work')" :hint="__('The titles, what they are about, and how far along they are.')" rows="6" maxlength="5000" :first="$first === 'works'" />
                <x-publish.field name="links" :label="__('Links')" :hint="__('Where we can read or see it, one per line.')" rows="3" maxlength="2000" :required="false" :first="$first === 'links'" />
                <x-publish.field name="rights_held" :label="__('Rights you hold')" :hint="__('For example, all rights, or the English edition only. Name any publisher or platform that shares them.')" rows="4" maxlength="5000" :first="$first === 'rights_held'" />

                <div>
                    <label for="publish-confirm" class="inline-flex min-h-11 cursor-pointer items-center gap-3 text-body text-ink">
                        <input id="publish-confirm" type="checkbox" name="confirm" value="1" required @checked(old('confirm')) class="filter-check" @if ($first === 'confirm') autofocus @endif @error('confirm') aria-invalid="true" aria-describedby="publish-confirm-error" @enderror>
                        <span>{{ __('I hold the rights to the works I list.') }}</span>
                    </label>
                    @error('confirm')
                        <p id="publish-confirm-error" class="mt-1 text-meta text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <x-cta type="submit" variant="primary" class="w-full sm:w-auto">{{ __('Send application') }}</x-cta>

                <p class="text-meta text-ink-subtle text-pretty">
                    {{ __('Bookflix keeps what you type here to answer you. More in the') }}
                    <a href="{{ route('legal.privacy') }}#collected" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('Privacy Policy') }}</a>.
                </p>
            </form>
        </div>
    </section>
</x-layouts::landing>
