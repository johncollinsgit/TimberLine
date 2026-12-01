// Inputs and results use dollars and percentages. Calculations keep cash in integer cents.
const roles = new Set(['income', 'profit', 'tax', 'owners', 'opex', 'payroll', 'debt', 'events', 'savings', 'other']);
const methods = new Set(['minimum', 'avalanche', 'snowball']);
const cents = n => Math.round((n + Math.sign(n) * Number.EPSILON) * 100);
const dollars = n => n / 100;
const sum = numbers => numbers.reduce((total, n) => total + n, 0);
const record = value => value !== null && typeof value === 'object' && !Array.isArray(value);
const finiteAmount = n => typeof n === 'number' && Number.isFinite(n) && Math.abs(n) <= 1e9;
// Decimal inputs come from JSON; comparing their reconstituted cents allows valid binary float representations.
const money = n => finiteAmount(n) && dollars(cents(n)) === n;
const amount = n => money(n) && n >= 0;
const pct = n => amount(n) && n <= 100 && Math.abs(n * 100 - Math.round(n * 100)) < 1e-7;
const validId = id => typeof id === 'string' && /^[a-zA-Z0-9_-]{1,64}$/.test(id) && !['__proto__', 'constructor', 'prototype'].includes(id);
const validMonth = value => typeof value === 'string' && /^\d{4}-(0[1-9]|1[0-2])$/.test(value);
const monthNumber = value => Number(value.slice(0, 4)) * 12 + Number(value.slice(5));
const isProtected = a => a.role === 'profit' || a.protected === true;
const mapped = (accounts, getValue) => Object.fromEntries(accounts.map((a, i) => [a.id, getValue(a, i)]));
const dollarMap = values => Object.fromEntries(Object.entries(values).map(([key, v]) => [key, dollars(v)]));

export function forecastCogs(input, month) {
    const atRate = rate => Math.floor((cents(month.receipts) * cents(rate) + 5000) / 10000);
    const cash = input.cashCogsRate == null ? cents(month.cogs ?? 0)
        : Math.max(0, atRate(input.cashCogsRate) - cents(month.cogsPaid ?? 0));
    const booked = input.bookCogsRate == null ? (month.bookCogs ?? null) : dollars(atRate(input.bookCogsRate));
    return {cash: dollars(cash), booked};
}

