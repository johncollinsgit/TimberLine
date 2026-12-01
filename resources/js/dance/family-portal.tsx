import React, { useEffect, useRef, useState, type FormEvent } from "react";
import { programs, sessions, type CampSchedule } from "./portal-data";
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
const steps = ["Family details", "Class selection", "Review"];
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
    const [program, setProgram] = useState<string>(initialProgram);
    const [session, setSession] = useState(
        sessions.find((item) => item.id === sessionId)?.id || "",
    );
    const [contact, setContact] = useState({ name: "", phone: "" });
    const [dancers, setDancers] = useState<FormDancer[]>([blankDancer()]);
    const nextKey = useRef(1);
    const [notice, setNotice] = useState("");
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);
    const [cancelId, setCancelId] = useState("");
    const sectionTitle = useRef<HTMLHeadingElement>(null);
    const selectedProgram = programs.find((entry) => entry.id === program);
    const tuesday = program === "tuesday-family";
    const selectedPeriod = sessions.find((item) => item.id === session);
    const selectedSession = availability.find((item) => item.id === session);
    const selectedCamp = camps.find((item) => item.programId === program);
    const isCamp = program.startsWith("camp-");
    const campClosed = Boolean(selectedCamp?.startDate && !selectedCamp.open);
    const datedCamp = Boolean(selectedCamp?.startDate && selectedCamp.open);
    const enrollment = isCamp
        ? datedCamp
        : selectedProgram?.kind === "registration";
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
                setView(
                    initialProgram || !data.registrations.length
                        ? "form"
                        : "account",
                );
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
    }, [initialProgram, retry]);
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
        setProgram("");
        setSession("");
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
    function nextStep(event: FormEvent) {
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
        if (step === 1) {
            if (isCamp && (!selectedCamp || campClosed)) {
                setError(
                    !selectedCamp
                        ? "Refresh camp details to check registration availability."
                        : "Registration has closed for this camp.",
                );
                return;
            }
            const limit = tuesday ? selectedPeriod : selectedProgram;
            if (limit) {
                const { minimumAge = 0, maximumAge = 120 } = limit;
                if (
                    dancers.some(
                        ({ age }) =>
                            Number(age) < minimumAge ||
                            Number(age) > maximumAge,
                    )
                ) {
                    setError(
                        "This selection is for " +
                            limit.ages.toLowerCase() +
                            ". Choose another class or submit separate requests for siblings in different age groups.",
                    );
                    return;
                }
            }
        }
        goTo(step + 1);
    }
    async function submitRequest(event: FormEvent) {
        event.preventDefault();
        if (!family || busy) return;
        setBusy(true);
        setError("");
        try {
            const { registration } = await api<{ registration: Registration }>(
                "/dance/api/family",
                {
                    programId: program,
                    ...(isCamp
                        ? { campStartDate: selectedCamp?.startDate ?? null }
                        : {}),
                    ...(tuesday ? { sessionId: session } : {}),
                    parentName: contact.name.trim(),
                    phone: contact.phone.trim(),
                    dancers: dancers.map((dancer) => ({
                        name: dancer.name.trim(),
                        age: Number(dancer.age),
                    })),
                },
            );
            setFamily({
                ...family,
                registrations: [
                    registration,
                    ...family.registrations.filter(
                        (entry) => entry.id !== registration.id,
                    ),
                ],
            });
            setNotice(
                registration.status === "interested"
                    ? "Tina has received your interest in " +
                          programTitle(program) +
                          "."
                    : registration.status === "waitlisted"
                      ? "Your family has joined the waitlist for " +
                        sessionLabel(registration.sessionId) +
                        "."
                      : "Your registration request is in. You can follow its status here.",
            );
            showAccount();
            if (window.location.search)
                window.history.replaceState(null, "", "/family");
            void refreshAvailability();
        } catch (err) {
            setError(errorText(err));
            if (isCamp) {
                setStep(1);
                void refreshAvailability();
                focusHeading();
            }
        } finally {
            setBusy(false);
        }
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
    const requestLabel = tuesday
        ? selectedSession?.available === 0
            ? "Join waitlist"
            : "Request registration"
        : enrollment
          ? "Request registration"
          : "Send interest";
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
                                    New registration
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
                        {notice && view === "account" && (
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
                                        <label>
                                            Class or camp
                                            <select
                                                required
                                                value={program}
                                                onChange={(e) => {
                                                    setProgram(e.target.value);
                                                    setSession("");
                                                    setError("");
                                                }}
                                            >
                                                <option value="">
                                                    Select a program
                                                </option>
                                                {programs.map((entry) => (
                                                    <option
                                                        key={entry.id}
                                                        value={entry.id}
                                                    >
                                                        {entry.title}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        {selectedProgram && (
                                            <div className="portal-program-facts">
                                                <p>
                                                    {
                                                        selectedProgram.description
                                                    }
                                                </p>
                                                <dl className="portal-review">
                                                    <div>
                                                        <dt>Age or level</dt>
                                                        <dd>
                                                            {
                                                                selectedProgram.ages
                                                            }
                                                        </dd>
                                                    </div>
                                                    {selectedProgram.schedule &&
                                                        !selectedCamp?.startDate && (
                                                            <div>
                                                                <dt>
                                                                    Schedule
                                                                </dt>
                                                                <dd>
                                                                    {
                                                                        selectedProgram.schedule
                                                                    }
                                                                </dd>
                                                            </div>
                                                        )}
                                                    {selectedProgram.priceLabel && (
                                                        <div>
                                                            <dt>Tuition</dt>
                                                            <dd>
                                                                {
                                                                    selectedProgram.priceLabel
                                                                }
                                                            </dd>
                                                        </div>
                                                    )}
                                                </dl>
                                            </div>
                                        )}
                                        {tuesday && (
                                            <fieldset>
                                                <legend>Tuesday session</legend>
                                                {sessions.map((item) => {
                                                    const places =
                                                        availability.find(
                                                            (entry) =>
                                                                entry.id ===
                                                                item.id,
                                                        );
                                                    return (
                                                        <label
                                                            className="portal-radio"
                                                            key={item.id}
                                                        >
                                                            <input
                                                                required
                                                                type="radio"
                                                                name="session"
                                                                value={item.id}
                                                                checked={
                                                                    session ===
                                                                    item.id
                                                                }
                                                                onChange={() =>
                                                                    setSession(
                                                                        item.id,
                                                                    )
                                                                }
                                                            />
                                                            <span>
                                                                <b>
                                                                    {item.label}
                                                                </b>
                                                                <small>
                                                                    {item.ages}
                                                                </small>
                                                                {places && (
                                                                    <small>
                                                                        {places.available
                                                                            ? places.available +
                                                                              (places.available ===
                                                                              1
                                                                                  ? " family place available"
                                                                                  : " family places available")
                                                                            : "Session full · waitlist available"}
                                                                    </small>
                                                                )}
                                                            </span>
                                                        </label>
                                                    );
                                                })}
                                            </fieldset>
                                        )}
                                        {isCamp &&
                                            selectedCamp?.startDate &&
                                            selectedCamp.deadline && (
                                                <p className="portal-notice">
                                                    Camp begins{" "}
                                                    {campDate(
                                                        selectedCamp.startDate,
                                                    )}
                                                    .{" "}
                                                    {selectedCamp.open
                                                        ? "Register by "
                                                        : "Registration closed on "}
                                                    {campDate(
                                                        selectedCamp.deadline,
                                                    )}
                                                    .
                                                </p>
                                            )}
                                        {isCamp && !selectedCamp && (
                                            <div className="portal-notice">
                                                Camp availability is
                                                unavailable.{" "}
                                                <button
                                                    type="button"
                                                    className="portal-link"
                                                    onClick={() => {
                                                        void refreshAvailability();
                                                    }}
                                                >
                                                    Refresh camp details
                                                </button>
                                            </div>
                                        )}
                                        {selectedProgram &&
                                            !enrollment &&
                                            (!isCamp ||
                                                (selectedCamp &&
                                                    !selectedCamp.startDate)) && (
                                                <p className="portal-notice">
                                                    Send Tina your interest in
                                                    this program. Your family
                                                    can review the status here
                                                    as class dates are arranged.
                                                </p>
                                            )}
                                        <div className="portal-actions">
                                            <button
                                                type="button"
                                                className="portal-button portal-secondary"
                                                onClick={() => goTo(0)}
                                            >
                                                Back
                                            </button>
                                            <button
                                                className="portal-button"
                                                disabled={
                                                    campClosed ||
                                                    (isCamp && !selectedCamp)
                                                }
                                            >
                                                Review request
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
                                            <div>
                                                <dt>Program</dt>
                                                <dd>
                                                    {programTitle(program)}
                                                    {tuesday ? (
                                                        <>
                                                            <br />
                                                            {sessionLabel(
                                                                session,
                                                            )}
                                                        </>
                                                    ) : selectedProgram?.schedule &&
                                                      !isCamp ? (
                                                        <>
                                                            <br />
                                                            {
                                                                selectedProgram.schedule
                                                            }
                                                        </>
                                                    ) : null}
                                                    {selectedCamp?.startDate && (
                                                        <>
                                                            <br />
                                                            Starts{" "}
                                                            {campDate(
                                                                selectedCamp.startDate,
                                                            )}
                                                        </>
                                                    )}
                                                </dd>
                                            </div>
                                            {selectedProgram?.priceLabel && (
                                                <div>
                                                    <dt>Tuition</dt>
                                                    <dd>
                                                        {
                                                            selectedProgram.priceLabel
                                                        }
                                                    </dd>
                                                </div>
                                            )}
                                        </dl>
                                        <p className="portal-hint">
                                            {tuesday
                                                ? "Tina reviews requests before confirming a place. Families can join the waitlist when a session fills."
                                                : enrollment
                                                  ? "Tina reviews your request before confirming your dancers’ places."
                                                  : "This sends your family’s interest to Tina for follow-up."}
                                        </p>
                                        <div className="portal-actions">
                                            <button
                                                type="button"
                                                className="portal-button portal-secondary"
                                                disabled={busy}
                                                onClick={() => goTo(1)}
                                            >
                                                Back
                                            </button>
                                            <button
                                                className="portal-button"
                                                disabled={busy}
                                            >
                                                {busy
                                                    ? "Submitting…"
                                                    : requestLabel}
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
