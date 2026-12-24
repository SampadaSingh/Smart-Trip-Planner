import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fieldNameFor, partitionErrors } from '../../resources/js/admin-modal.js';

test('Laravel error keys map to bracketed form field names', () => {
    assert.equal(fieldNameFor('name'), 'name');
    assert.equal(fieldNameFor('tags.0.weight'), 'tags[0][weight]');
    assert.equal(fieldNameFor('weekly_hours.3.opens_at'), 'weekly_hours[3][opens_at]');
});

test('validation errors are split into field errors and a form-level summary', () => {
    const fields = new Set(['name', 'latitude']);
    const { matched, unmatched } = partitionErrors({
        name: ['The name field is required.'],
        latitude: ['Coordinates appear outside Nepal.', 'Second message is not repeated.'],
        weekly_hours: ['Supply all seven days.'],
    }, (name) => fields.has(name));

    assert.deepEqual(matched, { name: 'The name field is required.', latitude: 'Coordinates appear outside Nepal.' });
    assert.deepEqual(unmatched, ['Supply all seven days.']);
});

test('an empty or missing error bag produces nothing to show beside fields', () => {
    assert.deepEqual(partitionErrors(undefined, () => true), { matched: {}, unmatched: [] });
});
