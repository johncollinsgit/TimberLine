// Keep the draft and file in this page only. Never store a personal post on a shared device.
(() => {
    const row = document.querySelector('[data-profile-post]')
    const dialog = row?.querySelector('dialog')
    if (!dialog?.showModal) return
    const form = row.querySelector('form')
    const field = form.elements.body
    const photo = form.elements.photo
    const alt = form.elements.alt
    const preview = form.querySelector('img')
    const close = form.querySelector('[data-close]')
    const choose = form.querySelector('[data-choose]')
    const remove = form.querySelector('[data-remove]')
    const error = form.querySelector('[data-photo-error]')
    const prompt = row.querySelector('.sp-prompt')
    const label = prompt.textContent
    const post = form.querySelector('[type=submit]')
    const update = () => {
        const attached = photo.files.length > 0
        post.disabled = !field.value.trim() && !attached
        prompt.textContent = field.value || attached ? 'Continue your draft' : label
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
    field.addEventListener('input', update)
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
        if (file) preview.src = URL.createObjectURL(file)
        preview.hidden = remove.hidden = form.querySelector('[data-alt]').hidden = !file
        alt.required = !!file
        if (!file) alt.value = ''
        update()
    }
    photo.addEventListener('change', () => showPhoto(photo.files[0]))
    remove.addEventListener('click', () => {
        photo.value = ''
        showPhoto(null)
        choose.focus()
    })
    form.addEventListener('submit', () => { post.disabled = true })
    window.addEventListener('pageshow', update)
    update()
    if (row.hasAttribute('data-open') || location.hash === '#write-post') open()
})()
