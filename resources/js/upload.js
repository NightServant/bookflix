/**
 * `bulkUpload`: the file picker of the upload page (resources/views/pages/library/⚡upload.blade.php, Task 7.8). The reader picks or drops up to
 * `max` files; they go up one at a time through Livewire's temporary upload into `incoming`, and after each the page's `receive()` reads the
 * file, matches it to a story and adds its row. While a file is on its way it has its own row here, with its own progress bar; a file Livewire
 * refuses (too large for any book) keeps that row with the reason until the reader dismisses it. Files past `max` are not sent.
 */
export default function bulkUpload(Alpine) {
    Alpine.data('bulkUpload', ({ max, strings }) => ({
        dragging: false,
        items: [],
        queue: [],
        busy: false,
        next: 0,

        pick(fileList) {
            const files = [...(fileList ?? [])];

            files.forEach((file, index) => {
                const item = { key: ++this.next, name: file.name, progress: 0, error: index < max ? '' : strings.tooMany };

                this.items.push(item);

                if (! item.error) {
                    this.queue.push({ file, key: item.key });
                }
            });

            this.run();
        },

        drop(event) {
            this.dragging = false;
            this.pick(event.dataTransfer?.files);
        },

        choose(event) {
            this.pick(event.target.files);
            // The same file can be picked again after it is removed.
            event.target.value = '';
        },

        dismiss(key) {
            this.items = this.items.filter((item) => item.key !== key);
        },

        async run() {
            if (this.busy) {
                return;
            }

            this.busy = true;

            while (this.queue.length > 0) {
                const { file, key } = this.queue.shift();

                await this.send(file, key);
            }

            this.busy = false;
        },

        item(key) {
            return this.items.find((item) => item.key === key);
        },

        send(file, key) {
            return new Promise((resolve) => {
                const failed = (message) => {
                    const item = this.item(key);

                    if (item) {
                        item.error = message;
                    }

                    resolve();
                };

                this.$wire.$upload(
                    'incoming',
                    file,
                    async () => {
                        try {
                            await this.$wire.receive();
                            this.dismiss(key);
                        } catch {
                            failed(strings.failed);

                            return;
                        }

                        resolve();
                    },
                    () => failed(strings.failed),
                    (event) => {
                        const item = this.item(key);

                        if (item) {
                            item.progress = event.detail.progress;
                        }
                    },
                    () => failed(strings.cancelled),
                );
            });
        },
    }));
}
