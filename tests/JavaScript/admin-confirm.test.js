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

test('asynchronous confirmation blocks the first submit and resubmits once confirmed', async () => {
    const run = form('Retry import #4?');
    let resubmitted = 0;
    run.requestSubmit = () => { resubmitted += 1; };
    const labels = [];
    const root = { querySelectorAll: () => [run] };
    let resolveAnswer;
    initializeConfirmForms(root, (message, options) => { labels.push(options.confirmLabel); return new Promise((resolve) => { resolveAnswer = resolve; }); });

    run.dataset.confirmLabel = 'Retry import';
    assert.equal(run.submit().prevented, true);
    resolveAnswer(true);
    await Promise.resolve();
    assert.equal(resubmitted, 1);
    assert.equal(run.dataset.confirmed, 'true');

    // The confirmed resubmission passes straight through and clears the flag.
    assert.equal(run.submit().prevented, false);
    assert.equal(run.dataset.confirmed, undefined);
    assert.deepEqual(labels, ['Retry import']);
});

test('a declined asynchronous confirmation never resubmits', async () => {
    const scan = form('Scan for duplicates?');
    let resubmitted = 0;
    scan.requestSubmit = () => { resubmitted += 1; };
    initializeConfirmForms({ querySelectorAll: () => [scan] }, () => Promise.resolve(false));
    assert.equal(scan.submit().prevented, true);
    await Promise.resolve();
    await Promise.resolve();
    assert.equal(resubmitted, 0);
});
