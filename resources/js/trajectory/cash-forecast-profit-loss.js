export function expenseDestinations(accounts) {
    return accounts.filter((a) => !a.protected && ['opex', 'payroll', 'events', 'other'].includes(a.role));
}

export function suggestedMappings(report, accounts) {
    const options = expenseDestinations(accounts);
    const suggestions = {};
    for (const month of report.months) {
        for (const line of month.expenses) {
            if (!line.label.startsWith('Expenses / ')) continue;
            const name = line.label.split(' / ').at(-1).trim().toLowerCase();
            let role;
            if (['wages', 'salaries', 'salaries and wages', 'payroll taxes'].includes(name)) role = 'payroll';
            if (
                [
                    'rent',
                    'studio rent',
                    'utilities',
                    'insurance',
                    'office supplies',
                    'software subscriptions',
                ].includes(name)
            )
                role = 'opex';
            const matches = options.filter((account) => account.role === role);
            if (matches.length === 1) suggestions[line.key] = matches[0].id;
        }
    }
    return suggestions;
}

export function importProposal(draft, report, mappings, useIncome, useCogs) {
    const bySeason = new Map(report.months.map((month) => [month.month.slice(5), month]));
    const destinations = new Set(expenseDestinations(draft.accounts).map((a) => a.id));
    return draft.months.slice(0, 12).map((target) => {
        const source = bySeason.get(target.month.slice(5));
        const spending = {};
        const notes = [];
        const row = { month: target.month, source: source?.month, spending, notes };
        if (!source) {
            notes.push('No matching report month');
            return row;
        }
        if (
            useIncome &&
            source.income != null &&
            !target.receipts &&
            !target.alreadyReceived &&
            source.income >= 0
        )
            row.receipts = source.income / 100;
        if (
            useCogs &&
            source.bookCogs != null &&
            draft.bookCogsRate == null &&
            !target.bookCogs &&
            source.bookCogs >= 0
        )
            row.bookCogs = source.bookCogs / 100;
        if (source.incomplete.length) {
            notes.push('Expense detail does not reconcile. Review this month in QuickBooks.');
            return row;
        }
        const sums = new Map();
        for (const line of source.expenses) {
            const id = mappings[line.key];
            if (destinations.has(id)) sums.set(id, (sums.get(id) || 0) + line.cents);
        }
        for (const [id, cents] of sums) {
            if (target.spending[id])
                notes.push('Existing spending kept for ' + draft.accounts.find((a) => a.id === id).name);
            else if (cents < 0)
                notes.push('Net credit excluded for ' + draft.accounts.find((a) => a.id === id).name);
            else spending[id] = cents / 100;
        }
        return row;
    });
}

export function applyImport(draft, rows) {
    const byMonth = new Map(rows.map((row) => [row.month, row]));
    for (const month of draft.months) {
        const row = byMonth.get(month.month);
        if (!row) continue;
        if (row.receipts != null && !month.receipts && !month.alreadyReceived) month.receipts = row.receipts;
        if (row.bookCogs != null && !month.bookCogs && draft.bookCogsRate == null)
            month.bookCogs = row.bookCogs;
        for (const [id, amount] of Object.entries(row.spending)) {
            if (!month.spending[id]) month.spending[id] = amount;
        }
    }
}
