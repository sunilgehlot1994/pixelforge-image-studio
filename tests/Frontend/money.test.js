import test from 'node:test';
import assert from 'node:assert/strict';
import { formatDecimal, formatUsd } from '../../resources/js/money.js';

test('removes only trailing fractional zeros', () => {
    assert.equal(formatUsd('19.60315000000'), '$19.60315');
    assert.equal(formatUsd('10.00000000000'), '$10');
    assert.equal(formatUsd('100'), '$100');
    assert.equal(formatUsd('0.00000000125'), '$0.00000000125');
    assert.equal(formatUsd('-2.5000'), '$-2.5');
});

test('handles zero and missing amounts', () => {
    assert.equal(formatUsd('0.00000000000'), '$0');
    assert.equal(formatUsd(0), '$0');
    assert.equal(formatUsd(null), '—');
    assert.equal(formatDecimal(undefined), '—');
});
