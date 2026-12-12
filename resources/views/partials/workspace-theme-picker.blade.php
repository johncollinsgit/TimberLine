@auth
    <workspace-theme-picker
        data-account="{{ auth()->id() }}"
        data-selected="{{ \App\Services\Tenancy\WorkspaceAppearance::theme(auth()->user()) }}"
        data-endpoint="{{ route('ui.preferences.theme', [], false) }}"
    >
        <button class="eb-theme-trigger" type="button" aria-label="Choose theme" title="Choose theme" popovertarget="eb-theme-panel">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <path d="M12 2a10 10 0 1 0 0 20 2.4 2.4 0 0 0 2.1-3.55 2.3 2.3 0 0 1 2.05-3.4H18a4 4 0 0 0 4-4C22 6.05 17.52 2 12 2Z"/>
                <g fill="currentColor" stroke="none"><circle cx="6.5" cy="12" r="1.4"/><circle cx="9" cy="7.8" r="1.4"/><circle cx="14" cy="7" r="1.4"/><circle cx="17.8" cy="10.5" r="1.4"/></g>
            </svg>
        </button>
        <div popover id="eb-theme-panel">
            <fieldset>
                <legend>Workspace theme</legend>
                @foreach(\App\Services\Tenancy\WorkspaceAppearance::THEMES as $key => $label)
                    <label>
                        <input type="radio" name="workspace_design" value="{{ $key }}" @checked(\App\Services\Tenancy\WorkspaceAppearance::theme(auth()->user()) === $key)>
                        <span class="eb-theme-sample" data-sample="{{ $key }}" aria-hidden="true"></span>
                        <span>{{ $label }}</span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                    </label>
                @endforeach
            </fieldset>
            <p role="status">Only you see this change.</p>
        </div>
    </workspace-theme-picker>
@endauth
