export function mountShare(group) {
    const button = group.querySelector('button');
    const link = group.querySelector('input');
    const feedback = group.querySelector('[role="status"]');
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            if (navigator.share) {
                await navigator.share({title: button.dataset.title, url: link.value});
            } else {
                await navigator.clipboard.writeText(link.value);
                feedback.textContent = 'Link copied';
            }
        } catch (error) {
            if (error.name === 'AbortError') return;
            link.focus();
            link.select();
            feedback.textContent = 'Select and copy this link';
        }
    });
}

for (const group of document.querySelectorAll('[data-share-post]')) mountShare(group);
