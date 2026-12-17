import React, { useState } from 'react';
import { cash, monthText, resizedMonths, roles, shiftMonth } from './cash-forecast-fields.js';

import { ProfitLossImport } from './cash-forecast-profit-loss.jsx';

export function Numeric({
    label,
    value,
    onChange,
    min = 0,
    max,
    step = '0.01',
    placeholder,
    nullable = false,
}) {
    return (
        <input
            aria-label={label}
            type="number"
            step={step}
            min={min ?? undefined}
            max={max}
            value={value ?? ''}
            placeholder={placeholder}
            onChange={(e) => onChange(e.target.value === '' ? (nullable ? null : 0) : Number(e.target.value))}
        />
    );
}

function HistoricalImport({ draft, edit, api, base }) {
    const [preview, setPreview] = useState(null),
        [error, setError] = useState(''),
        [busy, setBusy] = useState(false);
    const [replace, setReplace] = useState(false),
        [costCategories, setCostCategories] = useState([]);
    const [fixedVerified, setFixedVerified] = useState(false);
    const signature =
        draft.months.map((m) => m.month).join('|') +
        '|' +
        draft.accounts.map((a) => a.sourceAccountId || '').join('|');
    async function load() {
        setBusy(true);
        setError('');
        setPreview(null);
        setCostCategories([]);
        setFixedVerified(false);
        try {
            const result = await api(
                base.replace(/cash-forecasts$/, 'cash-forecast-history') +
                    '?start=' +
                    encodeURIComponent(draft.months[0].month)
            );
            if (!Array.isArray(result.months)) throw Error('No historical records were returned.');
            setPreview({ signature, months: result.months, basis: result.basis });
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    }
    const provenance = preview?.signature === signature ? preview.months : null;
    const categories = [
        ...new Set((provenance || []).flatMap((m) => Object.keys(m.costs_by_category_cents || {}))),
    ].sort();
    const comparable = (provenance || []).filter((m) => m.receipts_cents != null && m.receipts_cents >= 0);
    const historicalReceipts = comparable.reduce((sum, m) => sum + Number(m.receipts_cents), 0);
    const historicalCost = comparable.reduce(
        (sum, m) => sum + costCategories.reduce((n, key) => n + (m.costs_by_category_cents?.[key] || 0), 0),
        0
    );
    const historicalRate =
        historicalReceipts > 0 ? Math.round((10000 * historicalCost) / historicalReceipts) / 100 : null;
    const rateSelected = costCategories.length > 0;
    const canDerive =
        rateSelected &&
        historicalRate != null &&
        historicalRate >= 0 &&
        historicalRate <= 100 &&
        draft.accounts.some((a) => a.role === 'opex');
    const importedMonths = new Set(),
        keptCostRows = [];
    const proposed = [];
    if (provenance) {
        const byMonth = new Map(provenance.map((m) => [m.month, m]));
        draft.months.forEach((m, index) => {
            const source = byMonth.get(shiftMonth(m.month, -12));
            if (!source) return;
            if (source.receipts_cents != null && source.receipts_cents >= 0 && (replace || !m.receipts)) {
                proposed.push({
                    index,
                    month: m.month,
                    source: source.month,
                    label: 'Receipts',
                    amount: source.receipts_cents / 100,
                    partial: source.partial,
                });
            }
            for (const a of draft.accounts) {
                if (a.role === 'income' || !a.sourceAccountId) continue;
                const bank = a.sourceAccountId,
                    cents = source.spending_by_account_cents?.[bank];
                if (cents == null || cents < 0) continue;
                const perCategory = source.spending_by_account_category_cents?.[bank];
                const materials =
                    rateSelected && perCategory
                        ? costCategories.reduce((s, k) => s + (perCategory[k] || 0), 0)
                        : 0;
                if (a.role === 'opex' && !rateSelected && !fixedVerified) continue;
                if (rateSelected && !perCategory) continue;
                if (!replace && Object.hasOwn(m.spending || {}, a.id)) continue;
                if (cents - materials < 0) continue;
                proposed.push({
                    index,
                    month: m.month,
                    source: source.month,
                    id: a.id,
                    label: a.name,
                    amount: (cents - materials) / 100,
                    excluded: materials / 100,
                    partial: source.partial,
                });
                importedMonths.add(m.month + '|' + a.id);
            }
        });
        if (rateSelected) {
            for (const m of draft.months)
                for (const a of draft.accounts) {
                    if (
                        a.role !== 'income' &&
                        m.spending?.[a.id] > 0 &&
                        !importedMonths.has(m.month + '|' + a.id) &&
                        (a.role === 'opex' ||
                            (a.sourceAccountId &&
                                provenance.some((z) =>
                                    costCategories.some(
                                        (k) => z.spending_by_account_category_cents?.[a.sourceAccountId]?.[k]
                                    )
                                )))
                    )
                        keptCostRows.push([m.month, a.id]);
                }
        }
    }
    const canApply =
        (proposed.length > 0 || canDerive) &&
        (!rateSelected || (canDerive && (!keptCostRows.length || fixedVerified)));
    return (
        <section className="cf-inset">
            <div className="cf-line">
                <div>
                    <h3>Use prior-year transactions</h3>
                    <p>
                        Preview receipts and withdrawals for mapped accounts from the same calendar month last
                        year.
                    </p>
                </div>
                <button type="button" className="cf-button" disabled={busy} onClick={load}>
                    {busy ? 'Loading history…' : 'Preview history'}
                </button>
            </div>
            {error && (
                <p role="alert" className="cf-error">
                    {error}
                </p>
            )}
            {provenance && (
                <>
                    {preview.basis && <p>{preview.basis}</p>}
                    {provenance.some(row => Object.keys(row.debt_activity || {}).length > 0) && (
                        <details><summary>Recorded debt payments from cash accounts</summary>
                            <table><thead><tr><th>Month</th><th>Loan payments</th><th>Card payments</th><th>Separate interest charges</th></tr></thead>
                                <tbody>{provenance.map(row => <tr key={row.month}><th>{monthText(row.month)}</th>
                                    {['loan_cash','card_cash','interest'].map(key => <td key={key}>{row.debt_activity?.[key] == null ? '—' : cash(row.debt_activity[key] / 100)}</td>)}</tr>)}</tbody>
                            </table>
                        </details>
                    )}
                    {categories.length > 0 && (
                        <details>
                            <summary>Calculate a historical materials rate</summary>
                            <p>
                                Select the withdrawal categories used for materials purchases. The ratio uses
                                months with observed customer receipts.
                            </p>
                            <div className="cf-categories">
                                {categories.map((k) => (
                                    <label className="cf-check" key={k}>
                                        <input
                                            type="checkbox"
                                            checked={costCategories.includes(k)}
                                            onChange={(e) =>
                                                setCostCategories((x) =>
                                                    e.target.checked ? [...x, k] : x.filter((v) => v !== k)
                                                )
                                            }
                                        />
                                        {k.replaceAll('_', ' ')}
                                    </label>
                                ))}
                            </div>
                            {costCategories.length > 0 && historicalRate != null && (
                                <p>
                                    {cash(historicalCost / 100)} in selected costs ÷{' '}
                                    {cash(historicalReceipts / 100)} in receipts ={' '}
                                    <strong>{historicalRate}%</strong>.{' '}
                                    {comparable.some((m) => m.partial) ? 'Coverage is partial.' : ''}
                                </p>
                            )}
                            {rateSelected && (
                                <p>
                                    Applying this preview sets the materials cash rate and removes the selected
                                    purchase categories from each corresponding imported cash account.
                                </p>
                            )}
                        </details>
                    )}
                    <label className="cf-check">
                        <input
                            type="checkbox"
                            checked={replace}
                            onChange={(e) => {
                                setReplace(e.target.checked);
                                setFixedVerified(false);
                            }}
                        />
                        Include cells that already have an amount
                    </label>
                    {(!rateSelected || keptCostRows.length > 0) && (
                        <label className="cf-check">
                            <input
                                type="checkbox"
                                checked={fixedVerified}
                                onChange={(e) => setFixedVerified(e.target.checked)}
                            />
                            {rateSelected
                                ? 'I verified that existing spending amounts retained by this preview already exclude these materials purchases.'
                                : 'My mapped operating withdrawals exclude materials purchases. Include them as fixed OPEX.'}
                        </label>
                    )}
                    <div className="cf-scroll cf-limit">
                        <table>
                            <thead>
                                <tr>
                                    <th>Forecast</th>
                                    <th>Historical month</th>
                                    <th>Account or receipts</th>
                                    <th>Amount imported</th>
                                    <th>Materials removed</th>
                                    <th>Coverage</th>
                                </tr>
                            </thead>
                            <tbody>
                                {proposed.map((v, j) => (
                                    <tr key={j}>
                                        <td>{monthText(v.month)}</td>
                                        <td>{monthText(v.source)}</td>
                                        <td>{v.label}</td>
                                        <td>{cash(v.amount)}</td>
                                        <td>{v.excluded ? cash(v.excluded) : '—'}</td>
                                        <td>{v.partial ? 'Partial' : 'Available records'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p>
                        {proposed.length
                            ? 'Review partial coverage and adjust imported amounts in the monthly inputs.'
                            : 'No eligible values to import. Map an account or include previously entered amounts.'}
                    </p>
                    <button
                        className="cf-button"
                        disabled={!canApply}
                        onClick={() => {
                            edit((next) => {
                                if (canDerive) next.cashCogsRate = historicalRate;
                                for (const v of proposed) {
                                    if (v.id) next.months[v.index].spending[v.id] = v.amount;
                                    else next.months[v.index].receipts = v.amount;
                                }
                            });
                            setPreview(null);
                        }}
                    >
                        Use {proposed.length} historical amounts{rateSelected ? ' and materials rate' : ''}
                    </button>
                </>
            )}
        </section>
    );
}

function Receipts({ draft, edit, name, setName, api, base, quickbooks }) {
    const first = draft.months[0].month;
    function lengthAndStart(start, count) {
        if (!/^\d{4}-\d{2}$/.test(start) || !Number.isInteger(count) || count < 1 || count > 120) return;
        edit((n) => {
            n.months = resizedMonths(n.months, start, count);
        });
    }
    return (
        <>
            <h2>Receipts and timing</h2>
            <div className="cf-fields">
                <label>
                    Forecast name
                    <input
                        value={name}
                        maxLength="120"
                        onChange={(e) => setName(e.target.value)}
                        placeholder="Operating plan"
                    />
                </label>
                <label>
                    First month
                    <input
                        type="month"
                        value={first}
                        onChange={(e) => lengthAndStart(e.target.value, draft.months.length)}
                    />
                </label>
                <label>
                    Number of months
                    <Numeric
                        label="Number of months"
                        value={draft.months.length}
                        min={1}
                        max={120}
                        step="1"
                        onChange={(v) => lengthAndStart(first, v)}
                    />
                </label>
            </div>
            <label>
                Forecast assumptions
                <textarea
                    value={typeof draft.notes === 'string' ? draft.notes : ''}
                    rows={3}
                    onChange={(e) =>
                        edit((n) => {
                            n.notes = e.target.value;
                        })
                    }
                    placeholder="Source records, timing and coverage"
                />
            </label>
            <ProfitLossImport {...{ draft, edit, api, base }} available={quickbooks} />
            <HistoricalImport draft={draft} edit={edit} api={api} base={base} />
            <p>
                Enter customer deposits after processor fees. Include deposits already in the opening balances
                in the last column.
            </p>
            <div className="cf-scroll cf-limit">
                <table>
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th>Full-month net receipts</th>
                            <th>Already in opening cash</th>
                        </tr>
                    </thead>
                    <tbody>
                        {draft.months.map((m, j) => (
                            <tr key={m.month}>
                                <th scope="row">{monthText(m.month)}</th>
                                <td>
                                    <Numeric
                                        label={monthText(m.month) + ' net receipts'}
                                        value={m.receipts}
                                        onChange={(v) =>
                                            edit((n) => {
                                                n.months[j].receipts = v;
                                            })
                                        }
                                    />
                                </td>
                                <td>
                                    {j === 0 ? (
                                        <Numeric
                                            label={monthText(m.month) + ' receipts already included'}
                                            value={m.alreadyReceived || 0}
                                            onChange={(v) =>
                                                edit((n) => {
                                                    n.months[j].alreadyReceived = v;
                                                })
                                            }
                                        />
                                    ) : (
                                        '—'
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

function Accounts({ draft, edit, available }) {
    function set(i, k, v) {
        edit((n) => {
            n.accounts[i][k] = v;
        });
    }
    function map(i, id) {
        const bank = available.find((x) => String(x.id) === id);
        edit((n) => {
            const a = n.accounts[i];
            if (!bank) {
                delete a.sourceAccountId;
                return;
            }
            a.sourceAccountId = bank.id;
            const cents = bank.available_balance_cents ?? bank.balance_cents;
            if (cents != null && !bank.current_balance_excluded) a.opening = cents / 100;
        });
    }
    function remove(i) {
        edit((n) => {
            const [a] = n.accounts.splice(i, 1);
            for (const m of n.months) delete m.spending[a.id];
            if (n.distribution?.weights) delete n.distribution.weights[a.id];
        });
    }
    const dist = draft.distribution || { enabled: false, month: 1 };
    function distValue(key, val) {
        edit((n) => {
            n.distribution = { ...dist, [key]: val };
        });
    }
    return (
        <>
            <h2>Accounts and allocation rules</h2>
            <p>
                New plans start with illustrative percentages. Set your own shares, link accounts and review
                each opening balance as of the forecast start.
            </p>
            <div className="cf-scroll">
                <table>
                    <thead>
                        <tr>
                            {[
                                'Account',
                                'Purpose',
                                'Opening cash',
                                'Share %',
                                'Cash floor',
                                'Protect cash',
                                'Keep share in suggestions',
                                'Linked account',
                                '',
                            ].map((v, i) => (
                                <th key={i}>{v}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {draft.accounts.map((a, i) => (
                            <tr key={a.id}>
                                <td>
                                    <input
                                        aria-label={'Account name ' + (i + 1)}
                                        value={a.name}
                                        onChange={(e) => set(i, 'name', e.target.value)}
                                    />
                                </td>
                                <td>
                                    <select
                                        aria-label={'Purpose of ' + a.name}
                                        value={a.role}
                                        onChange={(e) => set(i, 'role', e.target.value)}
                                    >
                                        {Object.entries(roles).map(([id, label]) => (
                                            <option key={id} value={id}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                </td>
                                <td>
                                    <Numeric
                                        label={'Opening cash ' + a.name}
                                        min={null}
                                        value={a.opening}
                                        onChange={(v) => set(i, 'opening', v)}
                                    />
                                </td>
                                <td>
                                    <Numeric
                                        label={'Allocation ' + a.name}
                                        value={a.allocation}
                                        max={100}
                                        onChange={(v) => set(i, 'allocation', v)}
                                    />
                                </td>
                                <td>
                                    <Numeric
                                        label={'Cash floor ' + a.name}
                                        value={a.floor || 0}
                                        onChange={(v) => set(i, 'floor', v)}
                                    />
                                </td>
                                <td>
                                    <input
                                        type="checkbox"
                                        aria-label={'Protect ' + a.name}
                                        checked={a.role === 'profit' || !!a.protected}
                                        disabled={a.role === 'profit'}
                                        onChange={(e) => set(i, 'protected', e.target.checked)}
                                    />
                                </td>
                                <td>
                                    <input
                                        type="checkbox"
                                        aria-label={'Keep ' + a.name + ' share in suggestions'}
                                        disabled={a.role === 'income'}
                                        checked={
                                            a.lockAllocation ?? ['owners', 'tax', 'profit'].includes(a.role)
                                        }
                                        onChange={(e) => set(i, 'lockAllocation', e.target.checked)}
                                    />
                                </td>
                                <td>
                                    <select
                                        aria-label={'Bank mapping for ' + a.name}
                                        value={a.sourceAccountId || ''}
                                        onChange={(e) => map(i, e.target.value)}
                                    >
                                        <option value="">Unlinked</option>
                                        {available
                                            .filter(
                                                (x) =>
                                                    !draft.accounts.some(
                                                        (z, j) =>
                                                            j !== i &&
                                                            String(x.id) === String(z.sourceAccountId)
                                                    )
                                            )
                                            .map((x) => (
                                                <option key={x.id} value={x.id}>
                                                    {x.name}
                                                    {x.current_balance_excluded ? ' · historical only' : ''}
                                                </option>
                                            ))}
                                    </select>
                                    {a.sourceAccountId && (
                                        <small>
                                            {(() => {
                                                const source = available.find(
                                                    (x) => x.id === a.sourceAccountId
                                                );
                                                return source?.current_balance_excluded
                                                    ? 'Historical source only'
                                                    : source?.observed_at
                                                      ? 'Observed ' + String(source.observed_at).slice(0, 10)
                                                      : 'Observation date unavailable';
                                            })()}
                                        </small>
                                    )}
                                </td>
                                <td>
                                    <button className="cf-link danger" onClick={() => remove(i)}>
                                        Remove
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="cf-line cf-space">
                <button
                    className="cf-button"
                    onClick={() =>
                        edit((n) => {
                            n.accounts.push({
                                id: 'account-' + crypto.randomUUID(),
                                name: 'New account',
                                role: 'other',
                                opening: 0,
                                allocation: 0,
                                floor: 0,
                                protected: false,
                            });
                        })
                    }
                >
                    Add account
                </button>
                <strong>
                    Allocated{' '}
                    {Number(draft.accounts.reduce((s, a) => s + Number(a.allocation || 0), 0).toFixed(3))}% of
                    100%
                </strong>
            </div>
            <section className="cf-inset">
                <h3>Annual savings distribution</h3>
                <label className="cf-check">
                    <input
                        type="checkbox"
                        checked={!!dist.enabled}
                        onChange={(e) => distValue('enabled', e.target.checked)}
                    />
                    Distribute accumulated savings once each year
                </label>
                {dist.enabled && (
                    <>
                        <label>
                            Distribution month
                            <select
                                value={dist.month || 1}
                                onChange={(e) => distValue('month', Number(e.target.value))}
                            >
                                {Array.from({ length: 12 }, (_, i) => (
                                    <option key={i} value={i + 1}>
                                        {new Date(2000, i, 1).toLocaleDateString('en-US', { month: 'long' })}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <p>
                            Eligible accounts share the release in proportion to their allocation, unless the
                            imported plan supplies custom distribution weights.
                        </p>
                    </>
                )}
            </section>
        </>
    );
}

export function CostRates({ draft, edit }) {
    return (
        <section className="cf-inset">
            <h3>Materials and COGS assumptions</h3>
            <p>
                Use a percentage of each month’s net receipts, or leave the rate blank to use monthly amounts. A
                cash purchase reduces OPEX. Booked COGS is a separate accounting estimate.
            </p>
            <div className="cf-fields">
                {[
                    ['cashCogsRate', 'Materials cash paid by OPEX (%)'],
                    ['bookCogsRate', 'Booked COGS estimate (%)'],
                ].map(([k, name]) => (
                    <label key={k}>
                        {name}
                        <Numeric
                            label={name}
                            nullable
                            value={draft[k]}
                            max={100}
                            placeholder="Monthly amounts"
                            onChange={(v) =>
                                edit((n) => {
                                    if (v == null) delete n[k];
                                    else n[k] = v;
                                })
                            }
                        />
                    </label>
                ))}
                {draft.cashCogsRate != null && (
                    <label>
                        First-month materials already paid
                        <Numeric
                            label="First-month materials already paid"
                            value={draft.months[0].cogsPaid || 0}
                            onChange={(v) =>
                                edit((n) => {
                                    n.months[0].cogsPaid = v;
                                })
                            }
                        />
                    </label>
                )}
            </div>
        </section>
    );
}
function AnnualSpending({ draft, edit }) {
    const eligible = draft.accounts.filter((a) => a.role !== 'income');
    const [chosen, setChosen] = useState(''),
        [amount, setAmount] = useState(null),
        [replace, setReplace] = useState(false);
    const account = eligible.find((a) => a.id === chosen) || eligible[0];
    if (!account) return null;
    const totalCents = Math.round((amount || 0) * 100);
    const perMonth = Math.floor(totalCents / 12);
    const remainder = totalCents % 12;
    const rows = draft.months
        .map((m, i) => ({ m, i, value: (perMonth + (Number(m.month.slice(-2)) <= remainder ? 1 : 0)) / 100 }))
        .filter(({ m }) => replace || !Object.hasOwn(m.spending || {}, account.id));
    return (
        <details className="cf-inset">
            <summary>Use last year’s annual spending total</summary>
            <div className="cf-fields">
                <label>
                    Account
                    <select value={account.id} onChange={(e) => setChosen(e.target.value)}>
                        {eligible.map((a) => (
                            <option value={a.id} key={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Prior annual spending
                    <Numeric
                        label="Prior annual spending"
                        nullable
                        value={amount}
                        onChange={setAmount}
                        placeholder="Annual total"
                    />
                </label>
            </div>
            <label className="cf-check">
                <input type="checkbox" checked={replace} onChange={(e) => setReplace(e.target.checked)} />
                Replace existing monthly amounts for this account
            </label>
            <p>
                {amount == null
                    ? 'Enter an annual amount to preview its monthly split.'
                    : cash(amount) +
                      ' per year gives about ' +
                      cash(totalCents / 1200) +
                      ' per month. ' +
                      rows.length +
                      ' of ' +
                      draft.months.length +
                      ' forecast months will change. Any rounding cents go to the earliest calendar months.'}
            </p>
            <button
                className="cf-button"
                disabled={amount == null || amount < 0 || !rows.length}
                onClick={() => {
                    edit((n) => {
                        for (const { i, value } of rows) (n.months[i].spending ||= {})[account.id] = value;
                    });
                    setAmount(null);
                    setReplace(false);
                }}
            >
                Use annual spending baseline
            </button>
        </details>
    );
}
function Spending({ draft, edit, availableDebts }) {
    const spendable = draft.accounts.filter((a) => a.role !== 'income');
    const debts = draft.debts || [];
    const [copyMonth, setCopyMonth] = useState(draft.months[0].month);
    const sourceMonth = draft.months.find((m) => m.month === copyMonth) || draft.months[0];
    const changeDebt = (i, k, v) =>
        edit((n) => {
            n.debts[i][k] = v;
        });
    function addDebt(native) {
        edit((n) => {
            (n.debts ||= []).push(
                native
                    ? {
                          id: 'debt-' + native.id,
                          sourceRecordId: native.id,
                          name: native.name,
                          balance: (native.balance_cents ?? 0) / 100,
                          apr: native.rate_millis == null ? null : native.rate_millis / 1000,
                          minimum:
                              native.payment_cadence === 'monthly' && native.payment_cents != null
                                  ? native.payment_cents / 100
                                  : null,
                      }
                    : {
                          id: 'debt-' + crypto.randomUUID(),
                          name: 'New debt',
                          balance: 0,
                          apr: null,
                          minimum: null,
                      }
            );
        });
    }
    return (
        <>
            <h2>Monthly spending</h2>
            <p>
                Enter payroll with employer costs. Fixed OPEX excludes cash materials purchases and fees already
                withheld from deposits. Booked COGS is an optional accounting estimate. Enter each debt payment
                once, either as spending or through a debt schedule.
            </p>
            <AnnualSpending draft={draft} edit={edit} />
            <CostRates draft={draft} edit={edit} />
            <div className="cf-scroll cf-limit">
                <table>
                    <thead>
                        <tr>
                            <th>Month</th>
                            {spendable.map((a) => (
                                <th key={a.id}>{a.name}</th>
                            ))}
                            <th>Materials / COGS cash paid by OPEX</th>
                            <th>Booked COGS estimate</th>
                        </tr>
                    </thead>
                    <tbody>
                        {draft.months.map((m, i) => (
                            <tr key={m.month}>
                                <th scope="row">{monthText(m.month)}</th>
                                {spendable.map((a) => (
                                    <td key={a.id}>
                                        <Numeric
                                            label={a.name + ' spending ' + m.month}
                                            value={m.spending?.[a.id] || 0}
                                            onChange={(v) =>
                                                edit((n) => {
                                                    (n.months[i].spending ||= {})[a.id] = v;
                                                })
                                            }
                                        />
                                    </td>
                                ))}
                                <td>
                                    {draft.cashCogsRate != null ? (
                                        cash(
                                            Math.max(
                                                0,
                                                Math.round(m.receipts * draft.cashCogsRate) / 100 -
                                                    (i === 0 ? m.cogsPaid || 0 : 0)
                                            )
                                        )
                                    ) : (
                                        <Numeric
                                            label={'Cost of goods sold ' + m.month}
                                            value={m.cogs || 0}
                                            onChange={(v) =>
                                                edit((n) => {
                                                    n.months[i].cogs = v;
                                                })
                                            }
                                        />
                                    )}
                                </td>
                                <td>
                                    {draft.bookCogsRate != null ? (
                                        cash(Math.round(m.receipts * draft.bookCogsRate) / 100)
                                    ) : (
                                        <Numeric
                                            label={'Booked COGS estimate ' + m.month}
                                            nullable
                                            value={m.bookCogs}
                                            placeholder="Optional"
                                            onChange={(v) =>
                                                edit((n) => {
                                                    if (v == null) delete n.months[i].bookCogs;
                                                    else n.months[i].bookCogs = v;
                                                })
                                            }
                                        />
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {draft.months.length > 1 && (
                <details className="cf-inset">
                    <summary>Repeat monthly spending</summary>
                    <label>
                        Use planned amounts from
                        <select value={sourceMonth.month} onChange={(e) => setCopyMonth(e.target.value)}>
                            {draft.months.map((m) => (
                                <option key={m.month} value={m.month}>
                                    {monthText(m.month)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <p>
                        Fill currently empty expense cells in later months with these amounts. Existing positive
                        amounts are kept.
                    </p>
                    <button
                        className="cf-button"
                        onClick={() =>
                            edit((n) => {
                                for (const m of n.months.filter((m) => m.month > sourceMonth.month)) {
                                    for (const [id, v] of Object.entries(sourceMonth.spending || {}))
                                        if (!Object.hasOwn(m.spending, id) && v) m.spending[id] = v;
                                    if (!m.cogs && sourceMonth.cogs) m.cogs = sourceMonth.cogs;
                                    if (m.bookCogs == null && sourceMonth.bookCogs != null)
                                        m.bookCogs = sourceMonth.bookCogs;
                                }
                            })
                        }
                    >
                        Fill later spending
                    </button>
                </details>
            )}
            <section className="cf-inset">
                <div className="cf-line">
                    <h3>Debts and required payments</h3>
                    <button className="cf-button" onClick={() => addDebt(null)}>
                        Add debt
                    </button>
                </div>
                {!!availableDebts.filter((d) => !debts.some((x) => x.sourceRecordId === d.id)).length && (
                    <label>
                        Use a recorded debt
                        <select
                            value=""
                            onChange={(e) => {
                                const debt = availableDebts.find((d) => String(d.id) === e.target.value);
                                if (debt) addDebt(debt);
                            }}
                        >
                            <option value="">Choose a debt</option>
                            {availableDebts
                                .filter((d) => !debts.some((x) => x.sourceRecordId === d.id))
                                .map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name}
                                    </option>
                                ))}
                        </select>
                    </label>
                )}
                {!!debts.length && (
                    <div className="cf-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Lender or account</th>
                                    <th>Balance</th>
                                    <th>Annual rate %</th>
                                    <th>Monthly minimum</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                {debts.map((d, i) => (
                                    <tr key={d.id}>
                                        <td>
                                            <input
                                                aria-label={'Debt name ' + (i + 1)}
                                                value={d.name}
                                                onChange={(e) => changeDebt(i, 'name', e.target.value)}
                                            />
                                        </td>
                                        {['balance', 'apr', 'minimum'].map((k) => (
                                            <td key={k}>
                                                <Numeric
                                                    label={d.name + ' ' + k}
                                                    value={d[k]}
                                                    nullable={k !== 'balance'}
                                                    placeholder="Unknown"
                                                    onChange={(v) => changeDebt(i, k, v)}
                                                />
                                            </td>
                                        ))}
                                        <td>
                                            <button
                                                className="cf-link danger"
                                                onClick={() =>
                                                    edit((n) => {
                                                        n.debts.splice(i, 1);
                                                    })
                                                }
                                            >
                                                Remove
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <div className="cf-fields">
                    <label>
                        Repayment strategy
                        <select
                            value={draft.strategy || 'minimum'}
                            onChange={(e) =>
                                edit((n) => {
                                    n.strategy = e.target.value;
                                })
                            }
                        >
                            <option value="minimum">Minimum payments</option>
                            <option value="avalanche">Highest APR first</option>
                            <option value="snowball">Smallest balance first</option>
                        </select>
                    </label>
                    <label>
                        Extra monthly debt payment
                        <Numeric
                            label="Extra monthly debt payment"
                            value={draft.extraDebtPayment || 0}
                            onChange={(v) =>
                                edit((n) => {
                                    n.extraDebtPayment = v;
                                })
                            }
                        />
                    </label>
                </div>
            </section>
        </>
    );
}

export function Setup({
    draft,
    edit,
    name,
    setName,
    step,
    setStep,
    api,
    base,
    accounts,
    quickbooks,
    debts,
    finish,
    back,
    errors,
}) {
    const steps = ['Receipts', 'Accounts', 'Spending and debt'];
    return (
        <section className="cf-panel">
            <nav className="cf-steps" aria-label="Forecast setup">
                {steps.map((s, i) => (
                    <button key={s} onClick={() => setStep(i)} aria-current={step === i ? 'step' : undefined}>
                        <span>{i + 1}</span>
                        {s}
                    </button>
                ))}
            </nav>
            <div className="cf-content">
                {step === 0 ? (
                    <Receipts {...{ draft, edit, name, setName, api, base, quickbooks }} />
                ) : step === 1 ? (
                    <Accounts draft={draft} edit={edit} available={accounts} />
                ) : (
                    <Spending draft={draft} edit={edit} availableDebts={debts} />
                )}
                {errors.length > 0 && (
                    <div className="cf-errors" role="alert">
                        <strong>Review these inputs</strong>
                        <ul>
                            {errors.map((err, i) => (
                                <li key={i}>{err}</li>
                            ))}
                        </ul>
                    </div>
                )}
                <div className="cf-buttons cf-end">
                    <button className="cf-button" onClick={step > 0 ? () => setStep(step - 1) : back}>
                        {step > 0 ? 'Back' : 'Close setup'}
                    </button>
                    <button className="cf-primary" onClick={step < 2 ? () => setStep(step + 1) : finish}>
                        {step < 2 ? 'Continue' : 'View forecast'}
                    </button>
                </div>
            </div>
        </section>
    );
}
