/**
 * Alpine data for the public landing page (resources/views/components/landing). Registered as a plugin so it lands before
 * Livewire.start() boots Alpine. Each piece is progressive: without it the page is complete and readable, just not animated.
 */
const reducedMotion = '(prefers-reduced-motion: reduce)';

export default function landing(Alpine) {
    /*
     * The landing chrome (A1, C4): the header and the phone's sticky Get started stay over the FAQ and leave once the closing section reaches the
     * header, and come back above it. `pastFaq` is fed by one IntersectionObserver (never a scroll listener) on a box that ends at a 1px sentinel
     * just after the FAQ and reaches up past the top of the page: anywhere above the closing section it is on screen, so every move across the line,
     * even a jump, changes its state and calls back (a 1px target is missed by a jump from far below it to far above it). The observer's root is the
     * viewport minus the header and 8px (P4-R5), so the header leaves as the closing section slides under it. Its first callback runs on load, so a
     * reload mid-page starts right.
     */
    Alpine.store('landingChrome', { pastFaq: false });

    Alpine.data('landingSentinel', () => ({
        init() {
            const chrome = Alpine.store('landingChrome');
            const header = document.querySelector('body > header, body > div > header');
            const offset = (header?.offsetHeight ?? 64) + 8;

            chrome.pastFaq = false;
            this.observer = new IntersectionObserver(
                ([entry]) => {
                    // Everything above the FAQ has left the root through its top edge: the FAQ (or what follows it) owns the screen.
                    chrome.pastFaq = !entry.isIntersecting && entry.boundingClientRect.bottom <= (entry.rootBounds?.top ?? offset) + 1;
                },
                { rootMargin: `-${offset}px 0px 0px 0px`, threshold: [0, 1] },
            );
            this.observer.observe(this.$el.querySelector('[data-faq-region]') ?? this.$el);
        },

        destroy() {
            this.observer?.disconnect();
            // A wire:navigate away leaves a clean state for the next page.
            Alpine.store('landingChrome').pastFaq = false;
        },
    }));

    /*
     * The walkthrough: on a wide screen with motion allowed, the product preview pins beside a column of statements and swaps as each
     * statement passes a line a third of the way down the viewport (`data-live` turns the pinned layout on in CSS, and `data-current` marks the step
     * and the preview in view). On a phone, with reduced motion or without this script, every statement sits above its own preview and
     * nothing is hidden or driven by scrolling.
     */
    Alpine.data('landingWalk', () => ({
        init() {
            const root = this.$root;
            const query = window.matchMedia(`(min-width: 64rem) and (not ${reducedMotion})`);
            const steps = [...root.querySelectorAll('[data-step]')];
            const previews = [...root.querySelectorAll('[data-preview]')];
            let observer = null;

            const show = (index) => {
                steps.forEach((step, at) => step.toggleAttribute('data-current', at === index));
                previews.forEach((preview, at) => preview.toggleAttribute('data-current', at === index));
            };

            const sync = () => {
                observer?.disconnect();
                observer = null;
                root.toggleAttribute('data-live', query.matches);

                if (!query.matches) {
                    steps.forEach((step) => step.removeAttribute('data-current'));
                    previews.forEach((preview) => preview.removeAttribute('data-current'));

                    return;
                }

                show(0);
                observer = new IntersectionObserver(
                    (entries) => entries.forEach((entry) => entry.isIntersecting && show(steps.indexOf(entry.target))),
                    { rootMargin: '-30% 0px -69% 0px' },
                );
                steps.forEach((step) => observer.observe(step));
            };

            query.addEventListener('change', sync);
            sync();
            this.off = () => {
                query.removeEventListener('change', sync);
                observer?.disconnect();
            };
        },

        destroy() {
            this.off?.();
        },
    }));

    /*
     * The phone menu: a drawer below 768px. `x-trap.inert.noscroll` (in the header markup) holds focus, makes the page inert and locks scrolling while it
     * is open. Escape, a backdrop tap and the close button return focus to the menu button; a link tap does not, because the link takes the reader to a section.
     * Growing past the breakpoint closes it, so the lock never outlives the drawer.
     */
    Alpine.data('landingMenu', () => ({
        open: false,

        init() {
            const query = window.matchMedia('(min-width: 48rem)');
            const onChange = (event) => event.matches && this.close(false);

            query.addEventListener('change', onChange);
            this.off = () => query.removeEventListener('change', onChange);
        },

        destroy() {
            this.off?.();
        },

        toggle() {
            this.open ? this.close() : (this.open = true);
        },

        close(returnFocus = true) {
            this.open = false;

            if (returnFocus) {
                // After the trap has let go: while it is active the rest of the page is inert and cannot take focus.
                // (The button sits in the header's own x-data scope, so it is found from the menu's root, not through $refs.)
                setTimeout(() => this.$root.querySelector('[data-test="landing-menu-button"]')?.focus(), 0);
            }
        },
    }));

    // The FAQ: one answer open at a time across both columns, each a button (aria-expanded, aria-controls) over a region. Arrow keys, Home and End move
    // between the questions in order (the DOM holds the left column, then the right, so Down from the third question goes to the fourth).
    Alpine.data('landingFaq', () => ({
        // "What is Bookflix?" starts open (A2); the server renders it open too, so nothing flashes before this runs.
        open: 0,

        toggle(index) {
            this.open = this.open === index ? null : index;
        },

        move(event) {
            const buttons = [...this.$root.querySelectorAll('[data-faq-button]')];
            const at = buttons.indexOf(document.activeElement);
            const next = { ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: buttons.length - 1 }[event.key];

            if (at === -1 || next === undefined) return;

            event.preventDefault();
            buttons[(next + buttons.length) % buttons.length].focus();
        },
    }));
}