export function validateForecast(input) {
    if (!record(input) || !Array.isArray(input.accounts) || !input.accounts.length || !Array.isArray(input.months) || !input.months.length) {
        return ['Add accounts and at least one forecast month.'];
    }
    const errors = [];
    const {accounts, months, distribution, debts = []} = input;
    if ([input.cashCogsRate, input.bookCogsRate].some(rate => rate != null && !pct(rate))) {
        errors.push('COGS rates must be between 0% and 100%, with up to two decimal places.');
    }
    if (input.cashCogsRate > 0 && !accounts.some(a => a?.role === 'opex')) errors.push('Cash COGS needs an operating account.');
    if (accounts.length > 50 || months.length > 120) errors.push('Use up to 50 accounts and 120 months.');
    if (accounts.some(a => !record(a) || !validId(a.id) || !roles.has(a.role))) return ['Every account needs a valid ID and role.'];
    const ids = new Set(accounts.map(a => a.id));
    if (ids.size !== accounts.length) errors.push('Account IDs must be unique.');
    for (const role of ['income', 'savings', 'opex', 'debt']) {
        const n = accounts.filter(a => a.role === role).length;
        if ((role === 'income' && n !== 1) || n > 1) errors.push('Use one ' + role + ' account for its forecast rule.');
    }
    if (accounts.some(a => !money(a.opening) || !amount(a.floor ?? 0) || !pct(a.allocation))) {
        errors.push('Check each opening balance, reserve floor and allocation percentage.');
    }
    const income = accounts.find(a => a.role === 'income');
    if (income && income.allocation !== 0) errors.push('Income is the source, so its allocation must be 0%.');
    if (sum(accounts.map(a => cents(a.allocation))) !== 10000) errors.push('Account allocations must add up to 100%.');
    for (const [index, m] of months.entries()) {
        if (!record(m) || !validMonth(m.month)) { errors.push('Every forecast month needs a valid YYYY-MM date.'); break; }
        if (index && monthNumber(m.month) !== monthNumber(months[index - 1].month) + 1) errors.push('Forecast months must be consecutive and in date order.');
        if (!amount(m.receipts) || !amount(m.alreadyReceived ?? 0) || (m.alreadyReceived ?? 0) > m.receipts || (index && m.alreadyReceived)) {
            errors.push('Already-received cash may only offset receipts in the first month, up to that month’s receipts.');
        }
        if (!amount(m.cogsPaid ?? 0) || (index && m.cogsPaid) || (m.bookCogs != null && !amount(m.bookCogs))) {
            errors.push('Check booked COGS and any first-month materials already paid.');
        }
        if (!amount(m.cogs ?? 0) || ((m.cogs ?? 0) > 0 && !accounts.some(a => a.role === 'opex'))) errors.push('Cash COGS needs an operating account and a nonnegative amount.');
        if (!record(m.spending ?? {}) || Object.entries(m.spending ?? {}).some(([id, v]) => !ids.has(id) || !amount(v) || (id === income?.id && v > 0))) {
            errors.push('Planned spending must use destination accounts and nonnegative amounts.');
        }
    }
    if (!Array.isArray(debts) || debts.length > 50 || debts.some(d => !record(d) || !validId(d.id) || !amount(d.balance)
        || (d.apr != null && (!finiteAmount(d.apr) || d.apr < 0 || d.apr > 1000)) || (d.minimum != null && !amount(d.minimum)))) {
        errors.push('Check debt IDs, opening balances, APRs and monthly minimums.');
    } else {
        if (new Set(debts.map(d => d.id)).size !== debts.length) errors.push('Debt IDs must be unique.');
        if (debts.length && !accounts.some(a => a.role === 'debt')) errors.push('Add a debt-service account to model debt payments.');
    }
    if (!methods.has(input.strategy ?? 'minimum') || !amount(input.extraDebtPayment ?? 0)) errors.push('Choose a supported debt method and a nonnegative extra payment.');
    if (distribution?.enabled) {
        if (!accounts.some(a => a.role === 'savings') || !Number.isInteger(distribution.month) || distribution.month < 1 || distribution.month > 12) {
            errors.push('Annual distributions need a savings account and a month from 1 to 12.');
        }
        const recipients = accounts.filter(a => !['savings', 'income'].includes(a.role));
        const explicit = distribution.weights != null;
        const weights = explicit ? distribution.weights : mapped(recipients, a => a.allocation);
        if (!record(weights) || Object.entries(weights).some(([id, w]) => !recipients.some(a => a.id === id) || !pct(w))
            || (explicit && sum(Object.values(weights).map(cents)) !== 10000) || !Object.values(weights).some(w => w > 0)) {
            errors.push('Set distribution weights for eligible destination accounts; explicit weights must total 100%.');
        }
        if (!record(distribution.amounts ?? {}) || Object.entries(distribution.amounts ?? {}).some(([m, v]) => !validMonth(m) || !months.some(row => row?.month === m) || Number(m.slice(5)) !== distribution.month || !amount(v))) {
            errors.push('Set annual distribution overrides in their scheduled month.');
        }
    }
    return [...new Set(errors)];
}

// Largest remainder with stable input-order ties. BigInt keeps the cent ordering exact on large balances.
function split(amountCents, weights) {
    const total = sum(weights);
    if (!amountCents || !total) return weights.map(() => 0);
    const denominator = BigInt(total);
    const entries = weights.map((w, index) => {
        const numerator = BigInt(amountCents) * BigInt(w);
        return {index, share: Number(numerator / denominator), remainder: Number(numerator % denominator)};
    });
    const shares = entries.map(e => e.share);
    const missing = amountCents - sum(shares);
    entries.sort((a, b) => b.remainder - a.remainder || a.index - b.index);
    for (let i = 0; i < missing; i++) shares[entries[i].index]++;
    return shares;
}

