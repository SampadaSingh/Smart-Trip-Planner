import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initializeConfirmForms } from '../../resources/js/admin-confirm.js';

function form(message) {
    const listeners = [];
    return {
        dataset: { confirm: message },
        addEventListener: (type, callback) => listeners.push([type, callback]),
        submit() {
            const event = { prevented: false, preventDefault() { this.prevented = true; } };
            listeners.filter(([type]) => type === 'submit').forEach(([, callback]) => callback(event));
            return event;
        },
        listeners,
    };
}

test('confirmed admin actions submit and cancelled ones are blocked', () => {
    const run = form('Run the quality audit now?');
    const asked = [];
    let answer = false;
    const root = { querySelectorAll: (selector) => { assert.equal(selector, 'form[data-confirm]'); return [run]; } };
    initializeConfirmForms(root, (message) => { asked.push(message); return answer; });

    assert.equal(run.submit().prevented, true);
    answer = true;
    assert.equal(run.submit().prevented, false);
    assert.deepEqual(asked, ['Run the quality audit now?', 'Run the quality audit now?']);
});

test('reinitialization does not bind a second confirmation handler', () => {
    const scan = form('Scan for duplicates?');
    const root = { querySelectorAll: () => [scan] };
    initializeConfirmForms(root, () => true);
    initializeConfirmForms(root, () => true);
    assert.equal(scan.listeners.length, 1);
});
