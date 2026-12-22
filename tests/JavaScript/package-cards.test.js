import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const css = readFileSync(new URL('../../resources/css/packages.css', import.meta.url), 'utf8');

test('package grid has one column by default and more as its container widens', () => {
    assert.match(css, /\.trip-card-grid\.package-grid \{ grid-template-columns: minmax\(0, 1fr\);/);
    for (const [width, columns] of [[36, 2], [56, 3], [68, 4]]) {
        assert.ok(css.includes(`@container (min-width: ${width}rem) { .trip-card-grid.package-grid { grid-template-columns: repeat(${columns}, minmax(0, 1fr)); } }`));
    }
});

test('package card photos reserve their space and titles are clamped', () => {
    assert.match(css, /\.package-card \.trip-card__media \{[^}]*aspect-ratio/);
    assert.match(css, /\.package-card \.trip-card__title \{[^}]*line-clamp: 2/);
});
