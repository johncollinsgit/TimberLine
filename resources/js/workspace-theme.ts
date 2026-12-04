import type { Theme } from "@glideapps/glide-data-grid";

// Canvas grids cannot inherit the CSS control contract. Opt in through the
// same server-rendered shell marker, leaving embedded/legacy grids unchanged.
export function workspaceGridTheme(): Partial<Theme> {
    const workspace = document.body;
    if (!workspace.hasAttribute("data-eb-workspace")) return {};

    const style = getComputedStyle(workspace);
    const color = (key: string, fallback: string) => style.getPropertyValue(`--eb-${key}`).trim() || fallback;
    const accent = color("brand", "#235b4e");
    const ink = color("text-primary", "#243b33");
    const muted = color("text-secondary", "#4a6359");
    const border = color("border", "#e0e5d9");

    return {
        accentColor: accent,
        accentFg: "#fff",
        accentLight: color("surface-muted", "#edf4f0"),
        textDark: ink,
        textMedium: muted,
        textLight: muted,
        textHeader: ink,
        textHeaderSelected: ink,
        bgCell: color("surface", "#fff"),
        bgCellMedium: color("surface-subtle", "#f6f7f3"),
        bgHeader: color("surface-muted", "#edf4f0"),
        bgHeaderHasFocus: color("surface-strong", "#dcebe3"),
        bgHeaderHovered: color("surface-strong", "#dcebe3"),
        borderColor: border,
        horizontalBorderColor: border,
        headerBottomBorderColor: border,
        linkColor: accent,
        fontFamily: style.getPropertyValue("--eb-font-ui").trim() || "Arial, Helvetica, sans-serif",
        baseFontStyle: "16px",
        headerFontStyle: "600 14px",
        editorFontSize: "16px",
        cellHorizontalPadding: 16,
        roundingRadius: 10,
    };
}
