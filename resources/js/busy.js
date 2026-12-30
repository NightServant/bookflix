/*
 * One action at a time (Masterplan 2, G). Livewire marks the control an action started from with `data-loading` until the answer is in (Flux's
 * buttons add `data-flux-loading`), and app.css keeps the pointer off it. Enter and Space still get through that, so a click on a busy control
 * stops here. `disabled` would stop it too, but it takes the focus away from someone on the keyboard. Forms are not in the list: Livewire disables
 * a form's own submit button while it is sent.
 */
const CONTROLS = 'button, a, th, ui-menu-checkbox';

export default function registerBusyGuard() {
    document.addEventListener(
        'click',
        (event) => {
            const control = event.target instanceof Element ? event.target.closest(CONTROLS) : null;

            // A column heading holds a button of its own, so the mark can be one step further up.
            if (control?.closest('[data-loading], [data-flux-loading]')?.matches(CONTROLS)) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        },
        true,
    );
}
