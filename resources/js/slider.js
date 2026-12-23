// One-row sliders: [data-slider] wraps a horizontally scrolling [data-slider-track]
// plus optional [data-slider-prev] / [data-slider-next] buttons. Scrolling itself
// is native (CSS scroll-snap), so swipe, trackpad and keyboard all work; the
// buttons move one tile at a time and are disabled at either end.
//
// Auto-slide: set data-slider-autoplay="<ms>" on [data-slider]. It advances one
// tile per interval and loops back to the start. It pauses while the slider is
// hovered (on a tile), touched or focused, while it is off-screen or the tab is hidden, and
// stays off for people who prefer reduced motion.
export function initSliders() {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-slider]').forEach((slider) => {
        const track = slider.querySelector('[data-slider-track]');
        const prev = slider.querySelector('[data-slider-prev]');
        const next = slider.querySelector('[data-slider-next]');
        if (!track) return;

        const step = () => {
            const tile = track.firstElementChild;
            if (!tile) return track.clientWidth;
            const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
            return tile.getBoundingClientRect().width + gap;
        };
        const maxScroll = () => track.scrollWidth - track.clientWidth;
        const atEnd = () => track.scrollLeft >= maxScroll() - 1;

        const update = () => {
            if (prev) prev.disabled = track.scrollLeft <= 1;
            if (next) next.disabled = atEnd();
        };

        prev?.addEventListener('click', () => { track.scrollBy({ left: -step() }); restart(); });
        next?.addEventListener('click', () => { track.scrollBy({ left: step() }); restart(); });
        track.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        update();

        // ---------- Auto-slide ----------
        const interval = Number(slider.dataset.sliderAutoplay);
        let timer = null;
        const holds = new Set(); // reasons to stay paused: hover, focus, touch, offscreen, hidden

        const advance = () => {
            if (maxScroll() <= 1) return; // everything already fits, nothing to slide
            if (atEnd()) track.scrollTo({ left: 0 });
            else track.scrollBy({ left: step() });
        };
        const stop = () => { clearInterval(timer); timer = null; };
        const start = () => {
            stop();
            if (holds.size === 0) timer = setInterval(advance, interval);
        };
        // After a manual move, wait a full interval before sliding again.
        function restart() { if (timer) start(); }
        const hold = (reason, on) => { on ? holds.add(reason) : holds.delete(reason); start(); };

        if (!interval || reduceMotion) return;

        // Hover pauses only while the pointer is on a tile, not anywhere in the section.
        const tileOf = (el) => {
            while (el && el.parentElement !== track) el = el.parentElement;
            return el;
        };
        track.addEventListener('mouseover', (e) => { if (tileOf(e.target)) hold('hover', true); });
        track.addEventListener('mouseout', (e) => { if (!tileOf(e.relatedTarget)) hold('hover', false); });
        // Keyboard focus only: a mouse click on prev/next shouldn't pause it.
        slider.addEventListener('focusin', (e) => { if (e.target.matches(':focus-visible')) hold('focus', true); });
        slider.addEventListener('focusout', (e) => { if (!slider.contains(e.relatedTarget)) hold('focus', false); });
        track.addEventListener('touchstart', () => hold('touch', true), { passive: true });
        track.addEventListener('touchend', () => setTimeout(() => hold('touch', false), interval), { passive: true });
        document.addEventListener('visibilitychange', () => hold('hidden', document.hidden));

        if ('IntersectionObserver' in window) {
            holds.add('offscreen');
            new IntersectionObserver(([entry]) => hold('offscreen', !entry.isIntersecting), { threshold: 0.3 }).observe(track);
        } else {
            start();
        }
    });
}
