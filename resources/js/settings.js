/*
 * The settings page (A3).
 *
 * `settingsNav`: the sticky bar of section links marks the section being read with aria-current="true". One IntersectionObserver (never a scroll
 * listener) watches a band from 25% to 35% down the window; the first section in it is the current one. A short last section can never reach the
 * band, so a second observer on a line at the end of the sections marks the last one once that line is in view or above it; above the first
 * section, the first one is marked. A click marks its section at once. On a phone the bar is a strip that scrolls sideways, and the current link is kept in view inside it.
 *
 * `settingToggle(ok)`: the line under a setting that saves on its own (<x-settings.toggle-status>). "Saved." fades after three seconds; an error
 * stays. The server draws the line anew for each save, so each one starts its own timer.
 *
 * `$store.passwordGate`: the actions that weaken sign-in go through `run(callback)`. It asks Fortify whether the password was confirmed in the last
 * three hours; if so the action runs at once, else the "Confirm your password" dialog (<x-settings.password-dialog>) opens and the action runs
 * after Fortify accepts the password. The server checks again on every one of those actions (RequiresRecentPassword) and, when the confirmation
 * has run out, sends `password-confirmation-required`: the dialog then opens with nothing to replay, and the person clicks again.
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
                // The line counts while it is in view or anywhere above the window (on a phone the summary comes after the sections, so the end of the
                // page is past it). The root reaches far above the window so that a jump from below the line to above it is still one crossing.
                this.end = new IntersectionObserver(
                    ([entry]) => {
                        atEnd = entry.isIntersecting;
                        update();
                    },
                    { rootMargin: '1000000px 0px 0px 0px' },
                );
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

    Alpine.store('passwordGate', {
        busy: false,
        error: '',
        pending: null,
        trigger: null,

        dialog() {
            return document.querySelector('[data-password-dialog]');
        },

        async run(callback) {
            if (await this.confirmed()) {
                return callback();
            }

            this.ask(callback);
        },

        async confirmed() {
            const form = this.dialog();

            // No dialog on this page: go ahead, and the server answers for itself.
            if (!form) {
                return true;
            }

            try {
                const response = await fetch(form.dataset.statusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

                return response.ok && (await response.json()).confirmed === true;
            } catch {
                return false;
            }
        },

        ask(callback = null) {
            if (!this.dialog()) {
                return;
            }

            this.pending = callback;
            this.error = '';
            this.trigger = document.activeElement;
            window.Flux.modal('confirm-password').show();
        },

        async submit(form) {
            if (this.busy) {
                return;
            }

            this.busy = true;
            this.error = '';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (response.ok) {
                    const callback = this.pending;

                    this.pending = null;
                    window.Flux.modal('confirm-password').close();

                    if (callback) {
                        await callback();
                    }

                    return;
                }

                this.error = { 422: form.dataset.wrongPassword, 429: form.dataset.throttled }[response.status] ?? form.dataset.failed;
            } catch {
                this.error = form.dataset.failed;
            } finally {
                this.busy = false;
            }
        },

        // The dialog closed (Cancel, Escape, or after a confirmation): forget the password and the action, and give focus back to the button.
        closed() {
            this.dialog()?.reset();
            this.error = '';
            this.pending = null;

            const trigger = this.trigger;

            this.trigger = null;

            if (trigger?.isConnected) {
                trigger.focus();
            }
        },
    });

    window.addEventListener('password-confirmation-required', () => Alpine.store('passwordGate').ask());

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
