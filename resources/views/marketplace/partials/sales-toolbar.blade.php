<div class="ms-toolbar" data-ms-tools hidden>
    <div class="ms-views" role="group" aria-label="{{ $label }} views">
        @foreach(['' => 'All'] + $views as $value => $name)
            <button type="button" data-ms-view="{{ $value }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $name }} <span></span></button>
        @endforeach
    </div>
    <div class="ms-tools">
        <label class="ms-search">
            <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="8" cy="8" r="5.5"/><path d="m12 12 5 5"/></svg>
            <input data-mm-search type="search" maxlength="160" aria-label="Search {{ $label }}" placeholder="Search {{ $label }}" autocomplete="off">
        </label>
        <label class="ms-sort">
            <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M6 17V3L2 7m12-4v14l4-4"/></svg>
            <select data-ms-sort aria-label="Sort {{ $label }}">
                @foreach($sorts as $key => $text)<option value="{{ $key }}">{{ $text }}</option>@endforeach
            </select>
        </label>
        <button type="button" class="ms-clear" data-mm-clear hidden>Clear</button>
    </div>
</div>
<div class="ms-captions" aria-hidden="true">@foreach($columns as $heading)<span>{{ $heading }}</span>@endforeach</div>
<p class="ms-message" data-mm-empty hidden>No matching {{ $label }}. Try a different search or clear the filters.</p>
