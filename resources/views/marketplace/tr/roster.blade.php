@extends('marketplace.tr.layout')
@section('title', 'Manage makers')
@push('head')
<link rel="stylesheet" href="/images/marketplace/tr/roster.css?v=2">
@endpush
@section('body')
@if($operator)
    @include('marketplace.tr.roster-access')
@else
    <a class="roster-back" href="{{ route('marketplace.public.tr.admin') }}">Organizer desk</a>
@endif
@php
    $removed = $rows->where('removed', true)->count();
    $listed = $rows->count() - $removed;
    $categories = \App\Services\Marketplace\TravelersRestRoster::CATEGORIES;
    $previous = $errors->any() ? Arr::only(old(), ['action','maker_id','name','sub','detail','cat','url','photo']) : [];
@endphp
<div class="tr-roster">
    <div class="roster-tools">
        <label>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
            <input data-search type="search" placeholder="Find a maker" aria-label="Find a maker or category">
        </label>
        <button class="primary" type="button" data-add aria-haspopup="dialog">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg>
            Add maker
        </button>
    </div>
    <div class="roster-tabs" role="group" aria-label="Directory status">
        <button type="button" aria-pressed="true" data-state="listed">Listed <span>{{ $listed }}</span></button>
        <button type="button" aria-pressed="false" data-state="removed">Removed <span>{{ $removed }}</span></button>
    </div>
    <ul class="roster-list">
        @foreach($rows as $row)
            <li data-id="{{ $row['id'] }}" @if($row['removed']) hidden @endif>
                <span class="roster-thumb" aria-hidden="true">
                    {{ Str::upper(Str::substr($row['name'],0,1)) }}
                    @if($row['photo'])
                        <img src="{{ $row['photo'] }}" width="54" height="54" referrerpolicy="no-referrer" loading="lazy" alt="">
                    @endif
                </span>
                <span class="roster-label">
                    <strong>{{ $row['name'] }}</strong>
                    <small>{{ $row['cat'] }}</small>
                </span>
                @if($row['removed'])
                    <form method="post" action="{{ request()->url() }}">@csrf
                        <input type="hidden" name="action" value="restore">
                        <input type="hidden" name="maker_id" value="{{ $row['id'] }}">
                        <button class="outline" aria-label="Restore {{ $row['name'] }} to TR">Restore</button>
                    </form>
                @else
                    <button type="button" class="outline" data-edit aria-label="Edit {{ $row['name'] }}" aria-haspopup="dialog">Edit</button>
                @endif
            </li>
        @endforeach
    </ul>
    <p data-empty role="status" hidden></p>
    <dialog data-editor aria-labelledby="roster-title">
        <form method="post" action="{{ request()->url() }}">@csrf
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="maker_id" data-edit-id disabled>
            <div class="roster-top">
                <h3 id="roster-title">Add maker</h3>
                <button type="button" data-close aria-label="Close">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
                </button>
            </div>
            <div class="roster-fields">
                @if($errors->any())<p data-error role="alert">{{ $errors->first() }}</p>@endif
                <div data-mode role="group" aria-label="Choose how to add a maker">
                    <button type="button" data-kind="existing" @disabled($available->isEmpty())>Existing maker</button>
                    <button type="button" data-kind="new">New unclaimed</button>
                </div>
                <label data-existing>Choose a maker
                    <select name="maker_id" required disabled>
                        <option value="">Select a maker</option>
                        @foreach($available as $maker)
                            <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label data-name>Maker name<input name="name" maxlength="160" required disabled></label>
                <p data-hint>The maker can claim this profile after you add it.</p>
                <div data-invite-fields hidden>
                    <label>Private invitation email<input type="email" name="invitation_email" autocomplete="off" maxlength="254" disabled></label>
                    <small>Use a business contact authorized for a single invitation. Saving never sends mail.</small>
                    <label data-contact-saved hidden><input name="clear_invitation_email" type="checkbox" value="1" disabled> Remove saved address</label>
                </div>
                <label>Category
                    <select name="cat" required>
                        <option value="">Select a category</option>
                        @foreach($categories as $cat)<option value="{{ $cat }}">{{ $cat }}</option>@endforeach
                    </select>
                </label>
                <label>What they make<input name="sub" maxlength="100" placeholder="Sourdough, bagels and pastries"></label>
                <label>Description<textarea name="detail" rows="3" maxlength="1000"></textarea></label>
                <details data-links>
                    <summary>Website &amp; photo</summary>
                    <label>Website<input type="url" name="url" inputmode="url" maxlength="1000" placeholder="https://" pattern="https://.+"></label>
                    <label>Photo URL<input type="url" name="photo" inputmode="url" maxlength="1000" placeholder="https://" pattern="https://.+">
                        <small data-photo-hint>Leave blank to keep the current photo.</small>
                    </label>
                </details>
            </div>
            <div class="roster-foot">
                <button type="button" class="roster-danger" data-remove>Remove from TR</button>
                <button type="submit" class="primary" data-save>Add maker</button>
            </div>
        </form>
    </dialog>
    <dialog data-confirm aria-labelledby="remove-title">
        <form method="post" action="{{ request()->url() }}">@csrf
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="maker_id">
            <div class="roster-fields">
                <h3 id="remove-title">Remove from TR?</h3>
                <p>This hides <strong data-business></strong> from this directory only. The maker’s profile and bookings stay intact. You can restore this listing later.</p>
            </div>
            <div class="roster-foot">
                <button class="outline" type="button" data-close autofocus>Cancel</button>
                <button class="primary" name="confirmed" value="1">Remove from TR</button>
            </div>
        </form>
    </dialog>
