/** Photo viewer, "expand all" and tabs for trek and package pages. */
export function initializeDetailPage() {
    document.querySelectorAll('[data-gallery]').forEach(initializeGallery);
    document.querySelectorAll('[data-accordion]').forEach(initializeAccordion);
    document.querySelectorAll('[data-tabs]').forEach(initializeTabs);
    if (document.querySelector('.detail-page')) trackHeaderHeight();
}

const smooth = () => (window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');

function initializeGallery(gallery) {
    const dialog = gallery.querySelector('dialog');
    const track = dialog.querySelector('.viewer-track');
    const count = dialog.querySelector('[data-viewer-count]');
    const thumbs = [...dialog.querySelectorAll('[data-viewer-go]')];
    const total = track.children.length;
    let index = 0;
    let trigger = null;

    const mark = value => {
        index = value;
        count.textContent = `${index + 1} / ${total}`;
        thumbs.forEach((thumb, i) => thumb.toggleAttribute('aria-current', i === index));
        // Scroll the strip itself: scrollIntoView would cancel the photo's own smooth scroll.
        const strip = thumbs[index]?.parentElement;
        if (strip) strip.scrollLeft = thumbs[index].offsetLeft - strip.offsetLeft - (strip.clientWidth - thumbs[index].offsetWidth) / 2;
    };
    const show = (value, behavior = smooth()) => {
        const next = (value + total) % total;
        track.scrollTo({ left: next * track.clientWidth, behavior });
        mark(next);
    };

    gallery.addEventListener('click', event => {
        const opener = event.target.closest('[data-gallery-open]');
        if (opener) {
            if (event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            trigger = opener;
            dialog.showModal();
            show(Number(opener.dataset.galleryOpen), 'instant');
            return;
        }
        const step = event.target.closest('[data-viewer-step]');
        if (step) show(index + Number(step.dataset.viewerStep));
        const thumb = event.target.closest('[data-viewer-go]');
        if (thumb) show(Number(thumb.dataset.viewerGo));
        // The backdrop, for browsers without closedby="any".
        if (event.target.closest('[data-viewer-close]') || event.target === dialog) dialog.close();
    });
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        show(index + (event.key === 'ArrowLeft' ? -1 : 1));
    });
    let settle;
    track.addEventListener('scroll', () => {
        clearTimeout(settle);
        settle = setTimeout(() => {
            if (dialog.open && track.clientWidth) mark(Math.round(track.scrollLeft / track.clientWidth));
        }, 120);
    });
    dialog.addEventListener('close', () => trigger?.focus());

    // A photo that cannot load leaves its placeholder instead of a broken image.
    gallery.querySelectorAll('img').forEach(image => {
        const fail = () => image.parentElement.classList.add('is-broken');
        image.addEventListener('error', fail);
        if (image.complete && image.src && image.naturalWidth === 0 && image.loading !== 'lazy') fail();
    });
}

function initializeAccordion(section) {
    const button = section.querySelector('[data-expand-all]');
    if (!button) return;
    const items = [...section.querySelectorAll('details')];
    const sync = () => {
        const all = items.every(item => item.open);
        button.setAttribute('aria-expanded', String(all));
        button.textContent = all ? 'Collapse all' : 'Expand all';
    };
    button.addEventListener('click', () => {
        const open = !items.every(item => item.open);
        items.forEach(item => { item.open = open; });
        sync();
    });
    items.forEach(item => item.addEventListener('toggle', sync));
}

/** The side columns stick below the site header, whose height depends on the layout and width. */
function trackHeaderHeight() {
    const header = document.querySelector('.workspace-header-shell, .site-navbar');
    const update = () => document.documentElement.style.setProperty('--sticky-top', `${header?.offsetHeight ?? 0}px`);
    window.addEventListener('resize', update);
    update();
}

function initializeTabs(list) {
    const tabs = [...list.querySelectorAll('[role=tab]')];
    const panel = tab => document.getElementById(tab.dataset.tab);
    const seen = new Set();

    const select = (tab, { fit = true } = {}) => {
        for (const other of tabs) {
            const active = other === tab;
            other.setAttribute('aria-selected', String(active));
            other.tabIndex = active ? 0 : -1;
            if (active) panel(other).removeAttribute('hidden');
            else panel(other).setAttribute('hidden', 'until-found');
        }
        list.scrollLeft = tab.offsetLeft - list.offsetLeft - (list.clientWidth - tab.offsetWidth) / 2;
        // A map drawn while hidden has no size, so frame the route the first time it shows.
        if (fit && !seen.has(tab)) setTimeout(() => panel(tab).querySelector('[data-map-fit]')?.click(), 200);
        seen.add(tab);
    };

    list.addEventListener('click', event => {
        const tab = event.target.closest('[role=tab]');
        if (tab) select(tab);
    });
    list.addEventListener('keydown', event => {
        const index = tabs.indexOf(event.target);
        const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 }[event.key];
        if (index < 0 || next === undefined) return;
        event.preventDefault();
        const tab = tabs[(next + tabs.length) % tabs.length];
        select(tab);
        tab.focus();
    });
    tabs.forEach(tab => panel(tab).addEventListener('beforematch', () => select(tab)));

    // "Show on map" works from the itinerary too: open the map first, then let the map handle the click.
    document.addEventListener('click', event => {
        const stage = event.target.closest?.('[data-trek-stage]');
        const mapTab = tabs.find(tab => tab.dataset.tab === 'map');
        if (!stage || !mapTab || !panel(mapTab).hasAttribute('hidden')) return;
        event.stopPropagation();
        select(mapTab, { fit: false });
        setTimeout(() => stage.click(), 200);
    }, { capture: true });

    const linked = tabs.find(tab => `#${tab.dataset.tab}` === window.location.hash);
    if (linked) select(linked);
}
