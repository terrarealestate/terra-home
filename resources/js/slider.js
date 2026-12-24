// One-row sliders: [data-slider] wraps a horizontally scrolling [data-slider-track]
// plus optional [data-slider-prev] / [data-slider-next] buttons. Scrolling itself
// is native, so swipe, trackpad and keyboard all work; the buttons move one tile.
//
// Continuous slide: set data-slider-flow="<pixels per second>" on [data-slider].
// The tiles are repeated once so the row loops without a jump. It pauses while a
// tile is hovered, touched or focused and while the slider is off-screen. People who
// prefer reduced motion get the still version (CSS scroll-snap, buttons stop at the ends).
export function initSliders() {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-slider]').forEach((slider) => {
        const track = slider.querySelector('[data-slider-track]');
        const prev = slider.querySelector('[data-slider-prev]');
        const next = slider.querySelector('[data-slider-next]');
        if (!track?.firstElementChild) return;

        const step = () => {
            const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
            return track.firstElementChild.getBoundingClientRect().width + gap;
        };
        const maxScroll = () => track.scrollWidth - track.clientWidth;

        const speed = Number(slider.dataset.sliderFlow);
        if (speed && !reduceMotion && maxScroll() > 1 && 'IntersectionObserver' in window) {
            initFlow({ slider, track, prev, next, step, speed });
            return;
        }

        const update = () => {
            if (prev) prev.disabled = track.scrollLeft <= 1;
            if (next) next.disabled = track.scrollLeft >= maxScroll() - 1;
        };
        prev?.addEventListener('click', () => track.scrollBy({ left: -step() }));
        next?.addEventListener('click', () => track.scrollBy({ left: step() }));
        track.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        update();
    });
}

function initFlow({ slider, track, prev, next, step, speed }) {
    // Repeats are visual only: hidden from screen readers and skipped by Tab.
    const tiles = [...track.children];
    tiles.forEach((tile) => {
        const copy = tile.cloneNode(true);
        copy.setAttribute('aria-hidden', 'true');
        copy.tabIndex = -1;
        track.append(copy);
    });
    track.classList.add('is-flowing'); // turns off scroll-snap and smooth scrolling

    const loop = () => step() * tiles.length; // distance after which the row looks the same again
    const holds = new Set(['offscreen']); // reasons to stay paused: hover, focus, touch, button, offscreen
    let position = 0; // kept here because browsers round scrollLeft to whole pixels
    let last = 0;
    let frame = null;

    const tick = (now) => {
        const seconds = Math.min(now - last, 50) / 1000;
        last = now;
        if (Math.abs(track.scrollLeft - position) > 2) position = track.scrollLeft; // moved by the visitor
        position += speed * seconds;
        if (position >= loop()) position -= loop();
        track.scrollLeft = position;
        frame = requestAnimationFrame(tick);
    };
    const hold = (reason, on) => {
        if (on) holds.add(reason); else holds.delete(reason);
        if (holds.size && frame) {
            cancelAnimationFrame(frame);
            frame = null;
        } else if (!holds.size && !frame) {
            last = performance.now();
            frame = requestAnimationFrame(tick);
        }
    };
    const timers = {};
    const holdFor = (reason, ms) => {
        hold(reason, true);
        clearTimeout(timers[reason]);
        timers[reason] = setTimeout(() => hold(reason, false), ms);
    };

    // Buttons: glide to the next/previous tile edge, then carry on.
    const move = (direction) => {
        const width = step();
        let from = track.scrollLeft;
        if (direction > 0 && from >= loop()) from -= loop();
        if (direction < 0 && from < width * 1.5) from += loop();
        track.scrollLeft = from;
        const tile = direction > 0 ? Math.floor(from / width + 0.3) + 1 : Math.ceil(from / width - 0.3) - 1;
        holdFor('button', 1500);
        track.scrollTo({ left: tile * width, behavior: 'smooth' });
    };
    prev?.addEventListener('click', () => move(-1));
    next?.addEventListener('click', () => move(1));

    // Hover pauses only while the pointer is on a tile, not anywhere in the section.
    // Touch screens fake mouse events after a tap, so only a real mouse counts.
    track.addEventListener('pointerover', (e) => { if (e.pointerType === 'mouse' && e.target !== track) hold('hover', true); });
    track.addEventListener('pointerleave', () => hold('hover', false));
    // Keyboard focus only: a mouse click on prev/next shouldn't pause it.
    slider.addEventListener('focusin', (e) => { if (e.target.matches(':focus-visible')) hold('focus', true); });
    slider.addEventListener('focusout', (e) => { if (!slider.contains(e.relatedTarget)) hold('focus', false); });
    track.addEventListener('touchstart', () => { clearTimeout(timers.touch); hold('touch', true); }, { passive: true });
    ['touchend', 'touchcancel'].forEach((type) => track.addEventListener(type, () => holdFor('touch', 2500), { passive: true }));

    new IntersectionObserver(([entry]) => {
        // Load every photo once the row is on screen, so none slides in blank.
        if (entry.isIntersecting) track.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
        hold('offscreen', !entry.isIntersecting);
    }, { threshold: 0.1 }).observe(track);
}
