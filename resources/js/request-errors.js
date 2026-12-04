/*
 * One readable message when a Livewire request fails on the server (Task 6.7, P6-R7), for every form and button at once: a toast in
 * place of Livewire's raw error modal (which shows the whole error page in a box). A 419 is left to Livewire's own "This page has
 * expired, refresh?" prompt, and a request that was cancelled (a newer one, or leaving the page) says nothing. A network failure, where
 * nothing came back, says so. Each failure is still written to the console for whoever is debugging.
 */
export const messages = {
    403: 'You are not allowed to do that.',
    429: 'Too many attempts. Wait a minute and try again.',
    network: 'We could not reach Bookflix. Check your connection and try again.',
    server: 'Something went wrong on our side. Your changes were not saved. Try again in a moment.',
};

function toast(text) {
    window.Flux?.toast({ text, variant: 'danger' });
}

export default function registerRequestErrors(Livewire) {
    Livewire.interceptRequest(({ request, onError, onFailure }) => {
        onError(({ response, preventDefault }) => {
            if (response.status === 419 || response.aborted || request.isCancelled?.()) {
                return;
            }

            preventDefault();
            console.error(`Livewire request failed with ${response.status}.`);
            toast(messages[response.status] ?? messages.server);
        });

        onFailure(({ error }) => {
            if (error?.name === 'AbortError' || request.isCancelled?.()) {
                return;
            }

            console.error('Livewire request did not reach the server.', error);
            toast(messages.network);
        });
    });
}
