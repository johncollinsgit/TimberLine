import React from "react";
import { programs, sessions, type CampSchedule } from "./portal-data";
import { campDate } from "./portal-shared";

export type CartDancer = { key: number; name: string; age: string };
export type Pick = {
    programId: string;
    sessionId: string;
    campStartDate: string | null;
    dancerKeys: number[];
};
export type SavedCart = {
    parentName: string;
    phone: string;
    dancers: { key: number; name: string; age: number }[];
    items: Pick[];
};
const fallbackPhotos: Record<string, string> = {
    "friday-ultra-minis": "coop-class",
    barclay: "community-tap",
    "coop-early": "coop-class",
    "coop-elementary": "camp-movement",
    "older-girls": "hero-stage",
    "rad-grade-one": "private-lesson",
};
export const choices = programs.flatMap((p) =>
    (p.id === "tuesday-family" ? sessions : [null]).map((slot) => ({
        id: p.id,
        sessionId: slot?.id ?? "",
        title: slot?.label.split(" · ")[0] ?? p.title.split(" · Ages")[0],
        ages: slot?.ages ?? p.ages,
        minimumAge: slot?.minimumAge ?? p.minimumAge,
        maximumAge: slot?.maximumAge ?? p.maximumAge,
        time: slot?.label.split(" · ")[1] ?? p.schedule,
        price: p.priceLabel,
        external: p.registrationUrl,
        image:
            "/dance/images/" +
            (slot?.photo ??
                p.photo ??
                fallbackPhotos[p.id] ??
                (slot ? "private-lesson" : "camp-movement")) +
            ".webp",
        kind: p.kind,
    })),
);
export type Choice = (typeof choices)[number];
export const matches = (c: Choice, p: Pick) =>
    c.id === p.programId && c.sessionId === p.sessionId;
export const eligible = (c: Choice, d: CartDancer) =>
    d.age !== "" &&
    +d.age >= (c.minimumAge ?? 0) &&
    +d.age <= (c.maximumAge ?? 120);
export function ClassCard({
    choice: c,
    pick,
    dancers,
    camp,
    availability,
    review,
    toggle,
    assign,
}: {
    choice: Choice;
    pick?: Pick;
    dancers: CartDancer[];
    camp?: CampSchedule;
    availability?: { capacity: number; available: number };
    review?: boolean;
    toggle: () => void;
    assign: (keys: number[]) => void;
}) {
    const allowed = dancers.filter((d) => eligible(c, d));
    const attending = dancers.filter((d) => pick?.dancerKeys.includes(d.key));
    const isCamp = c.id.startsWith("camp-");
    const closed = Boolean(isCamp && (!camp || (camp.startDate && !camp.open)));
    const titleId = "class-" + c.id + c.sessionId;
    const time = camp?.startDate
        ? camp.startDate === "2026-12-07" && c.id.startsWith("camp-christmas")
            ? "December 7–11, 2026"
            : "Starts " + campDate(camp.startDate)
        : isCamp
          ? "Dates to be announced"
          : c.time;
    return (
        <article className={"class-photo-card" + (pick ? " is-checked" : "")}>
            <div className="class-cover">
                <img src={c.image} alt="" loading={review ? "eager" : "lazy"} />
                {!review && !c.external && (
                    <input
                        type="checkbox"
                        aria-labelledby={titleId}
                        checked={Boolean(pick)}
                        disabled={!pick && (closed || !allowed.length)}
                        onChange={toggle}
                    />
                )}
            </div>
            <div className="class-copy">
                <strong id={titleId}>{c.title}</strong>
                <small>
                    {c.ages} · {time}
                </small>
                {c.price && <small>{c.price}</small>}
                {c.sessionId && (
                    <small>
                        {availability
                            ? availability.available +
                              " of " +
                              availability.capacity +
                              " family places open"
                            : "Up to five families per session"}
                    </small>
                )}
                {isCamp && (
                    <small>
                        {!camp
                            ? "Availability unavailable"
                            : closed
                              ? "Requests closed"
                              : camp.startDate
                                ? "Open for requests"
                                : "Interest list"}
                    </small>
                )}
                {c.external ? (
                    <p>
                        Included with Watershed co-op registration.{" "}
                        <a href={c.external}>Register with Watershed ↗</a>
                    </p>
                ) : review ? (
                    <p>
                        <b>{attending.length} attending</b> ·{" "}
                        {attending.map((d) => d.name).join(", ")}
                    </p>
                ) : (
                    <small>
                        {c.minimumAge !== undefined ||
                        c.maximumAge !== undefined
                            ? allowed.length +
                              " of " +
                              dancers.length +
                              " within the age range"
                            : "Choose attending dancers"}
                    </small>
                )}
                {pick && !review && (
                    <fieldset className="card-dancers">
                        <legend>Dancers attending</legend>
                        {dancers.map((d) => (
                            <label key={d.key}>
                                <input
                                    type="checkbox"
                                    checked={pick.dancerKeys.includes(d.key)}
                                    disabled={!eligible(c, d)}
                                    onChange={(e) =>
                                        assign(
                                            e.target.checked
                                                ? [...pick.dancerKeys, d.key]
                                                : pick.dancerKeys.filter(
                                                      (k) => k !== d.key,
                                                  ),
                                        )
                                    }
                                />
                                {d.name} · age {d.age}
                            </label>
                        ))}
                    </fieldset>
                )}
                {review && (
                    <button
                        type="button"
                        className="portal-link"
                        onClick={toggle}
                    >
                        Remove class
                    </button>
                )}
            </div>
            {!review && !c.external && (
                <button
                    type="button"
                    aria-hidden="true"
                    className="class-hit"
                    aria-label={
                        (pick ? "Deselect " : "Select ") +
                        c.title +
                        " " +
                        c.ages
                    }
                    tabIndex={-1}
                    disabled={!pick && (closed || !allowed.length)}
                    onClick={toggle}
                />
            )}
        </article>
    );
}
