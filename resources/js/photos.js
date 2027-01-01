const WAITS = [1500, 4000, 9000];

/**
 * Photo servers refuse some requests when a page asks for many at once. A refused photo is asked for again a few
 * times; until it loads it stays hidden, so the plain placeholder shows instead of a broken picture icon.
 */
export function initializePhotos(root = document, wait = setTimeout) {
    const tries = new WeakMap();
    const retry = image => {
        const src = image.currentSrc || image.src;
        if (!/^https?:/.test(src)) return;
        const count = tries.get(image) || 0;
        image.classList.add('photo-pending');
        if (count >= WAITS.length) return;
        tries.set(image, count + 1);
        // A little spread keeps the next round from arriving all at once too.
        wait(() => { if ((image.currentSrc || image.src) === src) image.src = src; }, WAITS[count] + Math.random() * 1500);
    };
    root.addEventListener('error', event => { if (event.target?.tagName === 'IMG') retry(event.target); }, true);
    root.addEventListener('load', event => { if (event.target?.tagName === 'IMG') event.target.classList.remove('photo-pending'); }, true);
    // Photos that failed before this script ran.
    root.querySelectorAll('img').forEach(image => { if (image.src && image.complete && !image.naturalWidth && image.loading !== 'lazy') retry(image); });
}
