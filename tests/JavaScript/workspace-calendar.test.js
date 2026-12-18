import test from 'node:test';
import assert from 'node:assert/strict';
import { tripsOnDate } from '../../resources/js/workspace-calendar.js';

test('calendar includes all travel dates and overlapping trips across month boundaries', () => {
    const trips = [
        { title: 'First', start: '2026-12-30', end: '2027-01-02' },
        { title: 'Second', start: '2027-01-02', end: '2027-01-04' },
    ];
    assert.deepEqual(tripsOnDate(trips, '2026-12-30').map(trip => trip.title), ['First']);
    assert.equal(tripsOnDate(trips, '2027-01-02').length, 2);
    assert.deepEqual(tripsOnDate(trips, '2027-01-04').map(trip => trip.title), ['Second']);
    assert.equal(tripsOnDate(trips, '2027-01-05').length, 0);
});
