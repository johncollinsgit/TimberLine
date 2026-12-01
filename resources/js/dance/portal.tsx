import React from "react";
import { createRoot } from "react-dom/client";
import { FamilyPortal } from "./family-portal";
import { StudioPortal } from "./studio-portal";
import { config, mount } from "./portal-data";
import "../../css/dance-portal.css";

if (mount) {
    const portal =
        config.portal === "studio" ? (
            <StudioPortal email={config.email} />
        ) : (
            <FamilyPortal
                programId={config.programId}
                sessionId={config.sessionId}
            />
        );
    createRoot(mount).render(portal);
}
