import React, { useEffect, useRef, useState, type FormEvent } from "react";
import {
    ClassCard,
    choices,
    eligible,
    matches,
    type Pick,
    type SavedCart,
    type Choice,
} from "./class-cards";
import { programs, type CampSchedule } from "./portal-data";
import {
    api,
    campDate,
    errorText,
    PortalAccount,
    programTitle,
    sessionLabel,
    Status,
    type Registration,
} from "./portal-shared";

type Household = {
    cart: SavedCart | null;
    revision: string;
    user: { name: string; email: string; isAdmin: boolean };
    registrations: Registration[];
};
type Availability = {
    id: string;
    label: string;
    available: number;
    capacity: number;
};
type FormDancer = { key: number; name: string; age: string };
const steps = ["Family details", "Class selection", "Your cart"];
const closed = ["cancelled", "declined"];
const blankDancer = (): FormDancer => ({ key: 0, name: "", age: "" });

export function FamilyPortal({
    programId,
    sessionId,
}: {
    programId: string;
    sessionId: string;
}) {
    const initialProgram =
        programs.find((program) => program.id === programId)?.id ?? "";
    const [family, setFamily] = useState<Household | null>(null);
    const [loading, setLoading] = useState(true);
    const [retry, setRetry] = useState(0);
    const [availability, setAvailability] = useState<Availability[]>([]);
    const [camps, setCamps] = useState<CampSchedule[]>([]);
    const [view, setView] = useState<"account" | "form">("account");
    const [step, setStep] = useState(0);
    const [picks, setPicks] = useState<Pick[]>([]);
    const [revision, setRevision] = useState("");
    const [contact, setContact] = useState({ name: "", phone: "" });
    const [dancers, setDancers] = useState<FormDancer[]>([blankDancer()]);
    const nextKey = useRef(1);
    const [notice, setNotice] = useState("");
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);
    const [cancelId, setCancelId] = useState("");
    const sectionTitle = useRef<HTMLHeadingElement>(null);
    const selected = choices.filter((c) => picks.some((p) => matches(c, p)));
    function toggleChoice(c: Choice) {
        setError("");
        setNotice("");
        const picked = picks.find((p) => matches(c, p));
        setPicks(
            picked
                ? picks.filter((p) => p !== picked)
                : [
                      ...picks,
                      {
                          programId: c.id,
                          sessionId: c.sessionId,
                          campStartDate: null,
                          dancerKeys: dancers
                              .filter((d) => eligible(c, d))
                              .map((d) => d.key),
                      },
                  ],
        );
    }
    const refreshAvailability = () =>
        api<{ sessions: Availability[]; camps: CampSchedule[] }>(
            "/dance/api/availability",
        )
            .then((result) => {
                setAvailability(result.sessions);
                setCamps(result.camps);
            })
            .catch(() => {
                setAvailability([]);
                setCamps([]);
            });

    useEffect(() => {
        let active = true;
        setLoading(true);
        setError("");
        api<Household>("/dance/api/family")
            .then((data) => {
                if (!active) return;
                setFamily(data);
                const last = data.registrations[0];
                setContact({
                    name:
                        last?.parentName ||
                        (data.user.name !== data.user.email
                            ? data.user.name
                            : ""),
                    phone: last?.phone || "",
                });
                const previousDancers = last?.dancers.map((dancer, key) => ({
                    key,
                    name: dancer.name,
                    age: String(dancer.age),
                }));
                if (previousDancers?.length) {
                    setDancers(previousDancers);
                    nextKey.current = previousDancers.length;
                }
                setRevision(data.revision);
                if (data.cart) {
                    const cart = data.cart;
                    setContact({ name: cart.parentName, phone: cart.phone });
                    setDancers(
                        cart.dancers.map((d) => ({ ...d, age: String(d.age) })),
                    );
                    nextKey.current =
                        Math.max(0, ...cart.dancers.map((d) => d.key)) + 1;
                    setPicks(cart.items);
                    setStep(cart.items.length ? 2 : 1);
                    setView("form");
                } else {
                    const linked = choices.find(
                        (c) =>
                            c.id === initialProgram &&
                            c.sessionId === (sessionId || "") &&
                            !c.external,
                    );
                    if (linked)
                        setPicks([
                            {
                                programId: linked.id,
                                sessionId: linked.sessionId,
                                campStartDate: null,
                                dancerKeys: (
                                    previousDancers ?? [blankDancer()]
                                ).map((d) => d.key),
                            },
                        ]);
                    setView(
                        initialProgram || !data.registrations.length
                            ? "form"
                            : "account",
                    );
                }
            })
            .catch((err) => {
                if (active) setError(errorText(err));
            })
            .finally(() => {
                if (active) setLoading(false);
            });
        return () => {
            active = false;
        };
    }, [initialProgram, sessionId, retry]);
    useEffect(() => {
        void refreshAvailability();
    }, []);

    function focusHeading() {
        requestAnimationFrame(() => sectionTitle.current?.focus());
    }
    function goTo(next: number) {
        setStep(next);
        setError("");
        focusHeading();
    }
    function startRegistration() {
        setView("form");
        if (family?.cart) {
            setView("form");
            goTo(2);
            return;
        }
        setPicks([]);
        setCancelId("");
        setNotice("");
        goTo(0);
        void refreshAvailability();
    }
    function showAccount() {
        setView("account");
        setError("");
        setCancelId("");
        focusHeading();
    }
    function changeDancer(key: number, field: "name" | "age", value: string) {
        setDancers((rows) =>
            rows.map((row) =>
                row.key === key ? { ...row, [field]: value } : row,
            ),
        );
    }
    async function nextStep(event: FormEvent) {
        event.preventDefault();
        if (step === 0) {
            const count = contact.phone.replace(/\D/g, "").length;
            if (count < 7 || count > 15 || /[^0-9+ ().-]/.test(contact.phone)) {
                setError("Enter a phone number with 7 to 15 digits.");
                return;
            }
            if (
                !contact.name.trim() ||
                dancers.some((dancer) => !dancer.name.trim())
            ) {
                setError(
                    "Enter the parent or guardian’s name and each dancer’s name.",
                );
                return;
            }
        }
        if (step === 0) {
            setPicks(
                picks.map((p) => {
                    const choice = choices.find((c) => matches(c, p));
                    return {
                        ...p,
                        dancerKeys: choice
                            ? p.dancerKeys.filter((k) =>
                                  dancers.some(
                                      (d) => d.key === k && eligible(choice, d),
                                  ),
                              )
                            : [],
                    };
                }),
            );
        }
        if (step === 1) {
            if (selectionError()) return;
            if (!(await saveCart(false))) return;
        }
        goTo(step + 1);
    }
    function selectionError() {
        let message = "";
        if (!selected.length) message = "Check at least one class to continue.";
        for (const c of selected) {
            const pick = picks.find((p) => matches(c, p))!;
            const allowed = dancers
                .filter((d) => eligible(c, d))
                .map((d) => d.key);
            if (
                !pick.dancerKeys.length ||
                pick.dancerKeys.some((k) => !allowed.includes(k))
            ) {
                message =
                    "Choose eligible dancers for " +
                    c.title +
                    " (" +
                    c.ages +
                    ").";
                break;
            }
            const camp = camps.find((s) => s.programId === c.id);
            if (
                c.id.startsWith("camp-") &&
                (!camp || (camp.startDate && !camp.open))
            ) {
                message = "Check current availability for " + c.title + ".";
                break;
            }
        }
        setError(message);
        return Boolean(message);
    }
    async function saveCart(announce: boolean, items = picks) {
        if (!family || busy) return false;
        setBusy(true);
        setError("");
        try {
            const cart: SavedCart = {
                parentName: contact.name.trim(),
                phone: contact.phone.trim(),
                dancers: dancers.map((d) => ({
                    ...d,
                    name: d.name.trim(),
                    age: Number(d.age),
                })),
                items: items.map((p) => ({
                    ...p,
                    campStartDate:
                        camps.find((c) => c.programId === p.programId)
                            ?.startDate ?? null,
                })),
            };
            const result = await api<{ revision: string }>(
                "/dance/api/family/cart",
                { ...cart, revision },
            );
            setRevision(result.revision);
            setPicks(cart.items);
            setFamily({ ...family, cart, revision: result.revision });
            if (announce)
                setNotice(
                    "Cart saved. You can return to edit it before submitting.",
                );
            return true;
        } catch (err) {
            setError(errorText(err));
            return false;
        } finally {
            setBusy(false);
        }
    }
    async function submitRequest(event: FormEvent) {
        event.preventDefault();
        if (!family || busy || selectionError()) return;
        setBusy(true);
        setError("");
        try {
            const result = await api<{
                registrations: Registration[];
                revision: string;
            }>("/dance/api/family/checkout", { revision });
            setFamily({
                ...family,
                cart: null,
                revision: result.revision,
                registrations: [
                    ...result.registrations,
                    ...family.registrations,
                ],
            });
            setRevision(result.revision);
            setPicks([]);
            setNotice(
                "Your class requests were submitted. Each status is listed below.",
            );
            showAccount();
            window.history.replaceState(null, "", "/family");
            void refreshAvailability();
        } catch (err) {
            setError(errorText(err));
            setStep(1);
            void refreshAvailability();
            focusHeading();
        } finally {
            setBusy(false);
        }
    }
    function renderCard(c: Choice, review = false) {
        const pick = picks.find((p) => matches(c, p));
        return (
            <ClassCard
                key={c.id + c.sessionId}
                choice={c}
                pick={pick}
                dancers={dancers}
                camp={camps.find((s) => s.programId === c.id)}
                availability={availability.find((s) => s.id === c.sessionId)}
                review={review}
                toggle={() => {
                    if (review) {
                        const remaining = picks.filter((p) => !matches(c, p));
                        void saveCart(false, remaining).then((saved) => {
                            if (saved && !remaining.length) goTo(1);
                        });
                    } else {
                        toggleChoice(c);
                    }
                }}
                assign={(dancerKeys) =>
                    setPicks(
                        picks.map((p) =>
                            p === pick ? { ...p, dancerKeys } : p,
                        ),
                    )
                }
            />
        );
    }
    async function cancel(id: string) {
        if (!family || busy) return;
        setBusy(true);
        setError("");
        try {
            const { registration } = await api<{ registration: Registration }>(
                "/dance/api/family/" + encodeURIComponent(id),
                { action: "cancel" },
            );
            setFamily({
                ...family,
                registrations: family.registrations.map((item) =>
                    item.id === id ? registration : item,
                ),
            });
            setCancelId("");
            setNotice(
                "Your request for " +
                    programTitle(registration.programId) +
                    " has been cancelled.",
            );
            void refreshAvailability();
        } catch (err) {
            setError(errorText(err));
        } finally {
            setBusy(false);
        }
    }
    return (
        <main className="dance-portal portal-page">
            <header className="portal-page-heading">
                <div>
                    <h1>Family registration</h1>
                    <p>Class requests and updates for your dancers.</p>
                </div>
                {family && <PortalAccount email={family.user.email} />}
            </header>
            {loading ? (
                <p role="status" className="portal-notice">
                    Loading your family’s registrations…
                </p>
            ) : !family ? (
                <div className="portal-card">
                    <p role="alert">{error}</p>
                    <button
                        className="portal-button"
                        onClick={() => setRetry(retry + 1)}
                    >
                        Try again
                    </button>
                </div>
            ) : (
                <div className="portal-shell">
                    <aside className="portal-side">
                        {view === "form" ? (
                            <>
                                <h2>Register your dancers</h2>
                                <ol className="portal-steps">
                                    {steps.map((title, i) => (
                                        <li
                                            key={title}
                                            aria-current={
                                                i === step ? "step" : undefined
                                            }
                                        >
                                            <span aria-hidden="true">
                                                {i + 1}
                                            </span>
                                            {title}
                                        </li>
                                    ))}
                                </ol>
                                <button
                                    className="portal-link"
                                    onClick={showAccount}
                                >
                                    View my registrations
                                </button>
                            </>
                        ) : (
                            <>
                                <h2>Your family</h2>
                                <p>{contact.name || family.user.email}</p>
                                <button
                                    className="portal-button"
                                    onClick={startRegistration}
                                >
                                    {family.cart
                                        ? "Open saved cart"
                                        : "New registration"}
                                </button>
                            </>
                        )}
                        {family.user.isAdmin && (
                            <a
                                className="portal-link portal-return"
                                href="/studio"
                            >
                                Open studio management
                            </a>
                        )}
                    </aside>
                    <section className="portal-card">
                        {error && (
                            <p role="alert" className="portal-error">
                                {error}
                            </p>
                        )}
                        {notice && (
                            <p role="status" className="portal-notice">
                                {notice}
                            </p>
                        )}
                        {view === "form" ? (
                            <>
                                <h2 ref={sectionTitle} tabIndex={-1}>
                                    {steps[step]}
                                </h2>
                                {step === 0 && (
                                    <form onSubmit={nextStep}>
                                        <div className="portal-field-grid">
                                            <label>
                                                Parent or guardian name
                                                <input
                                                    required
                                                    autoComplete="name"
                                                    maxLength={100}
                                                    value={contact.name}
                                                    onChange={(e) =>
                                                        setContact({
                                                            ...contact,
                                                            name: e.target
                                                                .value,
                                                        })
                                                    }
                                                />
                                            </label>
                                            <label>
                                                Phone number
                                                <input
                                                    type="tel"
                                                    required
                                                    maxLength={40}
                                                    autoComplete="tel"
                                                    value={contact.phone}
                                                    onChange={(e) =>
                                                        setContact({
                                                            ...contact,
                                                            phone: e.target
                                                                .value,
                                                        })
                                                    }
                                                />
                                            </label>
                                        </div>
                                        {dancers.map((dancer, i) => (
                                            <fieldset key={dancer.key}>
                                                <legend>Dancer {i + 1}</legend>
                                                <div className="portal-field-grid portal-name-age">
                                                    <label>
                                                        Dancer’s name
                                                        <input
                                                            required
                                                            maxLength={100}
                                                            value={dancer.name}
                                                            onChange={(e) =>
                                                                changeDancer(
                                                                    dancer.key,
                                                                    "name",
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                    <label>
                                                        Age in years
                                                        <input
                                                            required
                                                            type="number"
                                                            inputMode="numeric"
                                                            min={0}
                                                            max={120}
                                                            step={1}
                                                            value={dancer.age}
                                                            onChange={(e) =>
                                                                changeDancer(
                                                                    dancer.key,
                                                                    "age",
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                </div>
                                                {dancers.length > 1 && (
                                                    <button
                                                        type="button"
                                                        className="portal-link"
                                                        onClick={() =>
                                                            setDancers((rows) =>
                                                                rows.filter(
                                                                    (row) =>
                                                                        row.key !==
                                                                        dancer.key,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        Remove dancer {i + 1}
                                                    </button>
                                                )}
                                            </fieldset>
                                        ))}
                                        {dancers.length < 20 && (
                                            <button
                                                className="portal-link"
                                                type="button"
                                                onClick={() =>
                                                    setDancers([
                                                        ...dancers,
                                                        {
                                                            ...blankDancer(),
                                                            key: nextKey.current++,
                                                        },
                                                    ])
                                                }
                                            >
                                                Add another dancer
                                            </button>
                                        )}
                                        <div className="portal-actions portal-end">
                                            <button className="portal-button">
                                                Choose a class
                                            </button>
                                        </div>
                                    </form>
                                )}
                                {step === 1 && (
                                    <form onSubmit={nextStep}>
                                        <p>
                                            Check one or more classes, then
                                            choose the dancers attending each
                                            one.
                                        </p>
                                        <div className="class-gallery">
                                            {choices.map((c) => renderCard(c))}
                                        </div>
                                        <div className="portal-actions">
                                            <button
                                                type="button"
                                                className="portal-link"
                                                onClick={() => goTo(0)}
                                            >
                                                Edit family details
                                            </button>
                                            <button
                                                type="button"
                                                className="portal-link"
                                                disabled={busy}
                                                onClick={() =>
                                                    void saveCart(true)
                                                }
                                            >
                                                Save for later
                                            </button>
                                            <button
                                                className="portal-button"
                                                disabled={
                                                    busy || !selected.length
                                                }
                                            >
                                                Review cart ({selected.length})
                                            </button>
                                        </div>
                                    </form>
                                )}
                                {step === 2 && (
                                    <form onSubmit={submitRequest}>
                                        <dl className="portal-review">
                                            <div>
                                                <dt>Parent or guardian</dt>
                                                <dd>
                                                    {contact.name}
                                                    <br />
                                                    {contact.phone}
                                                    <br />
                                                    {family.user.email}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Dancers</dt>
                                                <dd>
                                                    {dancers.map((dancer) => (
                                                        <div key={dancer.key}>
                                                            {dancer.name}, age{" "}
                                                            {dancer.age}
                                                        </div>
                                                    ))}
                                                </dd>
                                            </div>
                                        </dl>
                                        <h3>Selected classes</h3>
                                        <div className="class-gallery cart-gallery">
                                            {selected.map((c) =>
                                                renderCard(c, true),
                                            )}
                                        </div>
                                        <p className="portal-hint">
                                            Your cart is saved. Tina reviews
                                            requests after you submit them.
                                        </p>
                                        <div className="portal-actions">
                                            <button
                                                type="button"
                                                disabled={busy}
                                                className="portal-link"
                                                onClick={() => goTo(1)}
                                            >
                                                Edit cart
                                            </button>
                                            <button
                                                type="button"
                                                disabled={busy}
                                                className="portal-link"
                                                onClick={() => goTo(0)}
                                            >
                                                Edit family
                                            </button>
                                            <button
                                                className="portal-button"
                                                disabled={
                                                    busy || !selected.length
                                                }
                                            >
                                                {busy
                                                    ? "Submitting…"
                                                    : "Submit class requests"}
                                            </button>
                                        </div>
                                    </form>
                                )}
                            </>
                        ) : (
                            <>
                                <h2 ref={sectionTitle} tabIndex={-1}>
                                    Your registrations
                                </h2>
                                {!family.registrations.length && (
                                    <p>
                                        No class requests yet. Start a
                                        registration to add your dancers and
                                        choose a program.
                                    </p>
                                )}
                                <div className="portal-records">
                                    {family.registrations.map((entry) => {
                                        const details = programs.find(
                                            (item) =>
                                                item.id === entry.programId,
                                        );
                                        return (
                                            <article
                                                className="portal-record"
                                                key={entry.id}
                                            >
                                                <div className="portal-record-head">
                                                    <h3>
                                                        {programTitle(
                                                            entry.programId,
                                                        )}
                                                    </h3>
                                                    <Status
                                                        status={entry.status}
                                                    />
                                                </div>
                                                {entry.sessionId && (
                                                    <p>
                                                        {sessionLabel(
                                                            entry.sessionId,
                                                        )}
                                                    </p>
                                                )}
                                                {!entry.sessionId &&
                                                    !entry.programId.startsWith(
                                                        "camp-",
                                                    ) &&
                                                    details?.schedule && (
                                                        <p>
                                                            {details.schedule}
                                                        </p>
                                                    )}
                                                {details?.priceLabel && (
                                                    <p>{details.priceLabel}</p>
                                                )}
                                                {entry.campStartDate && (
                                                    <p>
                                                        Camp starts{" "}
                                                        {campDate(
                                                            entry.campStartDate,
                                                        )}
                                                    </p>
                                                )}
                                                <p>
                                                    {entry.dancers
                                                        .map(
                                                            (dancer) =>
                                                                dancer.name +
                                                                " (age " +
                                                                dancer.age +
                                                                ")",
                                                        )
                                                        .join(", ")}
                                                </p>
                                                {!closed.includes(
                                                    entry.status,
                                                ) &&
                                                    (cancelId === entry.id ? (
                                                        <div className="portal-confirm">
                                                            <p>
                                                                Cancel this
                                                                family request
                                                                for{" "}
                                                                {sessionLabel(
                                                                    entry.sessionId,
                                                                ) ||
                                                                    programTitle(
                                                                        entry.programId,
                                                                    )}
                                                                ?
                                                            </p>
                                                            <div className="portal-inline-actions">
                                                                <button
                                                                    className="portal-button portal-small"
                                                                    disabled={
                                                                        busy
                                                                    }
                                                                    onClick={() =>
                                                                        cancel(
                                                                            entry.id,
                                                                        )
                                                                    }
                                                                >
                                                                    Yes, cancel
                                                                    request
                                                                </button>
                                                                <button
                                                                    className="portal-link"
                                                                    disabled={
                                                                        busy
                                                                    }
                                                                    onClick={() =>
                                                                        setCancelId(
                                                                            "",
                                                                        )
                                                                    }
                                                                >
                                                                    Keep request
                                                                </button>
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        <button
                                                            disabled={busy}
                                                            className="portal-link"
                                                            onClick={() =>
                                                                setCancelId(
                                                                    entry.id,
                                                                )
                                                            }
                                                        >
                                                            Cancel request
                                                        </button>
                                                    ))}
                                            </article>
                                        );
                                    })}
                                </div>
                            </>
                        )}
                    </section>
                </div>
            )}
        </main>
    );
}
