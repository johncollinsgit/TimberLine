export const roles = {
    income: 'Income',
    payroll: 'Payroll',
    opex: 'Operating expenses',
    debt: 'Debt service',
    events: 'Events',
    owners: 'Owner pay',
    profit: 'Profit',
    tax: 'Tax',
    savings: 'Savings',
    other: 'Other',
};
let currency = 'USD';
export function setCurrency(value) {
    if (/^[A-Z]{3}$/.test(value || '')) currency = value;
}
export const cash = (number) =>
    number == null ? 'Unknown' : Number(number).toLocaleString('en-US', { style: 'currency', currency });
export const pct = (number) => Number(number || 0).toLocaleString('en-US', { maximumFractionDigits: 3 }) + '%';
export const round = (number) => Math.round((number + Number.EPSILON) * 100) / 100;
export function monthText(ym) {
    if (!/^\d{4}-\d{2}$/.test(ym || '')) return '—';
    return new Date(ym + '-15T12:00:00Z').toLocaleDateString('en-US', {
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
}
export function shiftMonth(ym, offset) {
    const [y, m] = ym.split('-').map(Number);
    const d = new Date(Date.UTC(y, m - 1 + offset, 1));
    return d.toISOString().slice(0, 7);
}
export function thisMonth() {
    const now = new Date();
    return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
}
export const blankMonth = (month) => ({ month, receipts: 0, alreadyReceived: 0, spending: {}, cogs: 0 });
export function newProfile() {
    const accounts = [
        { id: 'income', name: 'Income', role: 'income', allocation: 0 },
        { id: 'profit', name: 'Profit', role: 'profit', allocation: 3 },
        { id: 'tax', name: 'Tax', role: 'tax', allocation: 12 },
        { id: 'owners', name: 'Owner pay', role: 'owners', allocation: 15 },
        { id: 'payroll', name: 'Payroll', role: 'payroll', allocation: 25 },
        { id: 'opex', name: 'Operating expenses', role: 'opex', allocation: 35 },
        { id: 'debt', name: 'Debt service', role: 'debt', allocation: 5 },
        { id: 'savings', name: 'Business savings', role: 'savings', allocation: 5 },
    ].map((a) => ({
        ...a,
        opening: 0,
        floor: 0,
        protected: a.role === 'profit',
        lockAllocation: ['owners', 'tax', 'profit'].includes(a.role),
    }));
    return {
        accounts,
        months: Array.from({ length: 12 }, (_, i) => blankMonth(shiftMonth(thisMonth(), i))),
        debts: [],
        strategy: 'minimum',
        extraDebtPayment: 0,
        distribution: { enabled: false, month: 1 },
    };
}
export function resizedMonths(months, start, count) {
    const existing = new Map(months.map((m) => [m.month, m]));
    return Array.from({ length: count }, (_, i) => {
        const ym = shiftMonth(start, i);
        return existing.get(ym) || blankMonth(ym);
    });
}
export function roleGuess(name) {
    const patterns = {
        tax: /tax/i,
        payroll: /payroll|wages/i,
        debt: /debt|loan/i,
        owners: /owner/i,
        events: /event|booth/i,
        profit: /profit/i,
        savings: /saving/i,
        opex: /operat|opex|expense/i,
        income: /income|receipts/i,
    };
    return Object.keys(patterns).find((key) => patterns[key].test(name)) || 'other';
}
export function applyWhatIf(inputs, changes) {
    const draft = structuredClone(inputs);
    const payroll =
        draft.accounts.find((a) => a.id === changes.payrollId && a.role === 'payroll') ||
        draft.accounts.find((a) => a.role === 'payroll');
    for (const m of draft.months) {
        const booked = Number(m.alreadyReceived || 0);
        m.receipts = round(booked + Math.max(0, m.receipts - booked) * (1 + changes.receipts / 100));
        if (payroll) {
            const once = m.month === (changes.month || draft.months[0].month) ? changes.oneTime || 0 : 0;
            m.spending[payroll.id] = Math.max(0, round((m.spending[payroll.id] || 0) + changes.payroll + once));
        }
    }
    return draft;
}
