// Only pass the public watch address to system sharing or the clipboard.
export async function shareWatchLink(title, url) {
    if (navigator.share) {
        try {
            await navigator.share({title, url});
            return 'shared';
        } catch (error) {
            if (error.name === 'AbortError') return 'cancelled';
        }
    }
    try {
        await navigator.clipboard.writeText(url);
        return 'copied';
    } catch {
        return 'blocked';
    }
}
