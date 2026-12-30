import { animate, inView, scroll, stagger } from 'motion';

/**
 * Motion constants: the twins of `--motion-fast`, `--motion-base`, `--motion-slow`, `--skeleton-delay` and the two easings in
 * resources/css/app.css (milliseconds; the spring is JS-only). tests/Unit/MotionTokensTest.php fails when they differ.
 */
export const MOTION = {
    fast: 150,
    base: 250,
    slow: 300,
    skeletonDelay: 300,
    easeOut: [0.2, 0, 0, 1],
    easeInOut: [0.4, 0, 0.2, 1],
    spring: { stiffness: 300, damping: 30 },
};

// Read at call time so a changed OS/browser setting is honoured without a reload.
export const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Motion leaves its final keyframe as inline style, writing it just after the animation resolves (when it animates
// opacity and transform together); drop it a frame later so CSS (e.g. hover transforms) owns the element again.
export const release = (targets) => () => requestAnimationFrame(() => targets.forEach((target) => {
    target.style.removeProperty('opacity');
    target.style.removeProperty('transform');
}));

/**
 * x-motion-reveal: children (or the element itself when it has none) fade in and rise 8px
 * the first time it is scrolled into view, staggered by `data-stagger` ms (default 30). Two things use it, a shelf and the landing's list of
 * places: a page where everything fades up says nothing about any of it.
 */
function reveal(el, _, { cleanup }) {
    if (prefersReducedMotion()) {
        return;
    }

    const targets = el.children.length ? [...el.children] : [el];
    const delay = Number(el.dataset.stagger ?? 30) / 1000;

    targets.forEach((target) => {
        target.style.opacity = '0';
        target.style.transform = 'translateY(8px)';
    });

    const stopObserving = inView(el, () => {
        stopObserving();
        animate(targets, { opacity: 1, y: 0 }, { duration: MOTION.base / 1000, ease: MOTION.easeOut, delay: stagger(delay) })
            .then(release(targets));
    }, { amount: 0.1 });

    cleanup(() => {
        stopObserving();
        release(targets)();
    });
}

/**
 * x-motion-parallax: the element drifts up as its section scrolls away, by the expression's pixels in all (default 24). Only the landing's hero
 * uses it. It moves with `transform`, so nothing around it does.
 */
function parallax(el, { expression }, { evaluate, cleanup }) {
    if (prefersReducedMotion()) {
        return;
    }

    const drift = Number(expression ? evaluate(expression) : 24);
    const move = (progress) => (el.style.transform = `translateY(${-drift * progress}px)`);

    // A function, not an animation: Motion hands a `y` animation the native timeline without its range, so it would start half-way.
    const stop = scroll(move, { target: el.closest('section') ?? el, offset: ['start start', 'end start'] });

    cleanup(() => {
        stop();
        release([el])();
    });
}

/**
 * x-motion-expand: spring scale + fade for previews. Plays on mount, or each time the optional
 * expression turns truthy (e.g. `x-motion-expand="open"` next to `x-show="open"`).
 * Height is not animated (only transform and opacity are).
 */
function expand(el, { expression }, { effect, evaluateLater, cleanup }) {
    if (prefersReducedMotion()) {
        return;
    }

    let controls;
    const play = () => {
        el.style.transformOrigin = 'top center';
        controls?.stop();
        controls = animate(el, { opacity: [0, 1], scale: [0.96, 1] }, { type: 'spring', ...MOTION.spring });
        controls.then(release([el]));
    };

    if (expression) {
        const isOpen = evaluateLater(expression);

        effect(() => isOpen((open) => open && play()));
    } else {
        play();
    }

    cleanup(() => controls?.stop());
}

/**
 * x-motion-crossfade: without an expression it fades the element in on mount; with one it replays whenever the
 * expression changes value and skips the first read, because the element is already on screen (a hero backdrop is the
 * page's largest image, and starting it at opacity 0 would hold back its paint until the script ran).
 */
function crossfade(el, { expression }, { effect, evaluateLater, cleanup }) {
    if (prefersReducedMotion()) {
        return;
    }

    let controls;
    const play = () => {
        controls?.stop();
        controls = animate(el, { opacity: [0, 1] }, { duration: MOTION.slow / 1000, ease: MOTION.easeInOut });
        controls.then(release([el]));
    };

    if (expression) {
        const read = evaluateLater(expression);
        let first = true;

        effect(() => read(() => {
            first ? (first = false) : play();
        }));
    } else {
        play();
    }

    cleanup(() => controls?.stop());
}

/** How far the content of the page being left stands above the next one's, for its fade (the page transition in app.css). */
function pageOffset() {
    const top = () => document.querySelector('[wire\\:transition\\.navigate=""]')?.getBoundingClientRect().top ?? 0;
    let from = 0;

    document.addEventListener('livewire:navigating', () => (from = top()));
    // Livewire scrolls the new page just after this event, and still before the next frame.
    document.addEventListener('livewire:navigated', () => requestAnimationFrame(() => document.documentElement.style.setProperty('--page-offset', `${from - top()}px`)));
}

export default function motionDirectives(Alpine) {
    pageOffset();
    Alpine.directive('motion-reveal', reveal);
    Alpine.directive('motion-parallax', parallax);
    Alpine.directive('motion-expand', expand);
    Alpine.directive('motion-crossfade', crossfade);
}
