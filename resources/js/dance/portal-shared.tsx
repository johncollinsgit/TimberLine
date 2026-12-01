import type { CampSchedule } from "./portal-data";
import React from "react";
import {
    programs,
    sessions,
    type DanceRegistration,
    type DanceStatus,
} from "./portal-data";

export type Registration = DanceRegistration;
export type RegistrationStatus = DanceStatus;

export const statusNames: Record<RegistrationStatus, string> = {
    requested: "Awaiting review",
    confirmed: "Confirmed",
    interested: "Interest received",
    waitlisted: "On the waitlist",
    cancelled: "Cancelled",
    declined: "Declined",
    contacted: "Contacted",
};

export function programTitle(id: string) {
    return programs.find((program) => program.id === id)?.title ?? id;
}

export function sessionLabel(id: string | null) {
    return sessions.find((session) => session.id === id)?.label ?? "";
}

export class PortalError extends Error {
    constructor(
        public status: number,
        message: string,
    ) {
        super(message);
    }
}

export async function api<T>(path: string, body?: unknown): Promise<T> {
    const response = await fetch(path, {
        method: body === undefined ? "GET" : "POST",
        headers: {
            Accept: "application/json",
            ...(body === undefined
                ? {}
                : {
                      "Content-Type": "application/json",
                      "X-CSRF-TOKEN": csrfToken(),
                  }),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
        credentials: "same-origin",
        cache: "no-store",
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || data === null) {
        if (response.status === 401 || response.status === 419) {
            throw new PortalError(
                response.status,
                "Your sign-in has expired. Reload this page to sign in again.",
            );
        }
        const problem = data as {
            error?: string;
            message?: string;
            errors?: Record<string, string[]>;
        } | null;
        const message =
            Object.values(problem?.errors || {}).flat()[0] ||
            problem?.error ||
            problem?.message ||
            "The studio could not load this information. Please try again.";
        throw new PortalError(response.status, message);
    }
    return data as T;
}

export function errorText(error: unknown) {
    return error instanceof Error
        ? error.message
        : "The connection was interrupted. Please try again.";
}

function csrfToken() {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content || ""
    );
}

export function PortalAccount({ email }: { email: string }) {
    return (
        <div className="portal-account">
            <span>{email}</span>
            <form method="POST" action="/family/sign-out">
                <input type="hidden" name="_token" value={csrfToken()} />
                <button className="portal-link">Sign out</button>
            </form>
        </div>
    );
}

export function Status({ status }: { status: RegistrationStatus }) {
    return (
        <span className={"portal-status portal-status-" + status}>
            {statusNames[status]}
        </span>
    );
}

export function campDate(value: string) {
    return new Date(value + "T12:00:00Z").toLocaleDateString("en-US", {
        month: "long",
        day: "numeric",
        year: "numeric",
        timeZone: "UTC",
    });
}

export function campRequestNotice(camp: CampSchedule): string {
    if (!camp.startDate)
        return "Dates are pending. Families can send their interest.";
    const start = "The camp start date is " + campDate(camp.startDate) + ". ";
    if (!camp.open) {
        return (
            start +
            (camp.deadline
                ? "The request deadline was " + campDate(camp.deadline) + "."
                : "Requests for this camp have ended.")
        );
    }
    return (
        start +
        (camp.deadline
            ? "Request a place by " +
              campDate(camp.deadline) +
              " for Tina to review."
            : "Tina is accepting requests for review. The sign-up deadline is unconfirmed.")
    );
}
