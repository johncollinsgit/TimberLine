// Keep signup and its unsaved fields in place. The link works without JavaScript.
document.addEventListener('click', event => {
    const link = event.target.closest('a.founder-welcome')
    if (!link || event.defaultPrevented || event.button || event.metaKey || event.altKey ||
        event.ctrlKey || event.shiftKey || !window.HTMLDialogElement?.prototype.showModal) return

    const dialog = document.createElement('dialog')
    dialog.className = 'founder-player'
    dialog.setAttribute('aria-label', 'John’s welcome to Markets & Makers')
    dialog.innerHTML = `<header>John’s welcome
        <button type="button" aria-label="Close video" autofocus>
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M6 18L18 6"/></svg>
        </button></header><video controls playsinline aria-label="Welcome to Markets & Makers with captions"></video>`
    const video = dialog.querySelector('video')
    video.poster = link.dataset.poster
    video.src = navigator.connection?.saveData && link.dataset.light || link.dataset.film
    dialog.querySelector('button').addEventListener('click', () => dialog.close())
    dialog.addEventListener('click', e => {
        if (e.target === dialog) dialog.close()
    })
    dialog.addEventListener('close', () => {
        video.pause()
        video.removeAttribute('src')
        video.load()
        dialog.remove()
        link.focus({preventScroll: true})
    }, {once: true})
    video.addEventListener('error', () => {
        if (!dialog.open) return
        const fallback = document.createElement('a')
        fallback.href = link.href
        fallback.textContent = 'Open in Clips'
        fallback.target = '_blank'
        fallback.rel = 'noopener'
        video.replaceWith(fallback)
    }, {once: true})
    document.body.append(dialog)
    dialog.showModal()
    event.preventDefault()
    video.play().catch(() => { /* Native play remains available. */ })
})
