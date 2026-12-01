import React, { useEffect, useState, type FormEvent } from "react";
import {
    programs,
    sessions,
    type CampSchedule,
    type StudioAction,
} from "./portal-data";
import {
    api,
    campDate,
    campRequestNotice,
    errorText,
    PortalAccount,
    PortalError,
    programTitle,
    sessionLabel,
    Status,
    statusNames,
    type Registration,
} from "./portal-shared";

import { FamilyAccess, type FamilyAccessEntry } from "./family-access";

type StudioData = {
    registrations: Registration[];
    camps: CampSchedule[];
    familyAccess: FamilyAccessEntry[];
};
const actionLabels: Record<StudioAction, string> = {
    confirm: "Confirm place",
    contact: "Mark contacted",
    decline: "Decline request",
    cancel: "Cancel registration",
};
function actionsFor(entry: Registration): StudioAction[] {
    switch (entry.status) {
        case "requested":
        case "waitlisted":
            return ["confirm", "decline", "cancel"];
        case "interested":
            return ["contact", "decline", "cancel"];
        case "confirmed":
        case "contacted":
            return ["cancel"];
        default:
            return [];
    }
}
function planningDate(start: string) {
    const [year, month, day] = start.split("-").map(Number);
    const lastDayOfPriorMonth = new Date(
        Date.UTC(year, month - 1, 0),
    ).getUTCDate();
    return new Date(
        Date.UTC(year, month - 2, Math.min(day, lastDayOfPriorMonth)),
    )
        .toISOString()
        .slice(0, 10);
}

function CampSettings({
    camp,
    onSave,
}: {
    camp: CampSchedule;
    onSave: (camp: CampSchedule) => void;
}) {
    const [draft, setDraft] = useState(camp.startDate || "");
    const [deadline, setDeadline] = useState(camp.deadline || "");
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState("");
    useEffect(() => {
        setDraft(camp.startDate || "");
        setDeadline(camp.deadline || "");
    }, [camp.startDate, camp.deadline]);
    async function save(event: FormEvent) {
        event.preventDefault();
        if (busy) return;
        setBusy(true);
        setError("");
        setNotice("");
        try {
            const result = await api<{ camp: CampSchedule }>(
                "/dance/api/studio/camps",
                {
                    programId: camp.programId,
                    startDate: draft || null,
                    deadline: deadline || null,
                },
            );
            onSave(result.camp);
            setNotice("Camp schedule saved.");
        } catch (err) {
            setError(errorText(err));
        } finally {
            setBusy(false);
        }
    }
    return (
        <article className="portal-schedule">
            <h3>{programTitle(camp.programId)}</h3>
            <p>{campRequestNotice(camp)}</p>
            <form onSubmit={save}>
                <label>
                    Camp start date
                    <input
                        type="date"
                        value={draft}
                        onChange={(event) => {
                            setDraft(event.target.value);
                            if (!event.target.value) setDeadline("");
                            setNotice("");
                        }}
                    />
                </label>
                <label>
                    Sign-up deadline (optional)
                    <input
                        type="date"
                        value={deadline}
                        disabled={!draft}
                        onChange={(event) => {
                            setDeadline(event.target.value);
                            setNotice("");
                        }}
                    />
                </label>
                {!camp.startDate && draft && !deadline && (
                    <button
                        type="button"
                        className="portal-link"
                        onClick={() => setDeadline(planningDate(draft))}
                    >
                        Use one month before camp as the deadline
                    </button>
                )}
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
                <button
                    className="portal-button portal-small"
                    disabled={
                        busy ||
                        (draft === (camp.startDate || "") &&
                            deadline === (camp.deadline || ""))
                    }
                >
                    {busy ? "Saving…" : "Save schedule"}
                </button>
            </form>
        </article>
    );
}

