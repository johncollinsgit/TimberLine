// Use real anchors so these sections still work without JavaScript.
const page = document.querySelector('.sp-page')
const tabs = [...page.querySelectorAll('.sp-tabs a')]
const signIn = page.querySelector('[data-profile-login]')
const signInUrl = signIn ? new URL(signIn.href) : null
const profileReturn = signInUrl?.searchParams.get('return_to')
function showPanel() {
    const selected = tabs.find(link => link.hash === location.hash) || tabs[0]
    for (const link of tabs) {
        document.getElementById(link.hash.slice(1)).hidden = link !== selected
        if (link === selected) link.setAttribute('aria-current', 'location')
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
    const active = page.querySelector('[aria-current="location"]')
    active.focus({preventScroll:true})
    if (active.getBoundingClientRect().top < 65) active.scrollIntoView({block:'start'})
})
window.addEventListener('hashchange', showPanel)
window.addEventListener('popstate', showPanel)
showPanel()
