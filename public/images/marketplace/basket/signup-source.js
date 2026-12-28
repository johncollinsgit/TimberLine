(() => {
    const dialog = document.querySelector('[data-signup-source]')
    // The server cannot see fragment links to a specific task on the page.
    if (!dialog?.showModal || location.hash || document.querySelector('dialog[open]')) return

    const form = dialog.querySelector('form')
    const status = form.querySelector('[role=status]')
    const choices = form.querySelectorAll('.source-choice')
    let saving = false

    async function answer(value) {
        if (value === 'skip') dialog.close()
        if (saving) return
        saving = true
        choices.forEach(button => { button.disabled = true })
        const data = new FormData(form)
        data.set('source', value)
        status.textContent = ''
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: data, keepalive: true,
                headers: { Accept: 'application/json' },
            })
            if (response.status !== 204) throw new Error()
            dialog.close()
        } catch {
            saving = false
            choices.forEach(button => { button.disabled = false })
            status.textContent = 'Couldn’t save your answer. Try again or skip.'
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault()
        answer(event.submitter?.value ?? 'skip')
    })
    dialog.addEventListener('cancel', event => {
        event.preventDefault()
        answer('skip')
    })
    dialog.showModal()
})()