</div>
<script>
(() => {
    const root = document.querySelector('.tr-roster');
    const find = selector => root.querySelector(selector);
    const rows = new Map({{ Js::from($rows->values()) }}.map(row => [String(row.id), row]));
    const previous = {{ Js::from($previous) }};
    const list = [...root.querySelectorAll('.roster-list li')];
    const search = find('[data-search]');
    const editor = find('[data-editor]');
    const confirm = find('[data-confirm]');
    const form = editor.querySelector('form');
    const picker = find('[data-existing] select');
    const text = find('[name=name]');
    let removed = false;
    function filter() {
        const needle = search.value.trim().toLowerCase();
        let count = 0;
        for (const item of list) {
            const row = rows.get(item.dataset.id);
            item.hidden = Boolean(row.removed) !== removed || ![row.name, row.sub, row.cat].join(' ').toLowerCase().includes(needle);
            if (!item.hidden) count++;
        }
        find('[data-empty]').hidden = count > 0;
        find('[data-empty]').textContent = needle ? 'No matching makers.' : removed ? 'No removed makers.' : 'Add a maker to get started.';
    }
    root.querySelectorAll('[data-state]').forEach(button => button.onclick = () => {
        removed = button.dataset.state === 'removed';
        root.querySelectorAll('[data-state]').forEach(tab => tab.setAttribute('aria-pressed', String(tab === button)));
        filter();
    });
    search.oninput = filter;
    root.querySelectorAll('.roster-thumb img').forEach(image => {
        image.addEventListener('error', () => image.remove(), {once:true});
        if (image.complete && !image.naturalWidth) image.remove();
    });
    function mode(kind, row) {
        find('[data-mode]').hidden = !!row;
        root.querySelectorAll('[data-kind]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.kind === kind)));
        find('[data-existing]').hidden = picker.disabled = kind !== 'existing';
        find('[data-name]').hidden = text.disabled = kind !== 'new' && !row?.canRename;
        find('[data-hint]').hidden = kind !== 'new';
        find('[data-photo-hint]').hidden = kind === 'new';
        const canContact = kind === 'new' || row?.canContact;
        const address = find('[name=invitation_email]');
        address.disabled = find('[data-invite-fields]').hidden = !canContact;
        address.value = '';
        address.placeholder = row?.contactSaved ? 'Address saved · enter to replace' : 'Business email';
        const clear = find('[name=clear_invitation_email]');
        clear.disabled = find('[data-contact-saved]').hidden = !canContact || !row?.contactSaved;
        clear.checked = false;
    }
    function openEditor(row, draft = {}) {
        form.reset();
        find('[data-links]').open = !!draft.action;
        const id = find('[data-edit-id]');
        id.disabled = !row;
        id.value = row?.id || '';
        form.elements.action.value = row ? 'edit' : 'add';
        find('#roster-title').textContent = row ? row.name : 'Add maker';
        find('[data-save]').textContent = row ? 'Save changes' : 'Add maker';
        find('[data-remove]').hidden = !row;
        if (find('[data-error]')) find('[data-error]').hidden = !draft.action;
        mode(row ? 'edit' : (picker.options.length < 2 || draft.name) ? 'new' : 'existing', row);
        if (!row && draft.maker_id) picker.value = draft.maker_id;
        for (const field of ['name','sub','detail','url','photo','cat']) {
            const original = field === 'photo' && !row?.photo?.startsWith('https://') ? '' : row?.[field];
            form.elements[field].value = Object.hasOwn(draft, field) ? draft[field] || '' : original || '';
        }
        editor.showModal();
        editor.scrollTop = 0;
    }
    find('[data-links]').addEventListener('invalid', () => find('[data-links]').open = true, true);
    find('[data-add]').onclick = () => openEditor();
    root.querySelectorAll('[data-kind]').forEach(button => button.onclick = () => mode(button.dataset.kind));
    root.querySelectorAll('[data-edit]').forEach(button => button.onclick = () => openEditor(rows.get(button.closest('li').dataset.id)));
    root.querySelectorAll('[data-close]').forEach(button => button.onclick = () => button.closest('dialog').close());
    find('[data-remove]').onclick = () => {
        const id = find('[data-edit-id]').value;
        confirm.querySelector('[name=maker_id]').value = id;
        find('[data-business]').textContent = rows.get(id).name;
        confirm.showModal();
    };
    filter();
    if (previous.action === 'add') openEditor(null, previous);
    if (previous.action === 'edit' && rows.has(String(previous.maker_id))) openEditor(rows.get(String(previous.maker_id)), previous);
})();
</script>
@endsection
