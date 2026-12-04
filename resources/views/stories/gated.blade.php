{{--
    What a direct link to a mature or adult story answers while the reader has not turned those titles on (HTTP 403): nothing of the title, only
    why and where to change it. The same gate hides these stories from search, Discover, shelves and recommendations (App\Access\MatureAccess).
    A guest (the story pages are public, P6-R5) is told these titles need an account and is offered sign-in instead of settings they cannot open.
--}}
<x-layouts::app :title="__('Mature title')">
    @guest
        <x-page-header
            :eyebrow="__('Mature and adult titles')"
            :title="__('This title is for adult readers')"
            :description="__('Mature and adult titles are only for signed-in readers who turn them on in their privacy settings and confirm that they are 18 or older.')"
        />

        <div class="mt-8 flex flex-wrap gap-3">
            <x-cta icon="arrow-right-end-on-rectangle" :href="route('login')" data-test="gated-sign-in">{{ __('Sign in') }}</x-cta>
            <x-cta variant="secondary" :href="route('register')">{{ __('Get started') }}</x-cta>
        </div>
    @else
        <x-page-header
            :eyebrow="__('Mature and adult titles')"
            :title="__('This title is for adult readers')"
            :description="__('Mature and adult titles stay hidden until you turn them on in your privacy settings, where you confirm that you are 18 or older.')"
        />

        <div class="mt-8 flex flex-wrap gap-3">
            <x-cta icon="shield-check" :href="route('settings.edit').'#privacy'" wire:navigate>{{ __('Open privacy settings') }}</x-cta>
            <x-cta variant="secondary" icon="compass" :href="route('discover')" wire:navigate>{{ __('Browse Discover') }}</x-cta>
        </div>
    @endguest
</x-layouts::app>
