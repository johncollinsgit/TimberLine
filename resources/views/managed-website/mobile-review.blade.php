<button type="button" class="eb-admin-button eb-admin-button--primary min-h-11! w-full text-sm! sm:w-auto" aria-haspopup="dialog"
        aria-controls="mobile-review" id="open-mobile-review">Check mobile preview</button>
<dialog id="mobile-review" aria-labelledby="mobile-review-title"
        class="m-auto w-[min(100vw,392px)] max-w-full rounded-xl border border-zinc-200 bg-white p-0 shadow-xl backdrop:bg-zinc-950/40">
    <form method="POST" action="{{ route('managed-website.mobile-previewed', ['tenant' => $tenant->slug]) }}"
          class="flex h-[min(90dvh,800px)] flex-col">
        @csrf
        <input type="hidden" name="preview_token">
        <header class="flex items-center justify-between gap-2 px-3 py-2">
            <h3 class="font-semibold" id="mobile-review-title">Mobile preview</h3>
            <button type="button" class="eb-admin-button min-h-11! text-sm!" onclick="this.closest('dialog').close()">Close</button>
        </header>
        <iframe title="Mobile preview of your saved homepage" class="min-h-0 w-full flex-1 border-y border-zinc-200"
                data-src="{{ route('managed-website.editor.preview', ['page' => $previewPage, 'tenant' => $tenant->slug, 'mobile_review' => 1]) }}"></iframe>
        <div class="p-3">
            <p role="alert" class="mb-2 text-sm text-red-800" hidden>Preview unavailable. Close and try again.</p>
            <button type="submit" class="eb-admin-button eb-admin-button--primary min-h-11! w-full text-sm! disabled:opacity-50"
                    name="reviewed" value="1" disabled>I reviewed this draft</button>
        </div>
    </form>
</dialog>
<script>
    (() => {
        const dialog = document.getElementById('mobile-review');
        const frame = dialog.querySelector('iframe');
        const token = dialog.querySelector('[name="preview_token"]');
        const confirm = dialog.querySelector('[name="reviewed"]');
        const error = dialog.querySelector('[role="alert"]');
        document.getElementById('open-mobile-review').addEventListener('click', () => {
            token.value = '';
            confirm.disabled = true;
            error.hidden = true;
            dialog.showModal();
            frame.src = frame.dataset.src;
        });
        frame.addEventListener('load', () => {
            if (!dialog.open) return;
            token.value = frame.contentDocument?.querySelector('meta[name="mobile-review-token"]')?.content || '';
            confirm.disabled = !token.value;
            error.hidden = !!token.value;
        });
    })();
</script>
