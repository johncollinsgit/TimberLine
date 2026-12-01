import React, { useState, type FormEvent } from "react";
import { api, errorText } from "./portal-shared";

export type FamilyAccessEntry = { email: string };

export function FamilyAccess({
    entries,
    onChange,
}: {
    entries: FamilyAccessEntry[];
    onChange: (entries: FamilyAccessEntry[]) => void;
}) {
    const [email, setEmail] = useState("");
    const [revoke, setRevoke] = useState("");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");
    const [notice, setNotice] = useState("");
    async function update(address: string, action: "grant" | "revoke") {
        if (busy) return;
        setBusy(true);
        setError("");
        setNotice("");
        try {
            const result = await api<{ familyAccess: FamilyAccessEntry[] }>(
                "/dance/api/studio/families",
                { email: address, action },
            );
            onChange(result.familyAccess);
            setEmail("");
            setRevoke("");
            setNotice(
                action === "grant"
                    ? "Family access granted to " + address + "."
                    : "Family access revoked for " + address + ".",
            );
        } catch (err) {
            setError(errorText(err));
        } finally {
            setBusy(false);
        }
    }
    function grant(event: FormEvent) {
        event.preventDefault();
        void update(email.trim(), "grant");
    }
    return (
        <>
            <h2>Family access</h2>
            <p>
                Grant parents access to the family portal using the email on
                their verified Everbranch account.
            </p>
            {error && (
                <p className="portal-error" role="alert">
                    {error}
                </p>
            )}
            {notice && (
                <p className="portal-notice" role="status">
                    {notice}
                </p>
            )}
            <form onSubmit={grant} className="portal-access-form">
                <label>
                    Family email
                    <input
                        required
                        type="email"
                        maxLength={254}
                        autoComplete="off"
                        value={email}
                        onChange={(event) => setEmail(event.target.value)}
                    />
                </label>
                <button className="portal-button" disabled={busy}>
                    Grant access
                </button>
            </form>
            <h3 className="portal-access-title">Families with access</h3>
            {entries.length ? (
                <ul className="portal-access-list">
                    {entries.map((row) => (
                        <li key={row.email}>
                            <div className="portal-record-head">
                                <span>{row.email}</span>
                                {revoke !== row.email && (
                                    <button
                                        className="portal-link"
                                        disabled={busy}
                                        onClick={() => {
                                            setRevoke(row.email);
                                            setError("");
                                            setNotice("");
                                        }}
                                    >
                                        Revoke access
                                    </button>
                                )}
                            </div>
                            {revoke === row.email && (
                                <div className="portal-confirm">
                                    <p>
                                        Revoke family portal access for{" "}
                                        {row.email}?
                                    </p>
                                    <div className="portal-inline-actions">
                                        <button
                                            className="portal-button portal-small"
                                            disabled={busy}
                                            onClick={() =>
                                                update(row.email, "revoke")
                                            }
                                        >
                                            Yes, revoke access
                                        </button>
                                        <button
                                            className="portal-link"
                                            disabled={busy}
                                            onClick={() => setRevoke("")}
                                        >
                                            Keep access
                                        </button>
                                    </div>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p>No families have been granted access yet.</p>
            )}
        </>
    );
}
