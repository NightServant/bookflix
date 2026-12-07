import startProgress, { guestPlace } from './progress';

/**
 * `readerChrome`: the state and behaviour of the reader page's own interface, for every format (resources/views/pages/reader/⚡show.blade.php).
 * The engines (EPUB now; PDF and comics next) talk to it only through events on the window, so it never touches a book:
 *   in:  `reader:ready` { format, toc, total, direction?, subtitle? }, `reader:relocate` { percent, locator, chapter, chapterHref?, label, atEnd },
 *        `reader:error` { kind: 'corrupt' | 'password' | 'unavailable' | 'network' }, `reader:activity` (input inside a book's iframe),
 *        `reader:tap` { x } (a touch tap inside it, as a fraction of the window's width).
 *   out: `reader:next`, `reader:prev`, `reader:goto` { href | percent | page | cfi }, `reader:settings` { ...settings }, `reader:retry`.
 * A book (the EPUB engine) also has the reader's marks: in `reader:page` { cfi, excerpt, bookmark }, `reader:selection` { cfi, text, top, bottom,
 * left, right } | null, `reader:mark-open` { cfi }, `reader:search-results` { label, items }, `reader:search-progress`, `reader:search-done`;
 * out `reader:marks` { marks }, `reader:unselect`, `reader:search` { query }. Marks are saved through the page's Livewire methods.
 * It also owns what the page shows around the book: the panels (settings, contents, with focus trapped by `x-trap`), the auto-hiding bars, the
 * keyboard, full screen, the cards for the opening, couldn't-open and withdrawn states and the end of the book, and the reading settings, which
 * are kept on this device in localStorage (the direction of a comic per story). The progress save is started from here too (./progress.js).
 */
const HIDE_AFTER = 3000;
const SETTINGS_KEY = 'bookflix.reader.settings';
const COMIC_KEY = 'bookflix.reader.comic.';
const FONT_SIZES = [90, 100, 115, 130, 150];

const DEFAULTS = {
    epub: { fontSize: 100, lineHeight: '1.6', typeface: 'book', layout: 'paginated', theme: 'dark', margin: 'normal' },
    pages: { fit: 'height', spread: 'one', direction: 'ltr' },
    webtoon: { fit: 'standard' },
    pdf: {},
};

// Every read and write of the device's storage may throw (private windows, blocked site data): the reader works without it.
const read = (key) => {
    try {
        return JSON.parse(window.localStorage.getItem(key) ?? 'null');
    } catch {
        return null;
    }
};

const write = (key, value) => {
    try {
        window.localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Not kept; the settings still apply to this page.
    }
};

// How long the reader must rest on a place before it is announced to a screen reader.
const ANNOUNCE_AFTER = 600;

const percentText = (value) => `${Math.round((Number(value) || 0) * 10) / 10}`;

// The bottom bar shows a whole number, rounded down like the story page and the profile (never 100% before the end); the saved percent keeps its decimals.
const wholeText = (value) => `${Math.floor(Number(value) || 0)}`;

