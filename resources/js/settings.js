/*
 * The settings page (A3).
 *
 * `settingsNav`: the sticky bar of section links marks the section being read with aria-current="true". One IntersectionObserver (never a scroll
 * listener) watches a band from 25% to 35% down the window; the first section in it is the current one. A short last section can never reach the
 * band, so a second observer on a line at the end of the sections marks the last one once the page is scrolled to its end; above the first
 * section, the first one is marked. A click marks its section at once. On a phone the bar is a strip that scrolls sideways, and the current link is kept in view inside it.
 *
 * `settingToggle(ok)`: the line under a setting that saves on its own (<x-settings.toggle-status>). "Saved." fades after three seconds; an error
 * stays. The server draws the line anew for each save, so each one starts its own timer.
 */
export default function settings(Alpine) {
    Alpine.data('settingsNav', () => ({
        current: null,

        init() {
            const ids = [...this.$el.querySelectorAll('a[href^="#"]')].map((link) => link.hash.slice(1));
            const sections = ids.map((id) => document.getElementById(id)).filter(Boolean);
            const inBand = new Set();
            let atEnd = false;

            const update = () => {
                const last = sections.at(-1);
                const first = sections.find((section) => inBand.has(section));

                if (atEnd && last) {
                    this.mark(last.id);
                } else if (first) {
                    this.mark(first.id);
                } else if (sections[0] && sections[0].getBoundingClientRect().top >= window.innerHeight * 0.25) {
                    // Above the first section (the page's heading is in view): the first one is next.
                    this.mark(sections[0].id);
                }
            };

            this.band = new IntersectionObserver(
                (entries) => {
                    entries.forEach((entry) => (entry.isIntersecting ? inBand.add(entry.target) : inBand.delete(entry.target)));
                    update();
                },
                { rootMargin: '-25% 0px -65% 0px' },
            );
            sections.forEach((section) => this.band.observe(section));

            const end = document.querySelector('[data-settings-end]');

            if (end) {
                this.end = new IntersectionObserver(([entry]) => {
                    atEnd = entry.isIntersecting;
                    update();
                });
                this.end.observe(end);
            }
        },

        mark(id) {
            if (this.current === id) {
                return;
            }

            this.current = id;

            // Keep the current link in view inside the phone's sideways strip, without moving the page.
            this.$nextTick(() => {
                const link = this.$el.querySelector(`a[href="#${id}"]`);
                const strip = this.$refs.strip;

                if (!link || !strip || strip.scrollWidth <= strip.clientWidth) {
                    return;
                }

                const left = link.offsetLeft - strip.offsetLeft;

                if (left < strip.scrollLeft || left + link.offsetWidth > strip.scrollLeft + strip.clientWidth) {
                    strip.scrollTo({ left: Math.max(0, left - 16) });
                }
            });
        },

        destroy() {
            this.band?.disconnect();
            this.end?.disconnect();
        },
    }));

    Alpine.data('settingToggle', (ok) => ({
        shown: true,

        init() {
            if (ok) {
                this.timer = setTimeout(() => (this.shown = false), 3000);
            }
        },

        destroy() {
            clearTimeout(this.timer);
        },
    }));
}