function createDebts(debts) {
    return debts.map(d => ({...d, principal: cents(d.balance), outstandingMinimum: 0, payoffMonth: null}));
}

function payDebts(debts, cash, method, requestedExtra, month) {
    const lines = debts.map(d => {
        let incomplete = d.principal !== 0 && (d.apr == null || d.minimum == null);
        let interest = d.principal === 0 ? 0 : d.apr == null || d.principal == null ? null : Math.round(d.principal * d.apr / 1200);
        if (interest !== null && !Number.isSafeInteger(d.principal + interest)) interest = null;
        if (d.principal !== null) d.principal = interest === null ? null : d.principal + interest;
        incomplete ||= d.principal === null;
        const cap = d.principal ?? Infinity;
        const due = Math.min(cap, d.outstandingMinimum + cents(d.minimum ?? 0));
        return {debt: d, interest, due, incomplete, minimumPaid: 0, extraPaid: 0};
    });
    const totalDue = sum(lines.map(l => l.due));
    const mandatory = Math.min(totalDue, cash);
    const shares = split(mandatory, lines.map(l => l.due));
    for (const [i, line] of lines.entries()) {
        const d = line.debt;
        line.minimumPaid = shares[i];
        d.outstandingMinimum = line.due - shares[i];
        if (d.principal !== null) d.principal -= shares[i];
        // A missing minimum makes amortization unknowable even when APR is available.
        if (line.incomplete && d.minimum == null) d.principal = null;
    }
    // If a loan's terms are missing, its required cash and position in the payoff order are uncertain.
    const canRank = method !== 'minimum' && lines.every(line => !line.incomplete);
    let extraBudget = canRank ? Math.min(cash - mandatory, requestedExtra) : 0;
    const ranked = lines.filter(l => !l.incomplete && l.debt.principal > 0).sort((a,b) => method === 'snowball'
        ? a.debt.principal - b.debt.principal || b.debt.apr - a.debt.apr
        : b.debt.apr - a.debt.apr || a.debt.principal - b.debt.principal);
    for (const line of ranked) {
        line.extraPaid = Math.min(extraBudget, line.debt.principal);
        line.debt.principal -= line.extraPaid;
        extraBudget -= line.extraPaid;
        if (!extraBudget) break;
    }
    for (const {debt} of lines) {
        if (debt.principal === 0 && debt.balance > 0) debt.payoffMonth ??= month;
    }
    return lines;
}

