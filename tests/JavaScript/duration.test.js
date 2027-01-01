import test from 'node:test';
import assert from 'node:assert/strict';
import { durationText } from '../../resources/js/duration.js';

test('minutes are shown as rounded hours and minutes', () => {
    const shown = [[0, '0 min'], [45.4, '45 min'], [59.6, '1 hr'], [62, '1 hr'], [120, '2 hr'], [375, '6 hr 15 min'], [718, '12 hr'], [811, '13 hr 30 min']];
    for (const [minutes, text] of shown) assert.equal(durationText(minutes), text);
    assert.equal(durationText(811, false), '13 hr 31 min');
});
