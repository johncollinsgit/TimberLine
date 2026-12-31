// Keep native fragment scrolling aligned with the saved viewport, including
// pageshow after a back-forward cache restore. Keep it through a tap on Play.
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
    // A tap can beat WebKit's final fragment scroll. Clearing the margin then
    // centers the next clip and interrupts the video the viewer chose.
    for (const event of ['touchmove', 'wheel', 'pagehide', 'hashchange']) {
        window.addEventListener(event, clearMargin, {signal: cleanup.signal, passive: true, capture: true});
    }
    window.addEventListener('keydown', event => {
        if (['ArrowDown','ArrowUp','PageUp','PageDown','Home','End'].includes(event.key)) clearMargin();
    }, {signal: cleanup.signal, capture: true});
}