export function projectForecast(input) {
    const errors = validateForecast(input);
    if (errors.length) return {errors, warnings: [], months: [], summary: null};
    const {accounts, distribution} = input;
    const balances = mapped(accounts, a => cents(a.opening));
    const arrears = mapped(accounts, () => 0);
    const firstGaps = mapped(accounts, () => null);
    const floor = a => cents(a.floor ?? 0);
    const income = accounts.find(a => a.role === 'income');
    const destinations = accounts.filter(a => a.role !== 'income');
    const savings = accounts.find(a => a.role === 'savings');
    const debtAccount = accounts.find(a => a.role === 'debt');
    const debts = createDebts(input.debts ?? []);
    const incomplete = debts.filter(d => d.principal > 0 && (d.apr == null || d.minimum == null));
    const warnings = incomplete.map(d => 'Missing APR or minimum for ' + (d.name || d.id) + '; projected payoff is unknown and optional extra payments are held.');
    const months = [];
    let totalReceipts = 0, totalInterest = 0, totalDebtPaid = 0, totalSwept = 0;
    let unknownInterest = incomplete.length > 0;
    let firstShortfall = null, peakGap = 0, minimumCash = Infinity;
    for (const m of input.months) {
        const costs = forecastCogs(input, m);
        const ledger = mapped(accounts, a => ({opening: balances[a.id], receiptsIn: 0, sweepOut: 0, allocation: 0, transferIn: 0, transferOut: 0, required: 0, extraTarget: 0, spent: 0, gap: 0}));
        // The annual split uses the prior closing Savings, before the current month's receipts.
        if (distribution?.enabled && Number(m.month.slice(5)) === distribution.month) {
            const recipients = destinations.filter(a => a !== savings);
            const available = Math.max(0, balances[savings.id] - floor(savings));
            const amount = Math.min(available, cents(distribution.amounts?.[m.month] ?? dollars(available)));
            const shares = split(amount, recipients.map(a => cents(distribution.weights ? distribution.weights[a.id] ?? 0 : a.allocation)));
            ledger[savings.id].transferOut = amount;
            balances[savings.id] -= amount;
            recipients.forEach((a,i) => { ledger[a.id].transferIn = shares[i]; balances[a.id] += shares[i]; });
        }
        const received = cents(m.receipts) - cents(m.alreadyReceived ?? 0);
        totalReceipts += received;
        balances[income.id] += received;
        const swept = Math.max(0, balances[income.id] - floor(income));
        totalSwept += swept;
        ledger[income.id].receiptsIn = received;
        ledger[income.id].sweepOut = swept;
        balances[income.id] -= swept;
        const allocations = split(swept, destinations.map(a => cents(a.allocation)));
        let lines = [];
        for (const [i,a] of destinations.entries()) {
            const l = ledger[a.id];
            l.allocation = allocations[i];
            balances[a.id] += allocations[i];
            l.required = cents(m.spending?.[a.id] ?? 0) + (a.role === 'opex' ? cents(costs.cash) : 0);
            const due = l.required + arrears[a.id];
            const available = isProtected(a) ? 0 : Math.max(0, balances[a.id] - floor(a));
            l.spent = Math.min(due, available);
            arrears[a.id] = due - l.spent;
            l.gap = arrears[a.id];
            balances[a.id] -= l.spent;
            if (a === debtAccount) {
                const priorDebtGap = sum(debts.map(d => d.outstandingMinimum));
                lines = payDebts(debts, available - l.spent, input.strategy ?? 'minimum', cents(input.extraDebtPayment ?? 0), m.month);
                const paid = sum(lines.map(d => d.minimumPaid + d.extraPaid));
                l.required += Math.max(0, sum(lines.map(d => d.due)) - priorDebtGap);
                if (input.strategy && input.strategy !== 'minimum' && lines.every(line => !line.incomplete)) {
                    const eligible = sum(lines.map(line => Math.max(0, line.debt.principal - line.debt.outstandingMinimum + line.extraPaid)));
                    l.extraTarget = Math.min(cents(input.extraDebtPayment ?? 0), eligible);
                }
                l.spent += paid;
                l.gap += sum(debts.map(d => d.outstandingMinimum));
                balances[a.id] -= paid;
                totalDebtPaid += paid;
                totalInterest += sum(lines.map(d => d.interest ?? 0));
                unknownInterest ||= lines.some(d => d.interest === null);
            }
            if (l.gap > 0) firstGaps[a.id] ??= m.month;
        }
        const totalGap = sum(Object.values(ledger).map(l => l.gap));
        const totalCash = sum(Object.values(balances));
        minimumCash = Math.min(minimumCash,totalCash);
        peakGap = Math.max(peakGap,totalGap);
        if (totalGap) firstShortfall ??= m.month;
        const outputAccounts = mapped(accounts, a => ({...dollarMap(ledger[a.id]), arrears: dollars(ledger[a.id].gap), ending: dollars(balances[a.id])}));
        const endingDebt = debts.some(d => d.principal === null) ? null : dollars(sum(debts.map(d => d.principal)));
        months.push({month: m.month, receipts: m.receipts, newReceipts: dollars(received), swept: dollars(swept), totalCash: dollars(totalCash),
            totalGap: dollars(totalGap), accounts: outputAccounts, cogs: costs.cash, bookCogs: costs.booked,
            fixedOpex: m.spending?.[accounts.find(a => a.role === 'opex')?.id] ?? 0, endingDebt,
            debts: lines.map(l => ({id: l.debt.id, balance: l.debt.principal === null ? null : dollars(l.debt.principal),
                interest: l.interest === null ? null : dollars(l.interest), minimumPaid: dollars(l.minimumPaid), extraPaid: dollars(l.extraPaid),
                minimumDue: dollars(l.due), unpaid: dollars(l.debt.outstandingMinimum), payoffMonth: l.debt.payoffMonth}))});
    }
    const last = months.at(-1);
    return {errors: [], warnings, months, summary: {endingCash: last.totalCash, totalGap: last.totalGap, peakGap: dollars(peakGap),
        totalReceipts: dollars(totalReceipts), totalSwept: dollars(totalSwept), totalInterest: unknownInterest ? null : dollars(totalInterest),
        totalDebtPaid: dollars(totalDebtPaid), endingDebt: last.endingDebt, firstShortfall, minimumCash: dollars(minimumCash), firstGaps}};
}

