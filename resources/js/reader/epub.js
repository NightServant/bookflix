import 'foliate-js/view.js';
import * as CFI from 'foliate-js/epubcfi.js';
import { Overlayer } from 'foliate-js/overlayer.js';
import { emit, fill, Unavailable, NetworkError, signedStream } from './util.js';

/**
 * The EPUB engine (foliate-js 1.0.1). `<foliate-view>` renders the book in sandboxed iframes (the build strips `allow-scripts`, see vite.config.js),
 * one section at a time, paginated in columns or scrolled. This file only translates: the signed file is fetched and opened as a Blob, the place the
 * reader left is resumed (CFI, then fraction, then percent), foliate's `relocate` becomes `reader:relocate`, and the page's commands and
 * settings (`reader:next`, `reader:prev`, `reader:goto`, `reader:settings`) become calls on the view. Errors become `reader:error`: a file that
 * can't be opened is `corrupt`, a fetch answered 403 or 404 is `unavailable`. Contract: resources/js/reader/chrome.js.
 * It also draws the reader's highlights (`reader:marks`), says what is selected (`reader:selection`) and which bookmark is on the page
 * (`reader:page`), opens a highlight that is tapped (`reader:mark-open`), and searches the book (`reader:search` → `reader:search-results`,
 * `reader:search-progress`, `reader:search-done`).
 */
const COLORS = {
    dark: { background: ['--color-reader-dark', '#0a0a0a'], ink: ['--color-reader-dark-ink', '#ebebeb'], link: '#9ec5fe' },
    sepia: { background: ['--color-reader-sepia', '#211c14'], ink: ['--color-reader-sepia-ink', '#e8dcc6'], link: '#e0b96f' },
    light: { background: ['--color-reader-light', '#f6f4ef'], ink: ['--color-reader-light-ink', '#1c1c1c'], link: '#0b57d0' },
};

// The gap around the text, as foliate's `gap` (a share of the page width): [wide screen, phone]. An unknown value reads as normal.
const MARGINS = { narrow: ['4%', '3%'], normal: ['8%', '6%'], wide: ['14%', '10%'] };

// 100% in the settings is 18px of body text, a comfortable size for a page of two columns.
const BASE_SIZE = 1.125;

const FAMILIES = { serif: 'ui-serif, Georgia, serif', sans: 'ui-sans-serif, system-ui, sans-serif' };

// The most search matches listed: a common word in a long book would otherwise list thousands.
const SEARCH_LIMIT = 500;

const cssColor = ([name, fallback]) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;

// What goes inside every section of the book: the reader's theme, size, line spacing and typeface over the book's own styles.
function bookStyles(settings) {
    // Own keys only: a stored value such as "constructor" is not a theme.
    const colors = Object.hasOwn(COLORS, settings.theme) ? COLORS[settings.theme] : COLORS.dark;
    const scheme = colors === COLORS.light ? 'light' : 'dark';
    const background = cssColor(colors.background);
    const ink = cssColor(colors.ink);
    const family = FAMILIES[settings.typeface];

    return `
        html { color-scheme: ${scheme}; font-size: ${Math.round((Number(settings.fontSize) || 100) * BASE_SIZE)}% !important; background: ${background} !important; }
        body { background: ${background} !important; color: ${ink} !important; font-size: 1rem; }
        body *:not(a):not(a *) { color: inherit !important; }
        a:link, a:visited { color: ${colors.link} !important; }
        p, li, blockquote, dd, td, div { line-height: ${settings.lineHeight} !important; }
        ${family ? `body, body *:not(code):not(pre):not(kbd):not(samp) { font-family: ${family} !important; }` : ''}
        pre { white-space: pre-wrap !important; }
        img, svg, video { max-width: 100%; }
        ::selection { background: color-mix(in srgb, ${cssColor(['--color-reader-highlight', '#e3b341'])} 45%, transparent); }
    `;
}