export function StudioPortal({ email }: { email: string }) {
    const [data, setData] = useState<StudioData | null>(null);
    const [loading, setLoading] = useState(true);
    const [tab, setTab] = useState<"roster" | "camps" | "access">("roster");
    const [status, setStatus] = useState("");
    const [program, setProgram] = useState("");
    const [session, setSession] = useState("");
    const [error, setError] = useState("");
    const [forbidden, setForbidden] = useState(false);
    const [notice, setNotice] = useState("");
    const [reload, setReload] = useState(0);
    const [busy, setBusy] = useState(false);
    const [decision, setDecision] = useState<{
        id: string;
        action: StudioAction;
    } | null>(null);

    useEffect(() => {
        let active = true;
        setLoading(true);
        setError("");
        api<StudioData>("/dance/api/studio")
            .then((response) => {
                if (active) {
                    setData(response);
                    setForbidden(false);
                }
            })
            .catch((err) => {
                if (!active) return;
                setForbidden(err instanceof PortalError && err.status === 403);
                setData(null);
                setError(errorText(err));
            })
            .finally(() => {
                if (active) setLoading(false);
            });
        return () => {
            active = false;
        };
    }, [reload]);
    async function decide(id: string, action: StudioAction) {
        if (!data || busy) return;
        setBusy(true);
        setError("");
        setNotice("");
        try {
            const { registration } = await api<{ registration: Registration }>(
                "/dance/api/studio/" + encodeURIComponent(id),
                { action },
            );
            setData({
                ...data,
                registrations: data.registrations.map((row) =>
                    row.id === id ? registration : row,
                ),
            });
            setDecision(null);
            setNotice(
                registration.parentName +
                    " · " +
                    statusNames[registration.status],
            );
        } catch (err) {
            setError(errorText(err));
        } finally {
            setBusy(false);
        }
    }

    const filtered =
        data?.registrations.filter(
            (row) =>
                (!status || row.status === status) &&
                (!program || row.programId === program) &&
                (!session || row.sessionId === session),
        ) || [];
    return (
        <main className="dance-portal portal-page">
            <header className="portal-page-heading">
                <div>
                    <h1>Studio management</h1>
                    <p>Family rosters, class requests, and camp dates.</p>
                </div>
                <PortalAccount email={email} />
            </header>
            {loading ? (
                <p role="status" className="portal-notice">
                    Loading studio records…
                </p>
            ) : !data ? (
                <section className="portal-card">
                    {forbidden ? (
                        <>
                            <h2>Studio access required</h2>
                            <p>
                                This account can use the family portal. Studio
                                management requires an authorized staff account.
                            </p>
                            <a className="portal-button" href="/family">
                                Open family portal
                            </a>
                        </>
                    ) : (
                        <>
                            <p className="portal-error" role="alert">
                                {error}
                            </p>
                            <button
                                className="portal-button"
                                onClick={() => setReload(reload + 1)}
                            >
                                Try again
                            </button>
                        </>
                    )}
                </section>
            ) : (
                <div className="portal-shell">
                    <aside className="portal-side">
                        <h2>Studio workspace</h2>
                        <div
                            className="portal-studio-tabs"
                            aria-label="Studio sections"
                        >
                            <button
                                aria-pressed={tab === "roster"}
                                onClick={() => setTab("roster")}
                            >
                                Registration roster
                            </button>
                            <button
                                aria-pressed={tab === "camps"}
                                onClick={() => setTab("camps")}
                            >
                                Camp schedules
                            </button>
                            <button
                                aria-pressed={tab === "access"}
                                onClick={() => setTab("access")}
                            >
                                Family access
                            </button>
                        </div>
                        <a className="portal-link portal-return" href="/family">
                            Open family portal
                        </a>
                    </aside>
                    <section className="portal-card">
                        {tab === "access" ? (
                            <FamilyAccess
                                entries={data.familyAccess}
                                onChange={(entries) =>
                                    setData(
                                        (current) =>
                                            current && {
                                                ...current,
                                                familyAccess: entries,
                                            },
                                    )
                                }
                            />
                        ) : tab === "camps" ? (
                            <>
                                <h2>Camp schedules</h2>
                                <p>
                                    Set the start date to accept requests for
                                    Tina’s review. Add a sign-up deadline when
                                    Tina confirms it.
                                </p>
                                {data.camps.map((camp) => (
                                    <CampSettings
                                        key={camp.programId}
                                        camp={camp}
                                        onSave={(updated) =>
                                            setData(
                                                (current) =>
                                                    current && {
                                                        ...current,
                                                        camps: current.camps.map(
                                                            (row) =>
                                                                row.programId ===
                                                                updated.programId
                                                                    ? updated
                                                                    : row,
                                                        ),
                                                    },
                                            )
                                        }
                                    />
                                ))}
                            </>
                        ) : (
                            <>
                                <h2>Registration roster</h2>
                                <div className="portal-filters">
                                    <label>
                                        Program
                                        <select
                                            value={program}
                                            onChange={(event) => {
                                                setProgram(event.target.value);
                                                setSession("");
                                            }}
                                        >
                                            <option value="">
                                                All programs
                                            </option>
                                            {programs.map((row) => (
                                                <option
                                                    value={row.id}
                                                    key={row.id}
                                                >
                                                    {row.title}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label>
                                        Status
                                        <select
                                            value={status}
                                            onChange={(event) =>
                                                setStatus(event.target.value)
                                            }
                                        >
                                            <option value="">
                                                All statuses
                                            </option>
                                            {Object.entries(statusNames).map(
                                                ([key, label]) => (
                                                    <option
                                                        value={key}
                                                        key={key}
                                                    >
                                                        {label}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </label>
                                    {program === "tuesday-family" && (
                                        <label>
                                            Tuesday session
                                            <select
                                                value={session}
                                                onChange={(event) =>
                                                    setSession(
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Both sessions
                                                </option>
                                                {sessions.map((row) => (
                                                    <option
                                                        key={row.id}
                                                        value={row.id}
                                                    >
                                                        {row.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    )}
                                </div>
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
                                <div className="portal-record-head">
                                    <p className="portal-count">
                                        {filtered.length}{" "}
                                        {filtered.length === 1
                                            ? "request"
                                            : "requests"}
                                    </p>
                                    <button
                                        className="portal-link"
                                        disabled={busy}
                                        onClick={() => {
                                            setDecision(null);
                                            setReload(reload + 1);
                                        }}
                                    >
                                        Refresh roster
                                    </button>
                                </div>
                                {!filtered.length && (
                                    <p>
                                        {data.registrations.length
                                            ? "No requests match these filters."
                                            : "Family requests will appear here when they arrive."}
                                    </p>
                                )}
                                <div className="portal-records">
                                    {filtered.map((row) => (
                                        <article
                                            className="portal-record"
                                            key={row.id}
                                        >
                                            <div className="portal-record-head">
                                                <h3>{row.parentName}</h3>
                                                <Status status={row.status} />
                                            </div>
                                            <p>
                                                <b>
                                                    {programTitle(
                                                        row.programId,
                                                    )}
                                                </b>
                                                {row.sessionId && (
                                                    <>
                                                        <br />
                                                        {sessionLabel(
                                                            row.sessionId,
                                                        )}
                                                    </>
                                                )}
                                                {row.campStartDate && (
                                                    <>
                                                        <br />
                                                        Starts{" "}
                                                        {campDate(
                                                            row.campStartDate,
                                                        )}
                                                    </>
                                                )}
                                            </p>
                                            <p>
                                                {row.dancers
                                                    .map(
                                                        (dancer) =>
                                                            dancer.name +
                                                            " (age " +
                                                            dancer.age +
                                                            ")",
                                                    )
                                                    .join(", ")}
                                            </p>
                                            <details>
                                                <summary>
                                                    Contact and request details
                                                </summary>
                                                <p>
                                                    <a
                                                        href={
                                                            "mailto:" +
                                                            row.email
                                                        }
                                                    >
                                                        {row.email}
                                                    </a>
                                                    <br />
                                                    <a
                                                        href={
                                                            "tel:" +
                                                            row.phone.replace(
                                                                /[^+\d]/g,
                                                                "",
                                                            )
                                                        }
                                                    >
                                                        {row.phone}
                                                    </a>
                                                </p>
                                                <p>
                                                    Received{" "}
                                                    {new Date(
                                                        row.createdAt,
                                                    ).toLocaleDateString(
                                                        "en-US",
                                                        {
                                                            month: "long",
                                                            day: "numeric",
                                                            year: "numeric",
                                                            timeZone:
                                                                "America/New_York",
                                                        },
                                                    )}
                                                </p>
                                            </details>
                                            {decision?.id === row.id ? (
                                                <div className="portal-confirm">
                                                    <p>
                                                        {
                                                            actionLabels[
                                                                decision.action
                                                            ]
                                                        }{" "}
                                                        for {row.parentName}?
                                                    </p>
                                                    <div className="portal-inline-actions">
                                                        <button
                                                            className="portal-button portal-small"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                decide(
                                                                    row.id,
                                                                    decision.action,
                                                                )
                                                            }
                                                        >
                                                            {busy
                                                                ? "Saving…"
                                                                : actionLabels[
                                                                      decision
                                                                          .action
                                                                  ]}
                                                        </button>
                                                        <button
                                                            disabled={busy}
                                                            className="portal-link"
                                                            onClick={() =>
                                                                setDecision(
                                                                    null,
                                                                )
                                                            }
                                                        >
                                                            Go back
                                                        </button>
                                                    </div>
                                                </div>
                                            ) : (
                                                !!actionsFor(row).length && (
                                                    <div className="portal-inline-actions">
                                                        {actionsFor(row).map(
                                                            (action) => (
                                                                <button
                                                                    className={
                                                                        action ===
                                                                            "confirm" ||
                                                                        action ===
                                                                            "contact"
                                                                            ? "portal-button portal-small"
                                                                            : "portal-link"
                                                                    }
                                                                    disabled={
                                                                        busy
                                                                    }
                                                                    key={action}
                                                                    onClick={() => {
                                                                        setDecision(
                                                                            {
                                                                                id: row.id,
                                                                                action,
                                                                            },
                                                                        );
                                                                        setError(
                                                                            "",
                                                                        );
                                                                        setNotice(
                                                                            "",
                                                                        );
                                                                    }}
                                                                >
                                                                    {
                                                                        actionLabels[
                                                                            action
                                                                        ]
                                                                    }
                                                                </button>
                                                            ),
                                                        )}
                                                    </div>
                                                )
                                            )}
                                        </article>
                                    ))}
                                </div>
                            </>
                        )}
                    </section>
                </div>
            )}
        </main>
    );
}
