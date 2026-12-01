import assert from 'node:assert/strict';
import test from 'node:test';
import {
    applyImport,
    importProposal,
    suggestedMappings,
} from '../../resources/js/trajectory/cash-forecast-profit-loss.js';

test('one-time import matches seasonality, nets refunds, and preserves existing cash assumptions', () => {
    const draft = {
        accounts: [
            { id: 'ops', role: 'opex' },
            { id: 'profit', role: 'profit', protected: true },
        ],
        months: [
            { month: '2027-01', receipts: 450, spending: {}, cogs: 70 },
            { month: '2027-02', receipts: 0, spending: { ops: 93 }, cogs: 0 },
            { month: '2027-03', spending: {} },
        ],
    };
    const source = {
        month: '2026-01',
        income: 100000,
        bookCogs: 33300,
        incomplete: [],
        expenses: [
            { key: 'rent', cents: 9900 },
            { key: 'refund', cents: -500 },
            { key: 'untouched', cents: 5000 },
        ],
    };
    const report = { months: [{ ...source, month: '2026-02' }, source] };
    const mapping = { rent: 'ops', refund: 'ops', untouched: 'profit' };
    const preview = () => importProposal(draft, report, mapping, true, true);
    assert.equal(preview()[2].source, undefined);
    applyImport(draft, preview());
    assert.deepEqual(draft.months[0], {
        month: '2027-01',
        receipts: 450,
        spending: { ops: 94 },
        cogs: 70,
        bookCogs: 333,
    });
    assert.deepEqual(draft.months[1], {
        month: '2027-02',
        receipts: 1000,
        spending: { ops: 93 },
        cogs: 0,
        bookCogs: 333,
    });
    const saved = structuredClone(draft);
    applyImport(draft, preview());
    assert.deepEqual(draft, saved);
});

test('only unambiguous recurring expenses receive a suggested funding account', () => {
    const labels = [
        'Expenses / Studio rent',
        'Expenses / Wages',
        'OtherExpenses / Rent',
        'Expenses / Processing fees',
    ];
    const report = { months: [{ expenses: labels.map((label, index) => ({ label, key: String(index) })) }] };
    const accounts = [
        { id: 'op', role: 'opex' },
        { id: 'p1', role: 'payroll' },
        { id: 'p2', role: 'payroll' },
    ];
    assert.deepEqual(suggestedMappings(report, accounts), { 0: 'op' });
});