// Match ongoing expense budgets to projected inflows. Reserve targets with no explicit spending
// retain their chosen rate. Opening cash and annual transfers fund the runway, not recurring costs.
export function suggestAllocations(input) {
    const base = projectForecast(input);
    if (base.errors.length) return {errors: base.errors, allocations: {}, needs: {}, shortage: null, receipts: 0, cogs: 0, fixedOpex: 0};
    const {accounts} = input;
    const needs = mapped(accounts, a => sum(base.months.map(m => cents(m.accounts[a.id].required) + cents(m.accounts[a.id].extraTarget))));
    const destinations = accounts.filter(a => a.role !== 'income');
    const locked = destinations.filter(a => isProtected(a) || (a.lockAllocation ??
        (['tax', 'owners'].includes(a.role) || (needs[a.id] === 0 && !['opex', 'payroll', 'events', 'debt'].includes(a.role)))));
    const flexible = destinations.filter(a => !locked.includes(a));
    const swept = cents(base.summary.totalSwept);
    const rates = mapped(accounts, a => cents(a.allocation));
    const capacity = 10000 - sum(locked.map(a => rates[a.id]));
    const flexibleCash = Math.floor(swept * capacity / 10000);
    const totalNeed = sum(flexible.map(a => needs[a.id]));
    const shortage = Math.max(0, totalNeed - flexibleCash);
    if (swept && flexible.length && totalNeed) {
        // When demand fits, leave spare capacity in the funds that already have discretionary room.
        const needRates = flexible.map(a => Math.ceil(needs[a.id] * 10000 / swept));
        const needed = sum(needRates);
        const extraWeights = flexible.map((a, i) => Math.max(0, rates[a.id] - needRates[i]));
        const spare = Math.max(0, capacity - needed);
        const plannedRates = needed >= capacity
            ? split(capacity, flexible.map(a => needs[a.id]))
            : split(spare, sum(extraWeights) ? extraWeights : flexible.map(a => rates[a.id]));
        if (needed < capacity && !sum(plannedRates) && spare) plannedRates[0] = spare;
        flexible.forEach((a, i) => { rates[a.id] = needed >= capacity ? plannedRates[i] : needRates[i] + plannedRates[i]; });
    }
    // A protected account with planned withdrawals cannot service those bills, regardless of the rate.
    const lockedShortage = sum(locked.map(a => isProtected(a) ? needs[a.id] :
        Math.max(0, needs[a.id] - Math.round(swept * rates[a.id] / 10000))));
    const allocations = dollarMap(rates);
    const preview = projectForecast({...input, accounts: accounts.map(a => ({...a, allocation: allocations[a.id]}))});
    return {errors: [], allocations, needs: dollarMap(needs), shortage: dollars(shortage + lockedShortage),
        receipts: dollars(swept), cogs: dollars(sum(base.months.map(m => cents(m.cogs)))),
        fixedOpex: dollars(sum(base.months.map(m => cents(m.fixedOpex)))),
        firstShortfall: preview.summary.firstShortfall, peakGap: preview.summary.peakGap};
}
