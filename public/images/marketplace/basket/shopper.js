// Use real anchors so these sections still work without JavaScript.
const page = document.querySelector('.sp-page')
const tabs = [...page.querySelectorAll('.sp-tabs a'), ...page.querySelectorAll('.sp-connections a')]
const links = [...page.querySelectorAll('a[href^="#"]')].filter(link => tabs.some(tab => link.hash === tab.hash))
const signIn = page.querySelector('[data-profile-login]')
const signInUrl = signIn ? new URL(signIn.href) : null
const profileReturn = signInUrl?.searchParams.get('return_to')
function showPanel() {
    const selected = tabs.find(link => link.hash === location.hash) || tabs[0]
    for (const link of tabs) {
        document.getElementById(link.hash.slice(1)).hidden = link !== selected
    }
    for (const link of links) {
        if (link.hash === selected.hash) link.setAttribute('aria-current', 'location')
        else link.removeAttribute('aria-current')
    }
    if (signInUrl && profileReturn) {
        const tab = selected.hash.slice(1)
        signInUrl.searchParams.set('return_to', tab === 'posts' ? profileReturn : profileReturn + '-' + tab)
        signIn.href = signInUrl.href
    }
}
page.addEventListener('click', event => {
    const link = event.target.closest('a[href^="#"]')
    if (!link || !tabs.some(tab => tab.hash === link.hash) || event.defaultPrevented ||
        event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
    event.preventDefault()
    if (location.hash !== link.hash) history.pushState(null, '', link.hash)
    showPanel()
    const active = tabs.find(tab => tab.hash === link.hash)
    const nav = page.querySelector('.sp-navigation')
    // Keep keyboard focus visible inside the header. Pointer taps don't need a focus jump.
    if (!event.detail && active !== link) {
        if (active.getClientRects().length) active.focus({preventScroll:true})
        else {
            const section = document.getElementById(link.hash.slice(1))
            section.tabIndex = -1
            section.focus({preventScroll:true})
        }
    }
    const top = nav.getBoundingClientRect().top
    if (top < 64 || top > innerHeight * .68) nav.scrollIntoView({block:'start'})
})
window.addEventListener('hashchange', showPanel)
window.addEventListener('popstate', showPanel)
showPanel()
