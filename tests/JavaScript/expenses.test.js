import { test } from 'node:test';
import assert from 'node:assert/strict';
import { splitPreview } from '../../resources/js/expenses.js';

test('previews an equal split', () => {
    assert.equal(splitPreview('3000', 'NPR', 2, 3), 'NPR 3,000 ÷ 3 people = NPR 1,000 each');
    assert.equal(splitPreview('5', 'USD', 2, 1), 'USD 5 ÷ 1 person = USD 5 each');
});

test('shows the range when a cent is left over', () => {
    assert.equal(splitPreview('10', 'USD', 2, 3), 'USD 10 ÷ 3 people = USD 3.33–3.34 each');
    assert.equal(splitPreview('7', 'JPY', 0, 3), 'JPY 7 ÷ 3 people = JPY 2–3 each');
});

test('stays empty until the form can be split', () => {
    assert.equal(splitPreview('', 'NPR', 2, 3), '');
    assert.equal(splitPreview('10', 'NPR', 2, 0), '');
    assert.equal(splitPreview('0', 'NPR', 2, 2), '');
    assert.equal(splitPreview('1.25', 'JPY', 0, 2), '');
});
