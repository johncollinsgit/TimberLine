export function mountStoryActions(root = document) {
    for (const form of root.querySelectorAll('[data-community-like]')) {
        if (form.dataset.mounted) continue;
        form.dataset.mounted = '1';
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('button');
            if (button.disabled) return;
            const card = form.closest('.community-entry');
            const status = card.querySelector('[data-community-status]');
            button.disabled = true;
            status.textContent = '';
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 12000);
            try {
                const response = await fetch(form.action, {method: 'POST', body: new FormData(form), signal: controller.signal, credentials: 'same-origin', headers: {Accept: 'application/json'}});
                if (!response.ok || response.redirected) throw new Error('Not saved');
                const result = await response.json();
                if (typeof result.liked !== 'boolean' || !Number.isInteger(result.likes) || result.likes < 0) throw new Error('Invalid response');
                form.elements.liked.value = result.liked ? '0' : '1';
                button.setAttribute('aria-pressed', String(result.liked));
                button.setAttribute('aria-label', result.liked ? 'Unlike post' : 'Like post');
                button.querySelector('[data-like-label]').textContent = result.liked ? 'Unlike' : 'Like';
                const count = card.querySelector('[data-like-count]');
                count.textContent = new Intl.NumberFormat('en-US').format(result.likes);
                count.dataset.count = String(result.likes);
                button.setAttribute('aria-description', `${result.likes} ${result.likes === 1 ? 'like' : 'likes'}`);
            } catch {
                status.textContent = 'Couldn’t save your like. Please try again.';
            } finally {
                clearTimeout(timer);
                button.disabled = false;
            }
        });
    }
}
mountStoryActions();
