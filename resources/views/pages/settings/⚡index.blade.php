<?php

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Features;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Settings, one page (A3): Profile, Reading, Privacy, Security and Account as sections in the Profile page's shape, beside a summary column, with a
 * sticky bar of links to the sections. Each section is the old settings page's Livewire component, embedded (P4-R1). The page shows an account the
 * sections it may use; each section also refuses on its own, in boot(), an account that may not use it.
 */
new #[Title('Settings')] class extends Component {
    public function render(): View
    {
        return $this->view()->layoutData(['flush' => true]);
    }

    /**
     * The sections this account may use, in order: an unverified account has its profile only, an admin has no reading or privacy section.
     *
     * @return array<string, array{label: string, icon: string, description: string, component: string}>
     */
    #[Computed]
    public function sections(): array
    {
        $verified = Auth::user()->hasVerifiedEmail();
        $reader = Gate::allows('use-reader-side');

        $sections = [
            'profile' => [
                'label' => __('Profile'),
                'icon' => 'user-circle',
                'description' => $reader
                    ? __('What your own profile page shows. Only you can see it.')
                    : __('The name and email on your account. Your password and sign-in options are under Security.'),
                'component' => 'pages::settings.profile',
                'show' => true,
            ],
            'reading' => [
                'label' => __('Reading'),
                'icon' => 'book-open',
                'description' => __('Tell us the languages, formats, genres and themes you enjoy, and your recommendations start from there. Change them whenever your taste does.'),
                'component' => 'pages::settings.preferences',
                'show' => $reader && $verified,
            ],
            'privacy' => [
                'label' => __('Privacy'),
                'icon' => 'eye',
                'description' => __('Your profile, library and collections are private. Choose what Bookflix may use, whether mature titles are shown, and take a copy of your data.'),
                'component' => 'pages::settings.privacy',
                'show' => $reader && $verified,
            ],
            'security' => [
                'label' => __('Security'),
                'icon' => 'shield-check',
                'description' => __('Keep your account safe with two-factor authentication and passkeys, and see where you are signed in.'),
                'component' => 'pages::settings.security',
                // Two-factor, passkeys and sessions are all it holds now (P4-R20): with none of them it would be an empty card.
                'show' => $verified && (Features::canManageTwoFactorAuthentication() || Features::canManagePasskeys() || config('session.driver') === 'database'),
            ],
            'account' => [
                'label' => __('Account'),
                'icon' => 'cog-6-tooth',
                'description' => __('Danger zone. What you do here signs you out everywhere and cannot be undone after :days days.', ['days' => config('bookflix.privacy.deactivated_retention_days')]),
                'component' => 'pages::settings.deactivate-account-form',
                'show' => $verified,
            ],
        ];

        return array_map(
            fn (array $section): array => array_diff_key($section, ['show' => true]),
            array_filter($sections, fn (array $section): bool => $section['show']),
        );
    }
}; ?>

@php($admin = auth()->user()->can('access-admin'))

{{-- The reader shell is flush here and the page brings its own gutter, as Profile does; the admin shell pads the sides itself. --}}
<div @class(['px-gutter pt-6 pb-12 lg:pt-10' => ! $admin, 'pt-8' => $admin])>
<div class="mx-auto w-full max-w-[75rem]">
    <x-page-header
        :eyebrow="$admin ? __('Account') : null"
        :title="__('Settings')"
        :description="$admin ? __('Your name and email, how you sign in, and your account.') : __('Your profile, how you like to read, your privacy, how you sign in and your account, on one page.')"
        class="mb-6"
    />

    {{-- The sections, with the summary column beside them from 1024px (360px wide) and under them below that. --}}
    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_22.5rem]">
        <div class="min-w-0">
            {{-- One sticky bar of links to the sections (P4-R4); on a phone it scrolls sideways. `settingsNav` marks the section being read. --}}
            <nav aria-label="{{ __('Settings') }}" x-data="settingsNav" class="sticky top-0 z-20 -mx-2 mb-4 bg-canvas/90 px-2 py-2 backdrop-blur-md">
                <ul x-ref="strip" class="flex gap-1 overflow-x-auto [scrollbar-width:none]">
                    @foreach ($this->sections as $id => $section)
                        <li class="shrink-0">
                            <a
                                href="#{{ $id }}"
                                @click="mark('{{ $id }}')"
                                :aria-current="current === '{{ $id }}' ? 'true' : null"
                                :class="current === '{{ $id }}' ? 'bg-surface-card text-ink' : 'text-ink-subtle hover:bg-surface-deep hover:text-ink'"
                                class="focus-ring flex min-h-11 items-center gap-2 rounded-control px-4 text-meta font-medium whitespace-nowrap text-ink-subtle"
                            >
                                <flux:icon :name="$section['icon']" variant="outline" class="size-5 shrink-0" />
                                {{ $section['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="flex min-w-0 flex-col gap-10">
                @foreach ($this->sections as $id => $section)
                    <x-settings.section :id="$id" :title="$section['label']" :description="$section['description']" wire:key="section-{{ $id }}">
                        <livewire:dynamic-component :is="$section['component']" :key="'settings-'.$id" />
                    </x-settings.section>
                @endforeach

                {{-- Where the sections end: the nav marks the last section once this line is on screen (it may be too short to reach the nav's band). --}}
                <div data-settings-end aria-hidden="true" class="h-px"></div>
            </div>
        </div>

        <aside aria-label="{{ __('Summary') }}" class="min-w-0 lg:sticky lg:top-6 lg:self-start">
            <livewire:pages::settings.summary />
        </aside>
    </div>

    {{-- The password check for the Security section's actions, outside the sections so their updates never redraw it. --}}
    @if (isset($this->sections['security']))
        <x-settings.password-dialog />
    @endif
</div>
</div>
