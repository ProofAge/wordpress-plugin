// Run with: node --test tests/js/poll-schedule.test.js
const test = require('node:test');
const assert = require('node:assert');
const { proofAgePollSchedule: schedule } = require('../../assets/js/frontend-gate.js');

test('polls fast after the first answer', () => {
    const step = schedule.next(null, 'pending', 1000);
    assert.strictEqual(step.stop, false);
    assert.strictEqual(step.delayMs, schedule.fastIntervalMs);
});

test('slows down after a while without a change', () => {
    const first = schedule.next(null, 'resubmission_requested', 0);
    assert.strictEqual(schedule.next(first.state, 'resubmission_requested', schedule.slowAfterMs - 1).delayMs, schedule.fastIntervalMs);
    assert.strictEqual(schedule.next(first.state, 'resubmission_requested', schedule.slowAfterMs).delayMs, schedule.slowIntervalMs);
});

test('stops at the ceiling without a change', () => {
    const first = schedule.next(null, 'resubmission_requested', 0);
    assert.strictEqual(schedule.next(first.state, 'resubmission_requested', schedule.ceilingMs - 1).stop, false);
    assert.strictEqual(schedule.next(first.state, 'resubmission_requested', schedule.ceilingMs).stop, true);
});

test('a status change restarts the clock', () => {
    const first = schedule.next(null, 'resubmission_requested', 0);
    const at = schedule.ceilingMs - 1000;
    const changed = schedule.next(first.state, 'pending', at);
    assert.strictEqual(changed.stop, false);
    assert.strictEqual(changed.delayMs, schedule.fastIntervalMs);
    assert.strictEqual(schedule.next(changed.state, 'pending', at + schedule.ceilingMs - 1).stop, false);
    assert.strictEqual(schedule.next(changed.state, 'pending', at + schedule.ceilingMs).stop, true);
});