export default function readerChrome(Alpine) {
    Alpine.data('readerChrome', (config) => ({
        engine: config.engine,
        panel: null,
        state: config.state,
        finished: false,
        // A comic page zoomed in (Task 7.3): its side taps and swipes do not turn it.
        zoomed: false,
        chrome: true,
        toc: [],
        current: null,
        percent: config.percent,
        subtitle: config.subtitle,
        meta: config.meta,
        direction: config.direction,
        settings: {},
        sizes: FONT_SIZES,
        canFullscreen: false,
        fullscreen: false,
        strings: config.strings,
        atEnd: false,
        running: false,
        hideTimer: null,
        cleanups: [],
        announcement: '',
        announceTimer: null,
        narrow: false,
        // The reader's bookmarks and highlights in this book (a signed-in reader, the EPUB engine), and what goes with them.
        canMark: Boolean(config.canMark),
        marks: Array.isArray(config.marks) ? config.marks : [],
        sheet: 'contents',
        page: { cfi: null, excerpt: '', bookmark: null },
        selection: null,
        editing: null,
        draft: '',
        saving: false,
        notice: '',
        noticeTimer: null,
        query: '',
        searched: '',
        results: [],
        searching: false,
        searchProgress: 0,
        searchCapped: false,

        init() {
            this.settings = this.loadSettings();
            this.canFullscreen = Boolean(document.fullscreenEnabled);
            this.$watch('settings', () => this.saveSettings());

            const on = (target, name, handler, options) => {
                target.addEventListener(name, handler, options);
                this.cleanups.push(() => target.removeEventListener(name, handler, options));
            };

            on(window, 'reader:ready', (event) => this.onReady(event.detail ?? {}));
            on(window, 'reader:relocate', (event) => this.onRelocate(event.detail ?? {}));
            on(window, 'reader:error', (event) => this.onError(event.detail ?? {}));
            on(window, 'reader:activity', (event) => this.activity(event.detail?.pointerType));
            on(window, 'reader:tap', (event) => this.tap(event.detail?.x));
            on(window, 'reader:zoom', (event) => (this.zoomed = Boolean(event.detail?.zoomed)));
            on(window, 'reader:swipe', (event) => this.swipe(event.detail?.forward));
            on(window, 'reader:page', (event) => (this.page = { cfi: null, excerpt: '', bookmark: null, ...(event.detail ?? {}) }));
            on(window, 'reader:selection', (event) => (this.selection = this.canMark ? (event.detail ?? null) : null));
            on(window, 'reader:mark-open', (event) => this.openMark(event.detail?.cfi));
            on(window, 'reader:search-results', (event) => this.results.push(event.detail));
            on(window, 'reader:search-progress', (event) => (this.searchProgress = Number(event.detail?.progress) || 0));
            on(window, 'reader:search-done', (event) => this.searchDone(event.detail ?? {}));
            on(window, 'keydown', (event) => this.onKey(event));
            on(window, 'pointermove', (event) => event.pointerType === 'mouse' && this.wake());
            on(this.$root, 'focusin', () => this.wake());
            on(this.$root, 'pointerup', (event) => this.onPointerUp(event));
            on(document, 'fullscreenchange', () => (this.fullscreen = Boolean(document.fullscreenElement)));

            // Below 1024px (a phone, or a desktop zoomed to 200%) the PDF's page field is not in the top bar: Contents holds it.
            const small = window.matchMedia('(max-width: 1023.98px)');
            const track = () => (this.narrow = small.matches);

            track();
            small.addEventListener('change', track);
            this.cleanups.push(() => small.removeEventListener('change', track));

            this.wake();

            this.cleanups.push(startProgress({ url: this.container.dataset.progressUrl, guestKey: this.guestKey }));

            this.start();
        },

        // A guest's place is kept in this browser only (P7-R13), under one key per file.
        get guestKey() {
            return this.container.dataset.guest ? `bookflix.guest.progress.${this.container.dataset.sourceId}` : null;
        },

        destroy() {
            clearTimeout(this.hideTimer);
            clearTimeout(this.announceTimer);
            clearTimeout(this.noticeTimer);
            this.cleanups.forEach((cleanup) => cleanup());
            this.cleanups = [];
        },

        get container() {
            return this.$root.querySelector('[data-reader-engine]');
        },

        // The engine's own code is loaded only on the reader page, and only for the format that is open.
        start() {
            if (this.state === 'corrupt') {
                return;
            }

            // A guest resumes from this browser: the engine reads its starting place from the container, as it does the server's for a reader.
            const place = this.guestKey ? guestPlace(this.guestKey) : null;

            if (place) {
                this.container.dataset.resumeLocator = JSON.stringify(place.locator);
                this.container.dataset.resumePercent = String(place.percent);
                this.percent = place.percent;
            }

            const load = this.engine === 'pdf' ? import('./pdf') : this.engine === 'epub' ? import('./epub') : import('./pages');
            const mode = this.engine === 'webtoon' ? 'webtoon' : 'pages';

            load.then((module) => {
                this.running = true;
                this.cleanups.push(module.default(this.container, { settings: { ...this.settings }, mode }));
            }).catch(() => this.onError({ kind: 'corrupt' }));
        },

        // ---- settings, on this device ----

        loadSettings() {
            const defaults = { ...DEFAULTS[this.engine] };
            const comic = this.engine === 'pages' || this.engine === 'webtoon';
            // A comic's choices are kept for the story; a book's for every book.
            const stored = (comic ? read(COMIC_KEY + config.mediaId) : read(SETTINGS_KEY)) ?? {};
            const settings = { ...defaults };

            if (this.engine === 'pages') {
                settings.direction = config.direction;
            }

            for (const key of Object.keys(defaults)) {
                if (stored[key] !== undefined && typeof stored[key] === typeof defaults[key]) {
                    settings[key] = stored[key];
                }
            }

            if (settings.direction !== undefined && settings.direction !== 'rtl' && settings.direction !== 'ltr') {
                settings.direction = config.direction;
            }

            if (this.engine === 'pages') {
                this.direction = settings.direction;
            }

            return settings;
        },

        saveSettings() {
            if (this.engine === 'pages' || this.engine === 'webtoon') {
                write(COMIC_KEY + config.mediaId, this.settings);
            } else {
                write(SETTINGS_KEY, { ...(read(SETTINGS_KEY) ?? {}), ...this.settings });
            }

            if (this.settings.direction !== undefined) {
                this.direction = this.settings.direction;
            }

            window.dispatchEvent(new CustomEvent('reader:settings', { detail: { ...this.settings } }));
        },

        stepSize(by) {
            const index = Math.min(this.sizes.length - 1, Math.max(0, this.sizes.indexOf(this.settings.fontSize) + by));
            this.settings.fontSize = this.sizes[index];
        },

        // ---- engine events ----

        onReady(detail) {
            this.toc = Array.isArray(detail.toc) ? detail.toc : [];

            // An engine may name the book's kind and size ("PDF · 248 pages") where the chapter would be.
            if (typeof detail.subtitle === 'string') {
                this.subtitle = detail.subtitle;
            }

            if (detail.direction === 'rtl' || detail.direction === 'ltr') {
                this.direction = detail.direction;
            }

            this.state = 'ready';
            this.wake();
            this.engine === 'epub' && this.sendMarks();
        },

        onRelocate(detail) {
            this.percent = Number(detail.percent) || 0;
            this.current = detail.chapterHref ?? null;

            if (detail.chapter) {
                this.subtitle = detail.chapter;
            }

            if (detail.label !== undefined) {
                this.meta = detail.label;
            }

            // The place is said once the reader has stopped moving, not at every page of a quick run (a polite live region, WCAG 4.1.3).
            if (!detail.initial) {
                clearTimeout(this.announceTimer);
                this.announceTimer = setTimeout(() => (this.announcement = detail.announce ?? detail.label ?? ''), ANNOUNCE_AFTER);
            }

            // The card shows when the reader turns onto the last page, not when the book opens on it.
            this.finished = Boolean(detail.atEnd) && !detail.initial && (this.engine === 'epub' || this.engine === 'pdf');
            this.atEnd = Boolean(detail.atEnd);
        },

        onError({ kind }) {
            if (kind === 'unavailable') {
                this.state = 'withdrawn';
                const text = this.$root.querySelector('[data-reader=withdrawn-text]');

                if (text) {
                    text.textContent = text.dataset.template.replace(':percent', percentText(this.percent));
                }
            } else if (kind === 'password') {
                this.state = 'password';
            } else if (kind === 'network') {
                this.state = 'network';
            } else {
                this.state = 'corrupt';
            }

            this.finished = false;
            this.panel = null;
            this.chrome = true;
        },

        // The Contents sheet's own page field (a PDF on a small screen).
        goToPage(value) {
            const page = Number.parseInt(String(value).trim(), 10);

            if (Number.isInteger(page) && page >= 1) {
                this.command('goto', { page });
                this.panel = null;
            }
        },

        retry() {
            // An archive the server could not read never started an engine: ask for the page again.
            if (!this.running) {
                window.location.reload();

                return;
            }

            this.state = 'opening';
            window.dispatchEvent(new CustomEvent('reader:retry'));
        },

        // ---- the numbers on the bars ----

        get percentLabel() {
            return `${wholeText(this.percent)}%`;
        },

        // PDF contents come from the file's outline: a document without one has no Contents button.
        get hasContents() {
            return this.engine !== 'pdf' || this.narrow || this.toc.length > 0;
        },

        get valueText() {
            return this.strings.read.replace(':percent', percentText(this.percent));
        },

        get contentsNote() {
            const item = this.toc.find((entry) => entry.href === this.current);
            const text = item ? this.strings.noteIn.replace(':chapter', item.label) : this.strings.note;

            return text.replace(':percent', percentText(this.percent));
        },

        // Once the book is open and the chapter list has nothing after this chapter.
        get lastChapter() {
            return this.state === 'ready' && this.nextChapterHref === null;
        },

        get nextChapterHref() {
            const index = this.toc.findIndex((entry) => entry.href === this.current);

            return this.toc[index + 1]?.href ?? null;
        },

        nextChapter() {
            const href = this.nextChapterHref;

            href && !this.lastChapter && this.command('goto', { href });
        },

        scrub(value) {
            this.percent = Number(value);
        },

        seek(value) {
            this.percent = Number(value);
            this.command('goto', { percent: this.percent });
        },

        // ---- commands to the engine ----

        command(name, detail) {
            window.dispatchEvent(new CustomEvent(`reader:${name}`, { detail }));
        },

        // The reading direction of the page: a right-to-left comic or book turns the other way.
        get rtl() {
            return this.direction === 'rtl';
        },

        // The side buttons: the left one goes forward when the page turns right to left.
        get forwardLeft() {
            return this.rtl;
        },

        get forwardRight() {
            return !this.rtl;
        },

        // A forward move from the last page opens the end card: a book, and a paged comic (whose card never opens on arrival, Task 7.4).
        turn(forward) {
            if (forward && this.atEnd && (this.engine === 'epub' || this.engine === 'pages')) {
                this.finished = true;
            }

            this.command(forward ? 'next' : 'prev');
        },

        // ---- panels ----

        open(panel, opener) {
            // The trap hands focus back to whatever had it when the panel opened: with the keyboard that has to be the button.
            opener && document.activeElement !== opener && opener.focus();
            this.panel = panel;
        },

        // ---- the bars ----

        wake() {
            this.chrome = true;
            clearTimeout(this.hideTimer);
            this.hideTimer = setTimeout(() => this.tryHide(), HIDE_AFTER);
        },

        activity(pointerType) {
            pointerType !== 'touch' && this.wake();
        },

        tryHide() {
            const busy = this.panel !== null || this.state !== 'ready' || this.finished;
            const inside = [...this.$root.querySelectorAll('.reader-chrome')].some((bar) => bar.contains(document.activeElement) || bar.matches(':hover'));

            if (busy || inside) {
                return this.wake();
            }

            this.chrome = false;
        },

        // A tap on the page (touch only): the middle third shows or hides the bars, the sides turn the page of a paged format. The paged comic
        // tells a tap from a double-tap (zoom) itself and sends its taps as `reader:tap`.
        onPointerUp(event) {
            if (event.pointerType !== 'touch' || event.target.closest('a, button, input, [role=dialog], [role=radio], .reader-chrome, [data-reader-state], [data-reader=pages-stage]')) {
                return;
            }

            this.tap(event.clientX / window.innerWidth);
        },

        tap(x) {
            if (typeof x !== 'number' || this.state !== 'ready' || this.panel !== null || this.finished) {
                return;
            }

            if (x > 1 / 3 && x < 2 / 3) {
                this.chrome ? this.hideNow() : this.wake();
            } else if (this.zoomed) {
                // The reader is looking closely at a zoomed page: a side tap does not turn it.
            } else if (this.engine === 'epub' || this.engine === 'pages') {
                this.turn((x >= 2 / 3) !== this.rtl);
            } else if (this.engine === 'webtoon') {
                this.chrome ? this.hideNow() : this.wake();
            }
        },

        swipe(forward) {
            if (typeof forward === 'boolean' && this.state === 'ready' && this.panel === null && !this.finished && !this.zoomed) {
                this.turn(forward);
            }
        },

        hideNow() {
            clearTimeout(this.hideTimer);
            this.chrome = false;
        },

        // ---- the keyboard ----

        onKey(event) {
            this.wake();

            if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }

            const target = event.target instanceof Element ? event.target : null;

            if (target?.closest('input, textarea, select, [contenteditable=""], [contenteditable=true]')) {
                return;
            }

            if (event.key === 'Escape') {
                if (this.panel !== null) {
                    this.panel = null;
                    event.preventDefault();
                } else if (this.selection !== null) {
                    this.unselect();
                    event.preventDefault();
                }

                return;
            }

            if (this.state !== 'ready') {
                return;
            }

            const key = event.key;

            if (key === 'f' || key === 'F') {
                event.preventDefault();
                this.toggleFullscreen();
            } else if (key === '/' && this.hasContents && this.engine !== 'pages' && this.engine !== 'webtoon' && this.panel === null) {
                event.preventDefault();
                this.open('contents', this.$root.querySelector('[data-reader=contents-button]'));
            } else if (this.panel === null && !this.finished) {
                // Space on a button or a link is theirs; the arrows on a radio group or a slider are theirs.
                const forward = { PageDown: true, ' ': !event.shiftKey, ArrowRight: !this.rtl, ArrowLeft: this.rtl };
                const backward = { PageUp: true, ' ': event.shiftKey, ArrowLeft: !this.rtl, ArrowRight: this.rtl };

                if ((key === ' ' && target?.closest('button, a, summary, [role=radio], [role=slider]')) || (key.startsWith('Arrow') && target?.closest('[role=radio], [role=slider]'))) {
                    return;
                }

                if (forward[key]) {
                    event.preventDefault();
                    this.turn(true);
                } else if (backward[key]) {
                    event.preventDefault();
                    this.turn(false);
                }
            }
        },

        // ---- bookmarks, highlights and notes (a signed-in reader in a book) ----

        get bookmarks() {
            return this.marks.filter((mark) => mark.kind === 'bookmark');
        },

        get highlights() {
            return this.marks.filter((mark) => mark.kind === 'highlight');
        },

        // The engine keeps only what it needs to draw and place them.
        sendMarks() {
            this.command('marks', { marks: this.marks.map(({ id, kind, cfi }) => ({ id, kind, cfi })) });
        },

        get chapterLabel() {
            return this.toc.find((entry) => entry.href === this.current)?.label ?? null;
        },

        async addMark(payload) {
            if (this.saving) {
                return null;
            }

            this.saving = true;

            try {
                const saved = await this.$wire.addAnnotation({ chapter: this.chapterLabel, percent: Math.min(100, Math.max(0, Number(this.percent) || 0)), ...payload });

                if (!saved) {
                    this.fail();

                    return null;
                }

                this.marks = [...this.marks.filter((mark) => mark.id !== saved.id), saved].sort((a, b) => a.percent - b.percent || a.id - b.id);
                this.sendMarks();

                return saved;
            } catch {
                this.fail();

                return null;
            } finally {
                this.saving = false;
            }
        },

        async removeMark(mark) {
            try {
                if (!(await this.$wire.removeAnnotation(mark.id))) {
                    return this.fail();
                }
            } catch {
                return this.fail();
            }

            this.marks = this.marks.filter((entry) => entry.id !== mark.id);
            this.sendMarks();
            this.say(mark.kind === 'bookmark' ? this.strings.bookmarkRemoved : this.strings.highlightRemoved);
        },

        async toggleBookmark() {
            const here = this.marks.find((mark) => mark.id === this.page.bookmark);

            if (here) {
                return this.removeMark(here);
            }

            if (this.page.cfi && (await this.addMark({ kind: 'bookmark', cfi: this.page.cfi, excerpt: this.page.excerpt }))) {
                this.say(this.strings.bookmarkAdded);
            }
        },

        unselect() {
            this.selection = null;
            this.command('unselect');
        },

        async highlight(withNote = false) {
            const selection = this.selection;

            if (!selection) {
                return;
            }

            this.unselect();

            const saved = await this.addMark({ kind: 'highlight', cfi: selection.cfi, excerpt: selection.text });

            if (saved) {
                withNote ? this.editMark(saved) : this.say(this.strings.highlighted);
            }
        },

        // Where the Highlight and Note buttons float: above the selection, or below it when there is no room, inside the window.
        get selectionStyle() {
            const box = this.selection;

            // An object, not a string: a string would wipe the `display: none` that x-show keeps on the same element.
            if (!box) {
                return {};
            }

            const width = 240;
            const left = Math.min(window.innerWidth - width - 8, Math.max(8, (box.left + box.right) / 2 - width / 2));
            const above = box.top - 60;
            const top = above >= 72 ? above : Math.min(window.innerHeight - 64, box.bottom + 12);

            return { left: `${Math.round(left)}px`, top: `${Math.round(top)}px`, width: `${width}px` };
        },

        openMark(cfi) {
            const mark = this.highlights.find((entry) => entry.cfi === cfi);

            mark && this.editMark(mark);
        },

        editMark(mark) {
            this.editing = { ...mark };
            this.draft = mark.note ?? '';
            this.open('note', null);
        },

        async saveNote() {
            if (!this.editing || this.saving) {
                return;
            }

            this.saving = true;

            try {
                const saved = await this.$wire.saveNote(this.editing.id, this.draft);

                if (!saved) {
                    return this.fail();
                }

                this.marks = this.marks.map((mark) => (mark.id === saved.id ? saved : mark));
                this.panel = null;
                this.say(this.strings.noteSaved);
            } catch {
                this.fail();
            } finally {
                this.saving = false;
            }
        },

        async removeEditing() {
            const mark = this.marks.find((entry) => entry.id === this.editing?.id);

            this.panel = null;
            mark && (await this.removeMark(mark));
        },

        goToMark(mark) {
            this.command('goto', { cfi: mark.cfi });
            this.panel = null;
        },

        markPlace(mark) {
            return [mark.chapter, `${wholeText(mark.percent)}%`].filter(Boolean).join(' · ');
        },

        say(text) {
            this.announcement = '';
            this.$nextTick(() => (this.announcement = text));
        },

        // A mark that could not be saved says so on the page, not only to a screen reader.
        fail() {
            this.notice = this.strings.markFailed;
            this.say(this.strings.markFailed);
            clearTimeout(this.noticeTimer);
            this.noticeTimer = setTimeout(() => (this.notice = ''), 4000);
        },

        // ---- the sheet: contents, search, bookmarks, notes ----

        get sheets() {
            return this.engine !== 'epub' ? ['contents'] : this.canMark ? ['contents', 'search', 'bookmarks', 'notes'] : ['contents', 'search'];
        },

        openSheet(sheet, opener) {
            this.sheet = sheet;
            this.open('contents', opener);
            sheet === 'search' && this.$nextTick(() => this.$root.querySelector('[data-reader=search-input]')?.focus());
        },

        // Arrow keys move along the tabs and select (APG tabs, automatic activation).
        stepSheet(by) {
            const list = this.sheets;

            this.sheet = list[(list.indexOf(this.sheet) + by + list.length) % list.length];
            this.$nextTick(() => this.$root.querySelector(`[data-reader-tab=${this.sheet}]`)?.focus());
        },

        search() {
            this.searched = this.query.trim();
            this.results = [];
            this.searchProgress = 0;
            this.searchCapped = false;
            this.searching = this.searched !== '';
            this.command('search', { query: this.searched });
        },

        searchDone({ capped }) {
            this.searching = false;
            this.searchCapped = Boolean(capped);

            if (this.searched !== '') {
                this.say(this.searchSummary);
            }
        },

        get matchCount() {
            return this.results.reduce((total, group) => total + (group.items?.length ?? 0), 0);
        },

        get searchSummary() {
            if (this.searching) {
                return this.strings.searching.replace(':percent', `${Math.round(this.searchProgress * 100)}`);
            }

            if (this.searched === '') {
                return '';
            }

            if (this.matchCount === 0) {
                return this.strings.noMatches.replace(':query', this.searched);
            }

            if (this.searchCapped) {
                return this.strings.capped.replace(':count', `${this.matchCount}`);
            }

            return (this.matchCount === 1 ? this.strings.oneMatch : this.strings.matches).replace(':count', `${this.matchCount}`);
        },

        goToResult(item) {
            this.command('goto', { cfi: item.cfi });
            this.panel = null;
        },

        toggleFullscreen() {
            if (!document.fullscreenEnabled) {
                return;
            }

            const result = document.fullscreenElement ? document.exitFullscreen?.() : document.documentElement.requestFullscreen?.();

            result?.catch?.(() => {});
        },
    }));
}
