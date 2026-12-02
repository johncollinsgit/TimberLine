import React, { useEffect, useMemo, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { createTrajectoryApi } from './api.js';
import { projectForecast, validateForecast } from './cash-forecast-engine.js';
import { applyWhatIf, cash, monthText, newProfile, setCurrency } from './cash-forecast-fields.js';
import { Numeric, Setup } from './cash-forecast-setup.jsx';
import { AllocationBudget, Costs, Debt, Runway, Stats } from './cash-forecast-results.jsx';
import './cash-forecast.css';

const host = document.querySelector('#cash-forecast');
const base = host.dataset.api;
const api = createTrajectoryApi({
    tokenMeta: document.querySelector('meta[name="csrf-token"]'),
    viewerId: host.dataset.viewer,
    currentScope: () => host.dataset.space,
});
const canEdit = host.dataset.edit === '1';
const tabs = ['Runway', 'Budget and allocations', 'Operating costs', 'Debt'];
function canonicalInputs(input) {
    if (!input || !Array.isArray(input.accounts) || !Array.isArray(input.months))
        throw new Error('The file needs forecast accounts and forecast months.');
    if (input.accounts.length > 50 || input.months.length > 120 || (input.debts || []).length > 50)
        throw new Error('This forecast exceeds the supported account or month count.');
    const next = structuredClone(input);
    for (const m of next.months) {
        if (Array.isArray(m?.spending) && !m.spending.length) m.spending = {};
        if (m && m.spending == null) m.spending = {};
    }
    for (const key of ['weights', 'amounts'])
        if (Array.isArray(next.distribution?.[key]) && !next.distribution[key].length)
            delete next.distribution[key];
    return next;
}
function saveFile(name, inputs, currency) {
    const blob = new Blob(
        [JSON.stringify({ format: 'trajectory-cash-forecast', version: 1, currency, name, inputs }, null, 2)],
        { type: 'application/json' }
    );
    const link = document.createElement('a'),
        url = URL.createObjectURL(blob);
    link.href = url;
    link.download = (name.trim().replace(/[^\p{L}\p{N}_-]+/gu, '-') || 'cash-forecast') + '.json';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
function App() {
    const [context, setContext] = useState(null),
        [busy, setBusy] = useState(false),
        [error, setError] = useState(''),
        [status, setStatus] = useState('');
    const [scenario, setScenario] = useState(null),
        [baseline, setBaseline] = useState(newProfile),
        [draft, setDraft] = useState(newProfile),
        [name, setName] = useState('Operating plan');
    const [setup, setSetup] = useState(true),
        [step, setStep] = useState(0),
        [tab, setTab] = useState(tabs[0]),
        [errors, setErrors] = useState([]);
    const [what, setWhat] = useState(false),
        [tweak, setTweak] = useState({ receipts: 0, payroll: 0 }),
        [applied, setApplied] = useState('');
    const [changed, setChanged] = useState(false),
        [pending, setPending] = useState(null);
    const file = useRef(null);
    const updateMeta = (result) =>
        setContext((current) => ({
            ...current,
            budget_context: result.budget_context ?? current?.budget_context,
            budget_url: result.budget_url ?? current?.budget_url,
        }));
    const resetFeedback = () => {
        setError('');
        setStatus('');
        setErrors([]);
        setApplied('');
    };
    function adopt(record, local = false) {
        const inputs = canonicalInputs(record.inputs);
        setScenario(local ? null : record);
        setName(record.name || 'Operating plan');
        setDraft(inputs);
        setBaseline(structuredClone(inputs));
        setChanged(local);
        setWhat(false);
        setTweak({ receipts: 0, payroll: 0 });
        setSetup(false);
        setTab(tabs[0]);
        setErrors([]);
    }
    function edit(mutator) {
        setDraft((current) => {
            const next = structuredClone(current);
            mutator(next);
            return next;
        });
        setChanged(true);
        setStatus('');
        setApplied('');
        setErrors([]);
    }
    function confirmChanges(action) {
        if (changed) {
            setPending(() => action);
        } else action();
    }
    async function fetchScenario(id) {
        setBusy(true);
        resetFeedback();
        try {
            const result = await api(base + '/' + id);
            adopt(result.scenario);
            updateMeta(result);
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    }
    async function boot() {
        setBusy(true);
        setError('');
        try {
            const info = await api(base);
            setCurrency(info.currency);
            setContext(info);
            if (info.scenarios?.length) {
                const result = await api(base + '/' + info.scenarios[0].id);
                adopt(result.scenario);
                updateMeta(result);
            }
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    }
    useEffect(() => {
        boot();
    }, []);
    useEffect(() => {
        const onLeave = (e) => {
            if (changed) {
                e.preventDefault();
                e.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', onLeave);
        return () => window.removeEventListener('beforeunload', onLeave);
    }, [changed]);
    function newScenario() {
        const input = newProfile();
        setScenario(null);
        setDraft(input);
        setBaseline(structuredClone(input));
        setChanged(false);
        setName('Operating plan');
        setSetup(true);
        setStep(0);
        resetFeedback();
        setWhat(false);
        setTweak({ receipts: 0, payroll: 0 });
        setTab(tabs[0]);
    }
    function ready() {
        const problems = validateForecast(draft);
        if (!name.trim()) problems.unshift('Enter a forecast name.');
        setErrors(problems);
        return problems.length === 0;
    }
    async function save() {
        if (!ready()) {
            setSetup(true);
            return;
        }
        setBusy(true);
        resetFeedback();
        try {
            const body = { name: name.trim(), inputs: draft };
            if (scenario) body.version = scenario.version;
            const result = await api(
                scenario ? base + '/' + scenario.id : base,
                scenario ? 'PATCH' : 'POST',
                body
            );
            const newInputs = canonicalInputs(result.scenario.inputs);
            setDraft(newInputs);
            setBaseline(structuredClone(newInputs));
            setScenario(result.scenario);
            setChanged(false);
            setContext((old) => ({
                ...old,
                budget_context: result.budget_context,
                budget_url: result.budget_url,
                scenarios: [result.scenario, ...old.scenarios.filter((s) => s.id !== result.scenario.id)],
            }));
            setStatus('Forecast saved.');
        } catch (e) {
            setError(
                e.status === 409
                    ? 'The saved forecast changed in another session. Export your changes, then reload the saved plan before saving again.'
                    : e.message
            );
        } finally {
            setBusy(false);
        }
    }
    async function applyBudget() {
        if (!scenario || changed) return;
        setBusy(true);
        setError('');
        try {
            const result = await api(base + '/' + scenario.id + '/apply', 'POST', {
                version: scenario.version,
                budget_context: context.budget_context,
            });
            updateMeta(result);
            setApplied(
                'Applied funding targets to ' +
                    (result.applied_months || []).length +
                    ' months in Trajectory Budget.'
            );
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    }
    async function importFile(e) {
        const f = e.target.files?.[0];
        e.target.value = '';
        if (!f) return;
        try {
            if (f.size > 2 * 1024 * 1024) throw Error('Choose a forecast file smaller than 2 MB.');
            const data = JSON.parse(await f.text());
            if (data.format && data.format !== 'trajectory-cash-forecast')
                throw Error('Choose a Trajectory cash forecast file.');
            if (data.currency && data.currency !== context.currency)
                throw Error(
                    'This file uses ' + data.currency + ' and the workspace uses ' + context.currency + '.'
                );
            const inputs = canonicalInputs(data.inputs || data);
            const problems = validateForecast(inputs);
            if (problems.length) throw Error(problems.join(' '));
            if (inputs.notes != null && typeof inputs.notes !== 'string')
                throw Error('Forecast assumptions must be text.');
            if (
                inputs.accounts.some((a) => typeof a.name !== 'string') ||
                (inputs.debts || []).some((d) => typeof d.name !== 'string')
            )
                throw Error('Imported accounts and debts need names.');
            const accountIds = new Set(context.accounts.map((a) => a.id)),
                debtIds = new Set(context.debts.map((a) => a.id));
            let removed = 0;
            for (const a of inputs.accounts)
                if (a.sourceAccountId && !accountIds.has(a.sourceAccountId)) {
                    delete a.sourceAccountId;
                    removed++;
                }
            for (const d of inputs.debts || [])
                if (d.sourceRecordId && !debtIds.has(d.sourceRecordId)) {
                    delete d.sourceRecordId;
                    removed++;
                }
            confirmChanges(() => {
                resetFeedback();
                adopt(
                    {
                        name: typeof data.name === 'string' ? data.name : f.name.replace(/\.json$/i, ''),
                        inputs,
                    },
                    true
                );
                setStatus(
                    'Imported as a new draft.' +
                        (removed ? ' Unavailable workspace mappings were removed.' : '')
                );
            });
        } catch (ex) {
            setError(ex instanceof SyntaxError ? 'Choose a valid JSON forecast file.' : ex.message);
        }
    }
    const preview = useMemo(() => (what ? applyWhatIf(draft, tweak) : draft), [draft, tweak, what]);
    const projection = useMemo(() => projectForecast(preview), [preview]);
    const baseProjection = useMemo(() => projectForecast(draft), [draft]);
    const notices = projection.warnings || [];
    function selectTab(next) {
        setTab(next);
        setWhat(false);
        setTweak({ receipts: 0, payroll: 0 });
    }
    const outcome = projection.summary;
    return (
        <>
            <div className="cf-title">
                <div>
                    <h1>Cash forecast</h1>
                    <p>Plan receipts, operating costs, payroll and debt payments with editable allocations.</p>
                </div>
                {context && (
                    <div className="cf-buttons">
                        <input
                            className="cf-hidden"
                            type="file"
                            ref={file}
                            accept=".json,application/json"
                            aria-label="Import forecast JSON"
                            onChange={importFile}
                        />
                        <button className="cf-button" disabled={busy} onClick={() => file.current.click()}>
                            Import JSON
                        </button>
                        <button
                            className="cf-button"
                            disabled={busy}
                            onClick={() => saveFile(name, draft, context.currency)}
                        >
                            Export JSON
                        </button>
                    </div>
                )}
            </div>
            {error && (
                <div className="cf-message cf-error" role="alert">
                    {error}{' '}
                    {!context && (
                        <button className="cf-button" onClick={boot}>
                            Retry
                        </button>
                    )}
                    {scenario && (
                        <button
                            className="cf-link"
                            onClick={() => confirmChanges(() => fetchScenario(scenario.id))}
                        >
                            Reload saved plan
                        </button>
                    )}
                </div>
            )}
            {pending && (
                <div className="cf-message" role="alert">
                    <div>
                        <strong>Replace this unsaved draft?</strong>
                        <p>Export it to keep a copy.</p>
                    </div>
                    <div className="cf-buttons">
                        <button className="cf-button" onClick={() => setPending(null)}>
                            Keep editing
                        </button>
                        <button
                            className="cf-primary"
                            onClick={() => {
                                const go = pending;
                                setPending(null);
                                go();
                            }}
                        >
                            Replace draft
                        </button>
                    </div>
                </div>
            )}
            {status && (
                <div className="cf-message" role="status">
                    {status}
                </div>
            )}
            {!context ? (
                !error && <p role="status">Loading your workspace…</p>
            ) : (
                <>
                    <fieldset className="cf-surface" disabled={busy}>
                        <section className="cf-toolbar">
                            <div>
                                <label>
                                    Forecast
                                    <select
                                        aria-label="Choose forecast"
                                        value={scenario?.id || ''}
                                        disabled={busy}
                                        onChange={(e) => {
                                            const id = e.target.value;
                                            if (id) confirmChanges(() => fetchScenario(id));
                                        }}
                                    >
                                        <option value="" disabled>
                                            {scenario ? 'Unsaved draft' : name + ' · draft'}
                                        </option>
                                        {context.scenarios.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <button
                                    className="cf-link"
                                    disabled={busy}
                                    onClick={() => confirmChanges(newScenario)}
                                >
                                    New forecast
                                </button>
                                {scenario && (
                                    <button
                                        className="cf-link"
                                        disabled={busy}
                                        onClick={() => {
                                            adopt({ name: name + ' (copy)', inputs: draft }, true);
                                            setStatus('A separate forecast draft is ready.');
                                        }}
                                    >
                                        Make a copy
                                    </button>
                                )}
                            </div>
                            <div className="cf-buttons">
                                {(changed || !scenario) && <span className="cf-draft">Unsaved draft</span>}
                                <button
                                    className="cf-button"
                                    onClick={() => {
                                        setSetup(!setup);
                                        setStep(0);
                                        setWhat(false);
                                    }}
                                >
                                    {setup ? 'View forecast' : 'Edit inputs'}
                                </button>
                                {canEdit && (
                                    <button
                                        className="cf-primary"
                                        disabled={busy || what || (!changed && !!scenario)}
                                        onClick={save}
                                    >
                                        Save forecast
                                    </button>
                                )}
                            </div>
                        </section>
                        {setup ? (
                            <Setup
                                {...{ draft, edit, name, step, setStep, api, base, errors }}
                                setName={(v) => {
                                    setName(v);
                                    setChanged(true);
                                }}
                                quickbooks={context.quickbooks_available}
                                accounts={context.accounts || []}
                                debts={context.debts || []}
                                finish={() => {
                                    if (ready()) setSetup(false);
                                }}
                                back={() => {
                                    setSetup(false);
                                }}
                            />
                        ) : (
                            <>
                                <nav className="cf-nav" aria-label="Forecast views">
                                    {tabs.map((t) => (
                                        <button
                                            key={t}
                                            aria-current={t === tab ? 'page' : undefined}
                                            onClick={() => selectTab(t)}
                                        >
                                            {t}
                                        </button>
                                    ))}
                                </nav>
                                {tab === 'Budget and allocations' ? (
                                    <AllocationBudget
                                        {...{ draft, baseline, edit, busy }}
                                        saved={!!scenario && !changed}
                                        canApply={canEdit && !!scenario && !changed}
                                        budgetUrl={context.budget_url}
                                        submit={applyBudget}
                                        nativeApplied={applied}
                                    />
                                ) : !outcome ? (
                                    <div className="cf-panel cf-content">
                                        <h2>Review forecast inputs</h2>
                                        <ul>
                                            {projection.errors.map((s, i) => (
                                                <li key={i}>{s}</li>
                                            ))}
                                        </ul>
                                        <button className="cf-button" onClick={() => setSetup(true)}>
                                            Edit inputs
                                        </button>
                                    </div>
                                ) : (
                                    <>
                                        {tab === 'Runway' && (
                                            <>
                                                <div className="cf-line cf-space">
                                                    <div>
                                                        <h2>{name}</h2>
                                                        <p>
                                                            {monthText(draft.months[0].month)} –{' '}
                                                            {monthText(draft.months.at(-1).month)} ·{' '}
                                                            {context.currency}
                                                        </p>
                                                    </div>
                                                    <button
                                                        className="cf-button"
                                                        onClick={() => {
                                                            setWhat(!what);
                                                            setTweak({ receipts: 0, payroll: 0 });
                                                        }}
                                                    >
                                                        {what ? 'Close what-if' : 'Try a what-if'}
                                                    </button>
                                                </div>
                                                {what && (
                                                    <section className="cf-panel cf-content">
                                                        <h3>What-if preview</h3>
                                                        <div className="cf-fields">
                                                            <label>
                                                                Change in future receipts (%)
                                                                <Numeric
                                                                    label="Change in receipts percent"
                                                                    min={-100}
                                                                    value={tweak.receipts}
                                                                    onChange={(v) =>
                                                                        setTweak((x) => ({ ...x, receipts: v }))
                                                                    }
                                                                />
                                                            </label>
                                                            <label>
                                                                Change in monthly payroll
                                                                <Numeric
                                                                    label="Change in monthly payroll"
                                                                    min={null}
                                                                    value={tweak.payroll}
                                                                    onChange={(v) =>
                                                                        setTweak((x) => ({ ...x, payroll: v }))
                                                                    }
                                                                />
                                                            </label>
                                                            <label>
                                                                One-time payroll cost including tax
                                                                <Numeric
                                                                    label="One-time payroll cost including tax"
                                                                    value={tweak.oneTime || 0}
                                                                    min={null}
                                                                    onChange={(v) =>
                                                                        setTweak((x) => ({ ...x, oneTime: v }))
                                                                    }
                                                                />
                                                            </label>
                                                            <label>
                                                                One-time payment month
                                                                <select
                                                                    value={tweak.month || draft.months[0].month}
                                                                    onChange={(e) =>
                                                                        setTweak((x) => ({
                                                                            ...x,
                                                                            month: e.target.value,
                                                                        }))
                                                                    }
                                                                >
                                                                    {draft.months.map((m) => (
                                                                        <option key={m.month} value={m.month}>
                                                                            {monthText(m.month)}
                                                                        </option>
                                                                    ))}
                                                                </select>
                                                            </label>
                                                            {draft.accounts.filter((a) => a.role === 'payroll')
                                                                .length > 1 && (
                                                                <label>
                                                                    Payroll account
                                                                    <select
                                                                        value={
                                                                            tweak.payrollId ||
                                                                            draft.accounts.find(
                                                                                (a) => a.role === 'payroll'
                                                                            ).id
                                                                        }
                                                                        onChange={(e) =>
                                                                            setTweak((x) => ({
                                                                                ...x,
                                                                                payrollId: e.target.value,
                                                                            }))
                                                                        }
                                                                    >
                                                                        {draft.accounts
                                                                            .filter((a) => a.role === 'payroll')
                                                                            .map((a) => (
                                                                                <option key={a.id} value={a.id}>
                                                                                    {a.name}
                                                                                </option>
                                                                            ))}
                                                                    </select>
                                                                </label>
                                                            )}
                                                            <div>
                                                                <small>Change in ending cash</small>
                                                                <strong>
                                                                    {cash(
                                                                        roundDelta(
                                                                            outcome.endingCash,
                                                                            baseProjection.summary?.endingCash
                                                                        )
                                                                    )}
                                                                </strong>
                                                            </div>
                                                        </div>
                                                        <button
                                                            className="cf-button"
                                                            onClick={() => {
                                                                setDraft(preview);
                                                                setChanged(true);
                                                                setWhat(false);
                                                                setTweak({ receipts: 0, payroll: 0 });
                                                            }}
                                                        >
                                                            Use these assumptions
                                                        </button>
                                                    </section>
                                                )}
                                                <Stats
                                                    items={[
                                                        ['Ending cash', cash(outcome.endingCash)],
                                                        ['Lowest month-end cash', cash(outcome.minimumCash)],
                                                        [
                                                            'First unfunded month',
                                                            outcome.firstShortfall
                                                                ? monthText(outcome.firstShortfall)
                                                                : 'None in forecast',
                                                        ],
                                                    ]}
                                                />
                                                <Runway
                                                    inputs={preview}
                                                    projection={projection}
                                                    baseline={what ? baseProjection : null}
                                                />
                                                {draft.notes && (
                                                    <details className="cf-inset">
                                                        <summary>Forecast assumptions</summary>
                                                        <p className="cf-notes">{draft.notes}</p>
                                                    </details>
                                                )}
                                            </>
                                        )}
                                        {tab === 'Operating costs' && (
                                            <Costs inputs={draft} projection={projection} edit={edit} />
                                        )}
                                        {tab === 'Debt' && (
                                            <Debt
                                                draft={draft}
                                                edit={edit}
                                                projection={projection}
                                                setup={() => {
                                                    setSetup(true);
                                                    setStep(2);
                                                }}
                                            />
                                        )}
                                        {!!notices.length && (
                                            <aside className="cf-inset">
                                                <h3>Incomplete source information</h3>
                                                <ul>
                                                    {notices.map((n, i) => (
                                                        <li key={i}>{n}</li>
                                                    ))}
                                                </ul>
                                            </aside>
                                        )}
                                    </>
                                )}
                            </>
                        )}
                    </fieldset>
                </>
            )}
        </>
    );
}
function roundDelta(a, b) {
    return typeof b === 'number' ? Math.round((a - b) * 100) / 100 : null;
}
if (host) createRoot(host).render(<App />);
