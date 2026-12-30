{{--
    The guest's sticky Get started on a phone (C4): a bar along the bottom edge, below 768px only. It clears the home indicator through the safe-area
    inset (the landing layout opts into `viewport-fit=cover`, P4-R10), and it leaves with the header once the FAQ has passed and the closing
    section reaches the top (A1, P4-R5): from there the closing section carries the page's own Get started. While it is gone it is inert, so nothing in it can be tabbed to. It sits under the
    header (z-40) and the menu drawer (z-50), and landing.css pads the page's scroll so a focused control is never left behind it.
--}}
<div
    data-test="sticky-cta"
    wire:transition.navigate="bottom-bar"
    x-data
    :inert="$store.landingChrome.pastFaq"
    :class="{ 'translate-y-full opacity-0 pointer-events-none': $store.landingChrome.pastFaq }"
    class="fixed inset-x-0 bottom-0 z-30 border-t border-hairline bg-canvas/90 px-gutter pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur-md motion-safe:transition-[transform,opacity] motion-safe:duration-(--motion-base) md:hidden"
>
    <x-cta :href="route('register')" class="w-full">{{ __('Get started') }}</x-cta>
</div>
