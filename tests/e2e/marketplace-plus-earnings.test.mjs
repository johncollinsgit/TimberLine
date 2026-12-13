import test from 'node:test';
import assert from 'node:assert/strict';
import { marketBudget } from '../../resources/js/marketplace-plus-math.js';

const market = { booth: 75, extra: 25, price: 25, cost: 9, sales: 20, hours: 8 };

test('includes show costs once and selling costs on each transaction', () => {
    assert.deepEqual(marketBudget(market), {
        margin: 1600, revenue: 50000, variable: 18000, fixed: 10000,
        net: 22000, hourly: 2750, even: 7,
    });
});

test('exact cents at break-even are enough, a shortfall rounds up to one more order', () => {
    const small = { booth: 0.2, extra: 0.1, price: 0.3, cost: 0.2, sales: 3, hours: 0 };
    assert.equal(marketBudget(small).net, 0);
    assert.equal(marketBudget(small).even, 3);
    assert.equal(marketBudget({ ...small, extra: 0.11 }).even, 4);
    assert.equal(marketBudget({ ...small, extra: 0, booth: 0 }).even, 0);
});

test('a loss, no hours or no sales never produces an infinite target', () => {
    for (const cost of [25, 26]) {
        const loss = marketBudget({ ...market, cost, hours: 0 });
        assert.equal(loss.even, null);
        assert.equal(loss.hourly, null);
        assert.ok(loss.net <= -10000);
    }
    assert.equal(marketBudget({ ...market, sales: 0, hours: 2.5 }).hourly, -4000);
});
