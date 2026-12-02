export type DanceDancer = { name: string; age: number };
export type DanceStatus =
    | "requested"
    | "interested"
    | "contacted"
    | "confirmed"
    | "waitlisted"
    | "cancelled"
    | "declined";
export type StudioAction = "confirm" | "contact" | "decline" | "cancel";
export type DanceRegistration = {
    id: string;
    programId: string;
    sessionId: string | null;
    campStartDate: string | null;
    parentName: string;
    email: string;
    phone: string;
    dancers: DanceDancer[];
    status: DanceStatus;
    createdAt: string;
};
export type DanceProgram = {
    id: string;
    title: string;
    group: string;
    ages: string;
    description: string;
    kind: "registration" | "interest";
    schedule: string;
    priceLabel: string;
    registrationUrl?: string;
    photo?: string;
    minimumAge?: number;
    maximumAge?: number;
};
export type ProgramSession = {
    id: string;
    label: string;
    ages: string;
    photo?: string;
    minimumAge: number;
    maximumAge?: number;
};
export type CampSchedule = {
    programId: string;
    startDate: string | null;
    deadline: string | null;
    open: boolean;
};

type PortalBootstrap = {
    portal: "family" | "studio";
    email: string;
    programId: string;
    sessionId: string;
    programs: DanceProgram[];
    sessions: ProgramSession[];
};

export const mount = document.getElementById("dance-portal");
export const config: PortalBootstrap = JSON.parse(
    mount?.dataset.bootstrap || "{}",
);
export const programs = config.programs || [];
export const sessions = config.sessions || [];
