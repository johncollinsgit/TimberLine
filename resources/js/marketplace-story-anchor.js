// Keep native fragment scrolling aligned with the saved viewport, including
// pageshow after a back-forward cache restore. Release on the first user action.
let clearAnchorMargin;

export function alignStoryAnchor(card, top) {
    // WebKit can apply the fragment after pageshow on a fresh return.
    // Give that native scroll the same offset until the viewer interacts.
    clearAnchorMargin?.();
    const margin = card.style.scrollMarginTop;
    const scrollPadding = parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0;
    card.style.scrollMarginTop = (top - scrollPadding) + 'px';
    const cleanup = new AbortController();
    const clearMargin = clearAnchorMargin = () => {
        card.style.scrollMarginTop = margin;
        cleanup.abort();
        clearAnchorMargin = null;
    };
    for (const event of ['pointerdown', 'touchstart', 'wheel', 'keydown', 'pagehide']) {
        window.addEventListener(event, clearMargin, {signal: cleanup.signal, passive: true, capture: true});
    }
}
