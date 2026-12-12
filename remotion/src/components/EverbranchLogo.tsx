import { Img, staticFile } from "remotion";

export const EverbranchLogo = ({ width, onDark = false }: { width: number; onDark?: boolean }) => (
  <Img
    src={staticFile("brand/everbranch-lockup.svg")}
    alt="Everbranch"
    style={{ display: "block", width, height: "auto", filter: onDark ? "brightness(0) invert(1)" : undefined }}
  />
);
