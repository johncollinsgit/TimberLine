// Draft text belongs to this account in this tab. Photo bytes stay on the open page.
(() => {
    const row = document.querySelector('[data-profile-post]')
    const dialog = row?.querySelector('dialog')
    if (!dialog?.showModal) return
    const form = row.querySelector('form')
    const field = form.elements.body
    const photo = form.elements.photo
    const alt = form.elements.alt
    const preview = form.querySelector('.sp-attachment img')
    const close = form.querySelector('[data-close]')
    const choose = form.querySelector('[data-choose]')
    const remove = form.querySelector('[data-remove]')
    const error = form.querySelector('[data-photo-error]')
    const prompt = row.querySelector('.sp-prompt')
    const label = prompt.textContent
    const post = form.querySelector('[type=submit]')
    const key = form.elements.request_key
    const slot = 'mm:profile-post:' + form.elements.profile_owner.value
    const recovery = form.querySelector('[data-draft-status]')
    const skip = form.querySelector('[data-skip-photo]')
    const signIn = form.querySelector('[data-sign-in]')
    let missingPhoto = false
    const forget = () => {
        try { sessionStorage.removeItem(slot) } catch { /* Storage may be disabled. */ }
    }
    const save = () => {
        if (!field.value && !photo.files.length && !missingPhoto) return forget()
        try {
            sessionStorage.setItem(slot, JSON.stringify({
                body: field.value, alt: alt.value, key: key.value, time: Date.now(),
                hadPhoto: missingPhoto || Boolean(photo.files.length),
            }))
            return true
        } catch { return false }
    }
    try {
        const draft = JSON.parse(sessionStorage.getItem(slot))
        if (draft && (draft.key === row.dataset.posted || Date.now() - draft.time > 86400000)) forget()
        else if (draft && !field.value && typeof draft.body === 'string' && typeof draft.key === 'string') {
            key.value = draft.key
            field.value = draft.body
            alt.value = draft.alt || ''
            missingPhoto = Boolean(draft.hadPhoto)
            skip.hidden = !missingPhoto
            recovery.hidden = false
            recovery.textContent = missingPhoto ? 'Draft restored. Reattach your photo or choose Skip photo.' : 'Draft restored in this tab.'
        }
    } catch { /* Keep posting available without tab storage. */ }
    const update = () => {
        const attached = photo.files.length > 0
        post.disabled = missingPhoto || (!field.value.trim() && !attached)
        prompt.textContent = field.value || attached || missingPhoto ? 'Continue your draft' : label
    }
    dialog.append(form)
    form.querySelector('.sp-file').hidden = true
    choose.hidden = close.hidden = false
    form.querySelector('[data-alt]').hidden = true
    const open = ({ withPhoto = false, touch = false } = {}) => {
        dialog.showModal()
        // Let touch users choose when to open the keyboard and native text handles.
        if (withPhoto) photo.click()
        else if (!touch && !matchMedia('(pointer: coarse)').matches) field.focus({ preventScroll: true })
    }
    row.querySelectorAll('[data-start-post]').forEach(link => link.addEventListener('click', event => {
        event.preventDefault()
        open({ withPhoto: link.hasAttribute('data-start-photo'), touch: event.pointerType === 'touch' })
    }))
    close.addEventListener('click', () => dialog.close())
    choose.addEventListener('click', () => photo.click())
    field.addEventListener('input', () => { update(); save() })
    alt.addEventListener('input', save)
    function showPhoto(file) {
        if (preview.src) URL.revokeObjectURL(preview.src)
        preview.removeAttribute('src')
        error.hidden = true
        if (file && (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 4194304)) {
            photo.value = ''
            error.textContent = 'Choose a JPEG, PNG or WebP up to 4 MB.'
            error.hidden = false
            file = null
        }
        if (file) {
            preview.src = URL.createObjectURL(file)
            missingPhoto = false
            skip.hidden = recovery.hidden = true
        }
        preview.hidden = remove.hidden = form.querySelector('[data-alt]').hidden = !file
        alt.required = !!file
        if (!file && !missingPhoto) alt.value = ''
        update()
        save()
    }
    skip.addEventListener('click', () => {
        missingPhoto = false
        skip.hidden = recovery.hidden = true
        showPhoto(null)
        field.focus()
    })
    photo.addEventListener('change', () => showPhoto(photo.files[0]))
    remove.addEventListener('click', () => {
        photo.value = ''
        showPhoto(null)
        choose.focus()
    })
    // A lost response must leave this exact draft, attachment and request key available for retry.
    form.addEventListener('submit', async event => {
        event.preventDefault()
        if (post.disabled) return
        const body = new FormData(form)
        const kept = save()
        post.disabled = choose.disabled = remove.disabled = field.readOnly = alt.readOnly = true
        error.hidden = signIn.hidden = true
        try {
            const response = await fetch(form.action, {
                method: 'POST', body, credentials: 'same-origin', redirect: 'error', headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout?.(45000),
            })
            if ([401, 403, 419].includes(response.status)) {
                signIn.hidden = false
                error.textContent = kept ? 'Your draft is saved in this tab. Sign in with the same account to continue.'
                    : 'Copy your draft before signing in again. Check My posts before resending.'
            } else {
                const result = await response.json()
                if (response.ok && typeof result.profile === 'string' && new URL(result.profile, location.href).origin === location.origin) {
                    forget()
                    history.replaceState(history.state, '', result.profile)
                    location.reload()
                    return
                }
                if (response.status !== 422 || !result.errors) throw new Error()
                if (result.errors.request_key) {
                    key.value = crypto.randomUUID()
                    save()
                }
                error.textContent = Object.values(result.errors).flat()[0]
            }
        } catch {
            error.textContent = 'We couldn’t confirm your post. Try again with the same draft.'
        }
        error.hidden = choose.disabled = remove.disabled = field.readOnly = alt.readOnly = false
        error.scrollIntoView({ block: 'nearest' })
        update()
    })
    window.addEventListener('pagehide', event => {
        if (!event.persisted) return
        dialog.close()
        field.value = alt.value = photo.value = ''
        preview.removeAttribute('src')
    })
    window.addEventListener('pageshow', event => {
        if (event.persisted) location.reload()
        else update()
    })
    update()
    if (row.hasAttribute('data-open') || location.hash === '#write-post') open()
})()
