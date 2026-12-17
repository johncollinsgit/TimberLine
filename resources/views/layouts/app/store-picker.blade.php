<a href="{{ $workspaceHome }}" class="eb-store-home" aria-label="Open {{ $activeTenant->name }} workspace home">
    <img src="{{ $workspaceNavPhoto }}" width="40" height="36" alt="" class="eb-nav-photo">
</a>
<button class="eb-store-switch" type="button" popovertarget="eb-stores" aria-label="Switch stores, current store {{ $activeTenant->name }}">
    <strong>{{ $activeTenant->name }}</strong>
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
</button>
<section popover id="eb-stores" aria-label="Your stores">
    @if($memberWorkspaces->count() > 1)
        <input type="search" aria-label="Find a store" placeholder="Find a store" autocomplete="off" maxlength="120">
    @endif
    <div class="eb-store-list">
        @foreach($memberWorkspaces->sortByDesc('active') as $store)
            <a href="{{ $store['active'] ? $workspaceHome : $store['open_workspace'] }}" class="eb-store-option"
               @if($store['active']) aria-current="true" @endif>
                <span>
                    <strong>{{ $store['label'] }}</strong>
                    <small>{{ $store['address'] }}@if(!$store['published']) · Private @endif</small>
                </span>
                @if($store['active'])
                    <flux:icon.check class="size-6 shrink-0" aria-hidden="true" />
                @endif
            </a>
        @endforeach
        <p class="p-3 text-sm" role="status" hidden>No matching stores</p>
    </div>
    @if($canAddStore)
        <a class="eb-store-add" href="{{ route('workspace.first-login.additional') }}">
            <flux:icon.plus class="size-5" aria-hidden="true" /> Add store
        </a>
    @endif
</section>
<script>
(() => {
    const panel = document.getElementById('eb-stores');
    const trigger = document.querySelector('[popovertarget="eb-stores"]');
    const search = panel.querySelector('input');
    const options = Array.from(panel.querySelectorAll('.eb-store-option'));
    const filter = () => {
        const query = search?.value.trim().toLowerCase() || '';
        for (const option of options) option.hidden = !option.textContent.toLowerCase().includes(query);
        panel.querySelector('[role="status"]').hidden = options.some(option => !option.hidden);
    };
    search?.addEventListener('input', filter);
    panel.addEventListener('beforetoggle', event => {
        if (event.newState !== 'open') return;
        if (search) search.value = '';
        filter();
        panel.style.left = Math.max(8, Math.min(trigger.getBoundingClientRect().left, window.innerWidth - 360)) + 'px';
        panel.querySelector('.eb-store-list').scrollTop = 0;
    });
    // Ignore defaults filled by the editor while a saved record is loading.
    const edited = new WeakSet();
    const track = event => { if (event.isTrusted && event.target.form?.method === 'post') edited.add(event.target); };
    document.addEventListener('input', track, true);
    document.addEventListener('change', track, true);
    document.addEventListener('livewire:navigating', () => {
        document.removeEventListener('input', track, true);
        document.removeEventListener('change', track, true);
    }, { once: true });
    // A full navigation also lets the editor and upload controls run their existing leave guards.
    panel.addEventListener('click', event => {
        if (!event.target.closest('a') || event.metaKey || event.ctrlKey || event.shiftKey) return;
        const changed = Array.from(document.querySelectorAll('#app-main form[method="post" i]')).some(form =>
            form.dataset.catalogDirty === 'true' || Array.from(form.elements).some(field => {
                if (!edited.has(field) || field.disabled || !field.name || field.type === 'hidden') return false;
                if (field.type === 'checkbox' || field.type === 'radio') return field.checked !== field.defaultChecked;
                if (field instanceof HTMLSelectElement) {
                    const initial = Array.from(field.options).some(item => item.defaultSelected);
                    return Array.from(field.options).some((item, i) =>
                        item.selected !== (item.defaultSelected || (!initial && !field.multiple && i === 0)));
                }
                return 'defaultValue' in field && field.value !== field.defaultValue;
            }));
        if (changed && !window.confirm('Leave this store and discard unsaved changes?')) event.preventDefault();
    });
})();
</script>