const FILES = {
    epub: ['book.epub', 'application/epub+zip'],
    mobi: ['book.mobi', 'application/x-mobipocket-ebook'],
    fb2: ['book.fb2', 'application/x-fictionbook+xml'],
};

const flatten = (items, level = 0) => (items ?? []).flatMap((item) => [{ label: String(item.label ?? '').trim(), href: item.href, level }, ...flatten(item.subitems, level + 1)]);

export default function startEpub(container, { settings }) {
    const strings = JSON.parse(container.dataset.strings ?? '{}');
    const wide = window.matchMedia('(min-width: 1024px)');
    const resume = JSON.parse(container.dataset.resumeLocator ?? 'null');
    const resumePercent = Number(container.dataset.resumePercent) || 0;

    let current = { ...settings };
    let view = null;
    let flat = [];
    let initial = true;
    let opened = 0;
    // The reader's marks ({ id, kind, cfi }), the highlight CFIs drawn, the visible page, and the search running.
    let marks = [];
    let drawn = [];
    let page = null;
    let searching = 0;
    let pendingTap = null;

    const layout = () => {
        const renderer = view?.renderer;

        if (!renderer) {
            return;
        }

        const scrolled = current.layout === 'scrolled';

        renderer.setAttribute('flow', scrolled ? 'scrolled' : 'paginated');
        // Two columns of about 552px on a wide screen (a spread of 1104px), one column on a phone.
        renderer.setAttribute('max-column-count', wide.matches ? '2' : '1');
        renderer.setAttribute('max-inline-size', scrolled ? '720px' : '552px');
        renderer.setAttribute('gap', (Object.hasOwn(MARGINS, current.margin) ? MARGINS[current.margin] : MARGINS.normal)[wide.matches ? 0 : 1]);
        renderer.setStyles?.(bookStyles(current));
    };

    // Where the visible page starts in the whole book, 0 to 1 (foliate's own fraction is where it ends).
    const startFraction = (detail) => {
        const renderer = view.renderer;
        const fractions = view.getSectionFractions();
        const index = detail.section?.current ?? 0;
        const inSection = current.layout === 'scrolled' ? renderer.start / renderer.viewSize : (renderer.page - 1) / (renderer.pages - 2);
        const from = fractions[index] ?? 0;
        const to = fractions[index + 1] ?? 1;
        const value = from + (Number.isFinite(inSection) ? Math.min(1, Math.max(0, inSection)) : 0) * (to - from);

        return Number.isFinite(value) ? Math.min(1, Math.max(0, value)) : Math.min(1, Math.max(0, detail.fraction ?? 0));
    };

    // A link out of the book: foliate would open any address it holds in a new tab, `javascript:` and `data:` included. Only web and mail addresses open, without
    // giving the new page a handle on this one; the rest do nothing.
    const external = (event) => {
        event.preventDefault();

        let target = null;

        try {
            target = new URL(event.detail?.href ?? '', window.location.href);
        } catch {
            return;
        }

        if (['http:', 'https:', 'mailto:'].includes(target.protocol)) {
            window.open(target.href, '_blank', 'noopener,noreferrer');
        }
    };

    const relocated = ({ detail }) => {
        const renderer = view.renderer;
        const atEnd = Boolean(renderer.atEnd) || (current.layout === 'scrolled' && renderer.viewSize - renderer.end <= 2);
        const fraction = startFraction(detail);
        const percent = atEnd ? 100 : Math.min(99.99, Math.round(fraction * 10000) / 100);
        const item = detail.tocItem;
        const location = detail.location;
        const parts = [];
        let place = '';

        if (item && Number.isInteger(item.id) && flat.length > 0) {
            parts.push(fill(strings.chapterOf, { n: item.id + 1, total: flat.length }));
        }

        if (location?.total > 0) {
            const text = parts.length > 0 ? strings.pageOf : strings.pageOfFirst;

            parts.push(fill(text, { n: atEnd ? location.total : Math.min(location.total, location.current + 1), total: location.total }));
            place = fill(strings.pageOfFirst, { n: atEnd ? location.total : Math.min(location.total, location.current + 1), total: location.total });
        }

        page = { cfi: detail.cfi, excerpt: String(detail.range?.toString() ?? '').replace(/\s+/g, ' ').trim().slice(0, 200) };
        unselect();
        pageMarks();

        emit('reader:relocate', {
            percent,
            locator: { cfi: detail.cfi, fraction: Math.round(fraction * 100000) / 100000 },
            chapter: item?.label ? String(item.label).trim() : null,
            chapterHref: item?.href ?? null,
            label: parts.join(' · '),
            announce: [place, item?.label ? String(item.label).trim() : ''].filter(Boolean).join(', '),
            atEnd,
            initial,
        });
    };

    // Input inside the book's iframe never reaches the page: forward it, so the keys, the bars and the touch taps work the same everywhere.
    const forward = ({ detail: { doc, index } }) => {
        const frame = doc.defaultView?.frameElement;
        let down = null;

        // The frame lives in foliate's shadow DOM and has no name of its own.
        frame && (frame.title = strings.bookText ?? 'Book text');

        doc.addEventListener('keydown', (event) => {
            const copy = new KeyboardEvent('keydown', { key: event.key, code: event.code, shiftKey: event.shiftKey, ctrlKey: event.ctrlKey, altKey: event.altKey, metaKey: event.metaKey, bubbles: true, cancelable: true });

            document.body.dispatchEvent(copy) || event.preventDefault();
        });

        doc.addEventListener('pointermove', (event) => emit('reader:activity', { pointerType: event.pointerType }));

        doc.addEventListener('pointerdown', (event) => {
            down = { x: event.clientX, y: event.clientY, type: event.pointerType };
            emit('reader:activity', { pointerType: event.pointerType });
        });

        doc.addEventListener('pointerup', (event) => {
            const moved = down === null || Math.hypot(event.clientX - down.x, event.clientY - down.y) > 10;

            // Held back a moment: a tap on a highlight opens it (foliate's click comes after this) instead of turning the page, and a tap that ends a
            // selection only selects.
            if (event.pointerType === 'touch' && !moved && !event.target.closest?.('a[href]') && frame) {
                const x = (event.clientX + frame.getBoundingClientRect().left) / window.innerWidth;

                clearTimeout(pendingTap);
                pendingTap = setTimeout(() => doc.getSelection()?.isCollapsed !== false && emit('reader:tap', { x }), 0);
            }

            down = null;
        });

        let selecting = null;

        doc.addEventListener('selectionchange', () => {
            clearTimeout(selecting);
            selecting = setTimeout(() => selected(doc, index, frame), 250);
        });
    };

    // What the reader selected, and where on the screen, so the page can offer Highlight and Note beside it; null once nothing is.
    const selected = (doc, index, frame) => {
        const selection = doc.getSelection();
        const text = selection?.toString().replace(/\s+/g, ' ').trim() ?? '';

        if (!view || !selection || selection.isCollapsed || selection.rangeCount === 0 || text === '') {
            emit('reader:selection', null);

            return;
        }

        const range = selection.getRangeAt(0);
        const rects = [...range.getClientRects()].filter((rect) => rect.width > 0);
        const first = rects[0] ?? range.getBoundingClientRect();
        const last = rects.at(-1) ?? first;
        const box = frame?.getBoundingClientRect() ?? { left: 0, top: 0 };

        emit('reader:selection', {
            cfi: view.getCFI(index, range),
            text: text.slice(0, 2000),
            top: box.top + first.top,
            bottom: box.top + last.bottom,
            left: box.left + Math.min(first.left, last.left),
            right: box.left + Math.max(first.right, last.right),
        });
    };

    const unselect = () => {
        for (const { doc } of view?.renderer?.getContents?.() ?? []) {
            doc?.getSelection()?.removeAllRanges();
        }
    };

    // The section a CFI is in, or null for one this book can't place.
    const sectionOf = (cfi) => {
        try {
            return view.resolveCFI(cfi)?.index ?? null;
        } catch {
            return null;
        }
    };

    // A highlight whose place this file no longer has (the file was fetched again since) is left undrawn, not an error on every page.
    const annotate = (value, remove = false) => view?.addAnnotation({ value }, remove)?.catch?.(() => {});

    // Highlights are drawn in the sections on screen; foliate asks again (`create-overlay`) as each new section is laid out.
    const drawMarks = () => {
        if (!view) {
            return;
        }

        for (const value of drawn) {
            annotate(value, true);
        }

        drawn = marks.filter((mark) => mark.kind === 'highlight' && CFI.isCFI.test(mark.cfi)).map((mark) => mark.cfi);

        for (const value of drawn) {
            annotate(value);
        }

        pageMarks();
    };

    // The page as a bookmark would keep it (its first place and words), and the bookmark already on it, if any.
    const pageMarks = () => {
        if (!page?.cfi) {
            return;
        }

        let bookmark = null;

        try {
            const start = CFI.collapse(page.cfi);
            const end = CFI.collapse(page.cfi, true);

            bookmark = marks.find((mark) => mark.kind === 'bookmark' && CFI.isCFI.test(mark.cfi) && CFI.compare(mark.cfi, start) >= 0 && CFI.compare(mark.cfi, end) <= 0)?.id ?? null;

            emit('reader:page', { cfi: start, excerpt: page.excerpt, bookmark });
        } catch {
            emit('reader:page', { cfi: null, excerpt: '', bookmark: null });
        }
    };

    async function search(query) {
        const token = ++searching;
        let count = 0;

        view?.clearSearch();

        if (!view || query === '') {
            emit('reader:search-done', { capped: false });

            return;
        }

        try {
            for await (const result of view.search({ query })) {
                if (token !== searching) {
                    return;
                }

                if (result === 'done') {
                    break;
                }

                if (typeof result.progress === 'number') {
                    emit('reader:search-progress', { progress: result.progress });
                }

                if (Array.isArray(result.subitems)) {
                    const items = result.subitems.slice(0, SEARCH_LIMIT - count).map(({ cfi, excerpt }) => ({ cfi, pre: String(excerpt?.pre ?? ''), match: String(excerpt?.match ?? ''), post: String(excerpt?.post ?? '') }));

                    count += items.length;
                    emit('reader:search-results', { label: String(result.label ?? '').trim(), items });

                    if (count >= SEARCH_LIMIT) {
                        emit('reader:search-done', { capped: true });

                        return;
                    }
                }
            }

            token === searching && emit('reader:search-done', { capped: false });
        } catch {
            token === searching && emit('reader:search-done', { capped: false, failed: true });
        }
    }

    const stream = signedStream(container);

    async function place() {
        if (resume?.cfi && CFI.isCFI.test(resume.cfi)) {
            let usable = false;

            try {
                const target = view.resolveCFI(resume.cfi);

                usable = Number.isInteger(target?.index) && target.index >= 0 && target.index < view.book.sections.length;
            } catch {
                usable = false;
            }

            if (usable) {
                return view.init({ lastLocation: resume.cfi });
            }
        }

        // The saved fraction is where a page starts: a hair after it, so rounding never opens the page before.
        const fraction = typeof resume?.fraction === 'number' ? resume.fraction : resumePercent / 100;

        if (fraction > 0) {
            return view.goToFraction(Math.min(1, Math.max(0, fraction + 0.0002)));
        }

        return view.init({});
    }

    async function open(fresh = false) {
        const token = ++opened;

        close();
        initial = true;

        try {
            fresh && (await stream.refresh());

            const response = await fetch(await stream.current(), { credentials: 'same-origin' });

            if (response.status === 403 || response.status === 404) {
                throw new Unavailable();
            }

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            // foliate picks its parser from the bytes (EPUB, MOBI) or the name and type (FB2), so the file is named for its stored format (Task 7.1).
            const [name, type] = FILES[container.dataset.format] ?? FILES.epub;
            const file = new File([await response.blob()], name, { type });

            if (token !== opened) {
                return;
            }

            view = document.createElement('foliate-view');
            view.style.cssText = 'display: block; width: 100%; height: 100%;';
            container.append(view);

            await view.open(file);

            // foliate points `src` into the book but leaves `srcset` relative to it (its own TODO), and the browser prefers `srcset`, so the image
            // breaks (every Standard Ebooks title page) and stays broken. Each chapter drops `srcset` before it is built, so its images use `src`.
            // ponytail: a regex over the chapter's markup; it would also strip a literal ` srcset="…"` written in the text, which no book does.
            view.book.transformTarget?.addEventListener('data', ({ detail }) => {
                if (/html/.test(detail.type)) {
                    detail.data = Promise.resolve(detail.data).then((markup) => String(markup).replace(/\s+srcset\s*=\s*("[^"]*"|'[^']*')/gi, ''));
                }
            });

            flat = flatten(view.book.toc);
            view.addEventListener('relocate', relocated);
            view.addEventListener('load', forward);
            view.addEventListener('external-link', external);
            view.addEventListener('draw-annotation', ({ detail }) => detail.draw(Overlayer.highlight, { color: cssColor(['--color-reader-highlight', '#e3b341']) }));
            view.addEventListener('create-overlay', ({ detail }) => drawn.filter((value) => sectionOf(value) === detail.index).forEach((value) => annotate(value)));
            view.addEventListener('show-annotation', ({ detail }) => {
                clearTimeout(pendingTap);
                emit('reader:mark-open', { cfi: detail.value });
            });
            layout();

            // Ready first: the chapters and the keys work from the moment the first page is up. `initial` marks the moves made by opening at the saved place.
            emit('reader:ready', { format: 'epub', toc: flat, total: flat.length, direction: view.book.dir === 'rtl' ? 'rtl' : 'ltr' });

            await place();

            initial = false;
        } catch (error) {
            if (token !== opened) {
                return;
            }

            close();
            emit('reader:error', { kind: error instanceof Unavailable ? 'unavailable' : error instanceof TypeError || error instanceof NetworkError ? 'network' : 'corrupt' });
        }
    }

    function close() {
        try {
            view?.close();
        } catch {
            // Already closed.
        }

        view?.remove();
        view = null;
        drawn = [];
        page = null;
    }

    const handlers = {
        'reader:next': () => view?.next(),
        'reader:prev': () => view?.prev(),
        'reader:goto': ({ detail }) => {
            if (typeof detail?.cfi === 'string' && CFI.isCFI.test(detail.cfi)) {
                view?.goTo(detail.cfi);
            } else if (detail?.href) {
                view?.goTo(detail.href);
            } else if (typeof detail?.percent === 'number') {
                view?.goToFraction(Math.min(1, Math.max(0, detail.percent / 100)));
            }
        },
        'reader:settings': ({ detail }) => {
            current = { ...current, ...detail };
            layout();
        },
        'reader:retry': () => open(true),
        'reader:marks': ({ detail }) => {
            marks = Array.isArray(detail?.marks) ? detail.marks : [];
            drawMarks();
        },
        'reader:unselect': () => unselect(),
        'reader:search': ({ detail }) => search(String(detail?.query ?? '').trim()),
    };

    for (const [name, handler] of Object.entries(handlers)) {
        window.addEventListener(name, handler);
    }

    wide.addEventListener('change', layout);

    open();

    return () => {
        opened++;
        searching++;
        clearTimeout(pendingTap);
        close();
        wide.removeEventListener('change', layout);

        for (const [name, handler] of Object.entries(handlers)) {
            window.removeEventListener(name, handler);
        }
    };
}
