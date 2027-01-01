import test from 'node:test';
import assert from 'node:assert/strict';
import { initializePhotos } from '../../resources/js/photos.js';

test('a refused photo is hidden, asked for again a few times and shown once it loads', () => {
    const classes = new Set(), listeners = {}, waiting = [];
    let requests = 0;
    const image = { tagName: 'IMG', currentSrc: '', get src() { return 'https://photos.test/a.jpg'; }, set src(value) { requests++; }, classList: { add: name => classes.add(name), remove: name => classes.delete(name) } };
    initializePhotos({ addEventListener: (name, callback) => { listeners[name] = callback; }, querySelectorAll: () => [] }, callback => waiting.push(callback));
    for (let i = 0; i < 6; i++) { listeners.error({ target: image }); waiting.splice(0).forEach(run => run()); }
    assert.equal(requests, 3, 'it stops asking');
    assert.equal(classes.has('photo-pending'), true);
    listeners.load({ target: image });
    assert.equal(classes.has('photo-pending'), false);
});
