import React, { useState } from 'react';
import { cash, monthText } from './cash-forecast-fields.js';
import {
    applyImport,
    expenseDestinations,
    importProposal,
    suggestedMappings,
} from './cash-forecast-profit-loss.js';

export function ProfitLossImport({ draft, edit, api, base, available }) {
    const [basis, setBasis] = useState('cash');
    const [report, setReport] = useState(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [maps, setMaps] = useState({});
    const [income, setIncome] = useState(false);
    const [cogs, setCogs] = useState(true);
    const start = draft.months[0].month;
    const preview = report?.start === start && report.basis === basis ? report : null;
    const accounts = expenseDestinations(draft.accounts);
    const lines = new Map(preview?.months.flatMap((m) => m.expenses.map((line) => [line.key, line.label])));
    const rows = preview ? importProposal(draft, preview, maps, income, cogs) : [];
    const hasValues = rows.some(
        (r) => r.receipts != null || r.bookCogs != null || Object.keys(r.spending).length,
    );
    async function load() {
        setReport(null);
        setMaps({});
        setIncome(false);
        setCogs(true);
        setMessage('');
        setBusy(true);
        try {
            const data = await api(base.replace(/cash-forecasts$/, 'cash-forecast-profit-loss'), 'POST', {
                start,
                basis,
            });
            setMaps(suggestedMappings(data, draft.accounts));
            setReport({ ...data, start });
        } catch (e) {
            setMessage(e.message);
        } finally {
            setBusy(false);
        }
    }
    return (
        <details className="cf-panel cf-qbo-import-panel">
            <summary className="cf-qbo-import-tile" aria-label="Import a QuickBooks profit and loss report">
                <img src="/trajectory-brand/photos/ridgeline.webp" alt="" loading="lazy" />
                <span className="cf-qbo-import-tile-copy">
                    <strong>Import QuickBooks P&amp;L</strong>
                    <small>Bring in receipts, COGS and expenses</small>
                </span>
            </summary>
            <div className="cf-content">
                {draft.pnlImport && (
                    <p>
                        Last imported {draft.pnlImport.from} through {draft.pnlImport.through} on the{' '}
                        {draft.pnlImport.basis} basis.
                    </p>
                )}
                {available ? (
                    <>
                        <p>
                            Use the last 12 completed months before the forecast or today, whichever comes
                            first. Each calendar month supplies an estimate for the same month in your first
                            forecast year. Existing nonzero inputs take precedence.
                        </p>
                        <label>
                            Report basis{' '}
                            <select
                                value={basis}
                                onChange={(e) => {
                                    setBasis(e.target.value);
                                    setReport(null);
                                }}
                            >
                                <option value="cash">Cash</option>
                                <option value="accrual">Accrual</option>
                            </select>
                        </label>
                        <button type="button" disabled={busy} onClick={load}>
                            {busy ? 'Loading report…' : 'Preview QuickBooks P&L'}
                        </button>
                    </>
                ) : (
                    <p>Connect QuickBooks for this business to import its P&amp;L.</p>
                )}
                {preview && (
                    <>
                        <p>
                            {preview.from} through {preview.through} · {preview.basis} basis ·{' '}
                            {preview.currency}
                        </p>
                        <label>
                            <input
                                type="checkbox"
                                checked={income}
                                onChange={(e) => setIncome(e.target.checked)}
                            />{' '}
                            Use reported income as an estimate for empty receipts months
                        </label>
                        <label>
                            <input
                                type="checkbox"
                                checked={cogs}
                                onChange={(e) => setCogs(e.target.checked)}
                            />{' '}
                            Use reported cost of goods sold for empty booked COGS months
                        </label>
                        <p>
                            Use bank deposits when available. Booked COGS affects reported margin. Enter
                            inventory cash purchases and loan principal separately. For a forecast already in
                            progress, adjust spending for bills already paid.
                        </p>
                        {lines.size > 0 && (
                            <fieldset>
                                <legend>Which account pays each expense?</legend>
                                <p>
                                    Review the suggested accounts and choose expenses you expect to pay again.
                                    Skip noncash charges and fees already deducted from projected deposits.
                                </p>
                                {[...lines].map(([key, label]) => (
                                    <label key={key}>
                                        {label}
                                        <select
                                            value={maps[key] || ''}
                                            onChange={(e) => setMaps({ ...maps, [key]: e.target.value })}
                                        >
                                            <option value="">Skip</option>
                                            {accounts.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                ))}
                            </fieldset>
                        )}
                        <h3>Amounts to add to your forecast</h3>
                        <div className="cf-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Forecast month</th>
                                        <th>Source month</th>
                                        <th>Receipts estimate</th>
                                        <th>Booked COGS</th>
                                        <th>Spending by account</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((r) => (
                                        <tr key={r.month}>
                                            <th>{monthText(r.month)}</th>
                                            <td>{r.source || 'Unavailable'}</td>
                                            <td>{r.receipts == null ? '—' : cash(r.receipts)}</td>
                                            <td>{r.bookCogs == null ? '—' : cash(r.bookCogs)}</td>
                                            <td>
                                                {Object.entries(r.spending).map(([id, amount]) => (
                                                    <div key={id}>
                                                        {accounts.find((a) => a.id === id)?.name}{' '}
                                                        {cash(amount)}
                                                    </div>
                                                ))}
                                                {r.notes.join(' ')}
                                                {!r.notes.length && !Object.keys(r.spending).length && '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <button
                            type="button"
                            disabled={!hasValues}
                            onClick={() => {
                                edit((next) => {
                                    applyImport(next, rows);
                                    next.pnlImport = {
                                        from: preview.from,
                                        through: preview.through,
                                        basis: preview.basis,
                                    };
                                });
                                setReport(null);
                                setMessage('Estimates added to this draft. Save the forecast to keep them.');
                            }}
                        >
                            Use reviewed amounts in draft
                        </button>
                    </>
                )}
                {message && <p role="status">{message}</p>}
            </div>
        </details>
    );
}
