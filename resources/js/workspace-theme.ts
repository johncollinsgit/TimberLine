import type { Theme } from "@glideapps/glide-data-grid";

// Canvas grids cannot inherit the CSS control contract. Opt in through the
// same server-rendered shell marker, leaving embedded/legacy grids unchanged.
export function workspaceGridTheme(): Partial<Theme> {
    const workspace = document.body;
    const palette = workspace.dataset.workspacePalette;
    const dark = document.documentElement.classList.contains("dark");
    const applyPalette = Boolean(palette && (palette !== "inherit" || dark));
    if (!workspace.hasAttribute("data-eb-workspace") && !applyPalette) return {};

    const style = getComputedStyle(workspace);
    const color = (key: string, original: string) =>
        applyPalette ? style.getPropertyValue(`--ws-${dark ? "dark" : "light"}-${key}`).trim() || original : original;
    const accent = color("accent", "#214a36");
    const ink = color("ink", "#172d23");
    const muted = color("muted", "#43584d");
    const border = color("muted", "#d2dccf");

    return {
        accentColor: accent,
        accentFg: color("on-accent", "#fffef9"),
        accentLight: color("page", "#e3ecd6"),
        textDark: ink,
        textMedium: muted,
        textLight: muted,
        textHeader: ink,
        textHeaderSelected: ink,
        bgCell: color("surface", "#fffef9"),
        bgCellMedium: color("page", "#f6f8f0"),
        bgHeader: color("page", "#e3ecd6"),
        bgHeaderHasFocus: color("surface", "#dce9b4"),
        bgHeaderHovered: color("surface", "#dce9b4"),
        borderColor: border,
        horizontalBorderColor: border,
        headerBottomBorderColor: border,
        linkColor: accent,
        fontFamily: "'Avenir Next', Avenir, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
        baseFontStyle: "16px",
        headerFontStyle: "600 14px",
        editorFontSize: "16px",
        cellHorizontalPadding: 16,
        roundingRadius: 12,
    };
}
