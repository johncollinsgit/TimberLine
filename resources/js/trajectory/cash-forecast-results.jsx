import React, { useMemo, useState } from 'react';
import { projectForecast, suggestAllocations } from './cash-forecast-engine.js';
import { cash, monthText, pct, round } from './cash-forecast-fields.js';
import { Numeric, CostRates } from './cash-forecast-setup.jsx';

const total = (list) => list.reduce((sum, v) => sum + v, 0);
export function Stats({ items }) {
    return (
        <div className="cf-stats">
            {items.map(([name, value]) => (
                <div key={name}>
                    <span>{name}</span>
                    <strong>{value}</strong>
                </div>
            ))}
        </div>
    );
}
function MonthPicker({ inputs, index, select }) {
    return (
        <label className="cf-select-month">
            Month
            <select value={index} onChange={(e) => select(Number(e.target.value))}>
                {inputs.months.map((m, i) => (
                    <option key={m.month} value={i}>
                        {monthText(m.month)}
                    </option>
                ))}
            </select>
        </label>
    );
}
function Headers({ labels }) {
    return (
        <thead>
            <tr>
                {labels.map((x) => (
                    <th key={x}>{x}</th>
                ))}
            </tr>
        </thead>
    );
}
function AccountRunway({ inputs, projection, baseline }) {
    const first = inputs.accounts.find((a) => a.role === 'payroll') || inputs.accounts[0];
    const [selected, setSelected] = useState(first.id);
    const account = inputs.accounts.find((a) => a.id === selected) || first;
    const source = account.role === 'income';
    const name = account.name || account.id;
    const data = projection.months.map((m, i) => {
        const ledger = m.accounts[account.id];
        const incoming = source ? ledger.receiptsIn : ledger.allocation;
        const used = source ? ledger.sweepOut : ledger.spent;
        const fromReceipts = Math.min(used, incoming);
        return {
            month: m.month,
            required: source ? ledger.sweepOut : ledger.required,
            fromReceipts,
            fromSaved: round(used - fromReceipts),
            release: ledger.transferIn,
            distributed: ledger.transferOut,
            balance: ledger.ending,
            originalBalance: baseline?.months[i]?.accounts[account.id]?.ending,
            gap: ledger.gap,
        };
    });
    const scale = Math.max(1, ...data.map((d) => d.fromReceipts + d.fromSaved));
    const low = data.reduce((prior, m) => (m.balance < prior.balance ? m : prior));
    const firstGap = data.find((m) => m.gap > 0);
    const receivedTransfer = data.some((m) => m.release > 0);
    const sentTransfer = data.some((m) => m.distributed > 0);
    const moneyCells = (m) => [
        m.required,
        m.fromReceipts,
        m.fromSaved,
        ...(receivedTransfer ? [m.release] : []),
        ...(sentTransfer ? [m.distributed] : []),
        ...(baseline ? [m.originalBalance] : []),
        m.balance,
        m.gap,
    ];
    return (
        <section className="cf-panel cf-content">
            <div className="cf-line">
                <div>
                    <h2>{account.role === 'payroll' ? 'Payroll cash readout' : `${name} runway`}</h2>
                    <p>
                        {source
                            ? 'Cash collected, swept to other accounts, and retained month by month.'
                            : account.role === 'payroll'
                              ? 'A monthly view of payroll cost, receipts used and saved payroll cash.'
                              : 'Monthly spending funded by new allocations and saved cash.'}
                    </p>
                </div>
                <label className="cf-select-month">
                    Runway account
                    <select value={account.id} onChange={(e) => setSelected(e.target.value)}>
                        {inputs.accounts.map((a) => (
                            <option value={a.id} key={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <div className="cf-runway-note">
                <span>
                    Lowest closing balance <strong>{cash(low.balance)}</strong> in {monthText(low.month)}
                </span>
                <span>
                    {firstGap
                        ? 'First funding gap in ' + monthText(firstGap.month) + ' · ' + cash(firstGap.gap)
                        : 'Fully funded through ' + monthText(data.at(-1).month)}
                </span>
            </div>
            {account.role === 'payroll' && (
                <div className="cf-readout" aria-label="Payroll forecast summary">
                    <div><span>Forecast payroll cost</span><strong>{cash(total(data.map((m) => m.required)))}</strong></div>
                    <div><span>Saved cash used</span><strong>{cash(total(data.map((m) => m.fromSaved)))}</strong></div>
                    <div><span>Saved payroll cash at end</span><strong>{cash(data.at(-1).balance)}</strong></div>
                </div>
            )}
            <div className="cf-legend">
                <span>
                    <i className="cf-dot sales" />
                    {source ? 'New receipts used' : 'New allocations used'}
                </span>
                <span>
                    <i className="cf-dot saved" />
                    Saved cash used
                </span>
            </div>
            <div className="cf-scroll cf-result-rows">
                <table className="cf-money">
                    <Headers
                        labels={[
                            'Month',
                            'Funding mix',
                            source
                                ? 'Cash swept out'
                                : account.role === 'payroll'
                                  ? 'Payroll cost'
                                  : 'Planned spending',
                            source ? 'New receipts used' : account.role === 'payroll' ? 'Receipts used' : 'New allocations used',
                            'Saved cash used',
                            ...(receivedTransfer ? ['Savings transfer in'] : []),
                            ...(sentTransfer ? ['Savings distributed'] : []),
                            ...(baseline ? ['Original closing cash'] : []),
                            baseline
                                ? 'What-if closing cash'
                                : account.role === 'payroll'
                                  ? 'Saved payroll cash'
                                  : 'Closing cash',
                            'Unfunded',
                        ]}
                    />
                    <tbody>
                        {data.map((m) => (
                            <tr key={m.month} className={m.month === low.month ? 'cf-low-month' : ''}>
                                <th scope="row">{monthText(m.month)}</th>
                                <td>
                                    <div className="cf-bar" aria-hidden="true">
                                        <i
                                            className="sales"
                                            style={{ width: (100 * m.fromReceipts) / scale + '%' }}
                                        />
                                        <i
                                            className="saved"
                                            style={{ width: (100 * m.fromSaved) / scale + '%' }}
                                        />
                                    </div>
                                </td>
                                {moneyCells(m).map((v, i, items) => (
                                    <td
                                        className={
                                            i === items.length - 2
                                                ? 'cf-balance'
                                                : i === items.length - 1 && v > 0
                                                  ? 'cf-alert'
                                                  : ''
                                        }
                                        key={i}
                                    >
                                        {cash(v)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {inputs.months[0].alreadyReceived > 0 && (
                <p>
                    Receipts already swept before the opening snapshot are included in opening cash. The first
                    month’s new funding begins after the snapshot.
                </p>
            )}
        </section>
    );
}
export function Runway({ inputs, projection, baseline }) {
    const [ix, index] = useState(0);
    const i = Math.min(ix, inputs.months.length - 1),
        m = projection.months[i];
    return (
        <>
            <AccountRunway inputs={inputs} projection={projection} baseline={baseline} />
            <section className="cf-panel cf-content">
                <div className="cf-line">
                    <h2>Cash by account</h2>
                    <MonthPicker inputs={inputs} index={i} select={index} />
                </div>
                <div className="cf-scroll">
                    <table className="cf-money">
                        <Headers
                            labels={[
                                'Account',
                                'Opening cash',
                                'Customer deposits',
                                'Swept out',
                                'Allocation in',
                                'Savings in',
                                'Savings out',
                                'Paid',
                                'Ending cash',
                                'Unfunded',
                            ]}
                        />
                        <tbody>
                            {inputs.accounts.map((a) => {
                                const x = m.accounts[a.id];
                                return (
                                    <tr key={a.id}>
                                        <th scope="row">{a.name}</th>
                                        {[
                                            x.opening,
                                            x.receiptsIn,
                                            x.sweepOut,
                                            x.allocation,
                                            x.transferIn,
                                            x.transferOut,
                                            x.spent,
                                            x.ending,
                                            x.gap,
                                        ].map((v, j) => (
                                            <td key={j} className={j === 8 && v > 0 ? 'cf-alert' : ''}>
                                                {cash(v)}
                                            </td>
                                        ))}
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </section>
        </>
    );
}

export function AllocationBudget({
    draft,
    baseline,
    edit,
    budgetUrl,
    canApply,
    submit,
    busy,
    saved,
    nativeApplied,
}) {
    const [ix, index] = useState(0),
        [review, setReview] = useState(false),
        i = Math.min(ix, draft.months.length - 1);
    const base = useMemo(() => projectForecast(baseline), [baseline]),
        comparison = useMemo(() => projectForecast(draft), [draft]);
    const suggestions = useMemo(() => suggestAllocations(draft), [draft]),
        amounts = suggestions?.allocations || {};
    const sumShares = round(total(draft.accounts.map((a) => Number(a.allocation || 0))));
    const old = base.months[i]?.accounts || {},
        current = comparison.months[i]?.accounts || {};
    const before = new Map(baseline.accounts.map((a) => [a.id, a.allocation]));
    return (
        <section className="cf-panel cf-content">
            <div className="cf-line">
                <div>
                    <h2>Allocation budget</h2>
                    <p>
                        Adjust shares to preview how much each account receives. Suggestions use the spending
                        and reserve needs in your forecast.
                    </p>
                </div>
                <MonthPicker inputs={draft} index={i} select={index} />
            </div>
            <div className="cf-scroll">
                <table>
                    <Headers
                        labels={[
                            'Account',
                            'Saved %',
                            'Plan %',
                            'Suggested %',
                            'Keep share',
                            'Prior funding',
                            'New funding',
                            'Change',
                        ]}
                    />
                    <tbody>
                        {draft.accounts
                            .filter((a) => a.role !== 'income')
                            .map((a) => {
                                const oldAmount = old[a.id]?.allocation ?? 0,
                                    newAmount = current[a.id]?.allocation;
                                return (
                                    <tr key={a.id}>
                                        <th scope="row">
                                            {a.name}
                                            {(a.protected || a.role === 'profit') && <small>Protected</small>}
                                        </th>
                                        <td>{pct(before.get(a.id))}</td>
                                        <td>
                                            <Numeric
                                                label={a.name + ' receipt share'}
                                                value={a.allocation}
                                                max={100}
                                                onChange={(v) =>
                                                    edit((next) => {
                                                        next.accounts.find((x) => x.id === a.id).allocation = v;
                                                    })
                                                }
                                            />
                                        </td>
                                        <td>{amounts[a.id] == null ? '—' : pct(amounts[a.id])}</td>
                                        <td>
                                            <input
                                                type="checkbox"
                                                aria-label={'Keep ' + a.name + ' share in suggestions'}
                                                checked={
                                                    a.lockAllocation ??
                                                    ['owners', 'tax', 'profit'].includes(a.role)
                                                }
                                                onChange={(e) =>
                                                    edit((n) => {
                                                        n.accounts.find((x) => x.id === a.id).lockAllocation =
                                                            e.target.checked;
                                                    })
                                                }
                                            />
                                        </td>
                                        <td>{base.summary ? cash(oldAmount) : '—'}</td>
                                        <td className="cf-balance">
                                            {newAmount == null ? '—' : cash(newAmount)}
                                        </td>
                                        <td>
                                            {newAmount == null || !base.summary
                                                ? '—'
                                                : cash(round(newAmount - oldAmount))}
                                        </td>
                                    </tr>
                                );
                            })}
                    </tbody>
                </table>
            </div>
            <div className="cf-line cf-space">
                <strong className={sumShares === 100 ? '' : 'cf-alert'}>
                    Allocated {pct(sumShares)} / 100%
                </strong>
                <button
                    className="cf-button"
                    disabled={busy || !Object.keys(amounts).length}
                    onClick={() =>
                        edit((n) => {
                            n.accounts.forEach((a) => {
                                if (amounts[a.id] != null) a.allocation = amounts[a.id];
                            });
                        })
                    }
                >
                    Use suggested percentages
                </button>
            </div>
            {Number(suggestions?.shortage) > 0 && (
                <p className="cf-error">
                    Projected receipts fall {cash(suggestions.shortage)} short of the funding needed.
                </p>
            )}
            {!comparison.summary && (
                <p role="status" className="cf-error">
                    {comparison.errors.join(' ')}
                </p>
            )}
            <section className="cf-inset">
                <div className="cf-line">
                    <div>
                        <h3>Trajectory Budget</h3>
                        <p>
                            Apply the saved funding targets to this workspace’s Budget for each forecast month.
                        </p>
                    </div>
                    <a href={budgetUrl}>Open Budget</a>
                </div>
                {!saved && <p>Save the forecast before applying it.</p>}
                {nativeApplied && <p role="status">{nativeApplied}</p>}
                {review ? (
                    <>
                        <p>
                            Replace monthly allocation targets for {monthText(draft.months[0].month)} through{' '}
                            {monthText(draft.months.at(-1).month)} with this saved plan?
                        </p>
                        <div className="cf-buttons">
                            <button
                                className="cf-primary"
                                disabled={!canApply || busy}
                                onClick={async () => {
                                    await submit();
                                    setReview(false);
                                }}
                            >
                                Apply saved targets
                            </button>
                            <button className="cf-button" onClick={() => setReview(false)}>
                                Cancel
                            </button>
                        </div>
                    </>
                ) : (
                    <button className="cf-primary" disabled={!canApply || busy} onClick={() => setReview(true)}>
                        Apply to budget
                    </button>
                )}
            </section>
        </section>
    );
}

export function Costs({ inputs, projection, edit }) {
    const fixed = total(projection.months.map((m) => m.fixedOpex)),
        cogs = total(projection.months.map((m) => m.cogs)),
        opex = inputs.accounts.find((a) => a.role === 'opex');
    return (
        <section className="cf-panel cf-content">
            <h2>Operating costs and cost of goods sold</h2>
            <p>
                Materials purchases draw cash from OPEX. Booked cost of goods sold appears as an accounting
                reference.
            </p>
            <CostRates draft={inputs} edit={edit} />
            <Stats
                items={[
                    ['Fixed operating costs', cash(fixed)],
                    ['Materials cash paid by OPEX', cash(cogs)],
                    ['Combined operating cash need', cash(fixed + cogs)],
                ]}
            />
            <div className="cf-scroll">
                <table className="cf-money">
                    <Headers
                        labels={[
                            'Month',
                            'Operating allocation',
                            'Fixed operating costs',
                            'Materials cash paid',
                            'Booked COGS estimate',
                            'Operating cash left',
                            'Unfunded',
                        ]}
                    />
                    <tbody>
                        {projection.months.map((m, i) => {
                            const a = m.accounts[opex?.id];
                            return (
                                <tr key={m.month}>
                                    <th scope="row">{monthText(m.month)}</th>
                                    {[
                                        a?.allocation,
                                        m.fixedOpex,
                                        m.cogs,
                                        m.bookCogs ?? inputs.months[i].bookCogs,
                                        a?.ending,
                                        a?.gap,
                                    ].map((v, j) => (
                                        <td key={j}>{v == null ? '—' : cash(v)}</td>
                                    ))}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </section>
    );
}
export function Debt({ draft, edit, projection, setup }) {
    const [ix, index] = useState(0),
        i = Math.min(ix, draft.months.length - 1),
        lines = projection.months[i].debts;
    const choices = useMemo(
        () =>
            [
                ['minimum', 'Minimum payments'],
                ['avalanche', 'Highest APR first'],
                ['snowball', 'Smallest balance first'],
            ].map(([method, name]) => ({
                name,
                method,
                result: projectForecast({ ...draft, strategy: method }).summary,
            })),
        [draft]
    );
    return (
        <section className="cf-panel cf-content">
            <div className="cf-line">
                <h2>Debt repayment</h2>
                <button className="cf-button" onClick={setup}>
                    Edit debts
                </button>
            </div>
            {!draft.debts?.length ? (
                <p>Add a loan or card balance, its APR and monthly minimum to compare repayment strategies.</p>
            ) : (
                <>
                    <div className="cf-fields">
                        <label>
                            Payment order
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
                            Additional monthly payment
                            <Numeric
                                label="Additional monthly debt payment"
                                value={draft.extraDebtPayment || 0}
                                onChange={(v) =>
                                    edit((n) => {
                                        n.extraDebtPayment = v;
                                    })
                                }
                            />
                        </label>
                    </div>
                    <Stats
                        items={[
                            ['Total debt payments', cash(projection.summary.totalDebtPaid)],
                            ['Projected interest', cash(projection.summary.totalInterest)],
                            ['Ending debt', cash(projection.summary.endingDebt)],
                        ]}
                    />
                    <h3>Compare strategies</h3>
                    <div className="cf-scroll">
                        <table className="cf-money">
                            <Headers
                                labels={[
                                    'Strategy',
                                    'Total interest',
                                    'Debt paid',
                                    'Ending debt',
                                    'First funding gap',
                                ]}
                            />
                            <tbody>
                                {choices.map(({ name, method, result }) => (
                                    <tr key={method}>
                                        <th scope="row">{name}</th>
                                        <td>{cash(result?.totalInterest)}</td>
                                        <td>{cash(result?.totalDebtPaid)}</td>
                                        <td>{cash(result?.endingDebt)}</td>
                                        <td>
                                            {result?.firstShortfall
                                                ? monthText(result.firstShortfall)
                                                : 'None in forecast'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <MonthPicker inputs={draft} index={i} select={index} />
                    <div className="cf-scroll">
                        <table className="cf-money">
                            <Headers
                                labels={[
                                    'Debt',
                                    'Interest',
                                    'Minimum paid',
                                    'Extra paid',
                                    'Balance',
                                    'Unpaid minimum',
                                ]}
                            />
                            <tbody>
                                {lines.map((l) => (
                                    <tr key={l.id}>
                                        <th scope="row">
                                            {draft.debts.find((d) => d.id === l.id)?.name || l.id}
                                        </th>
                                        {[l.interest, l.minimumPaid, l.extraPaid, l.balance, l.unpaid].map(
                                            (v, j) => (
                                                <td key={j}>{cash(v)}</td>
                                            )
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
        </section>
    );
}
