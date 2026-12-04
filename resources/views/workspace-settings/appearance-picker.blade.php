@php($workspaceScope = $scope === 'workspace')
<form class="ws-theme-picker" method="POST" action="{{ $workspaceScope ? route('workspace-settings.appearance.save', ['tenant' => $tenant->slug]) : route('ui.preferences.theme') }}">
    @csrf
    @if($workspaceScope)
        @method('PUT')
    @else
        <input type="hidden" name="appearance_only" value="1">
    @endif
    <fieldset>
        <legend>{{ $workspaceScope ? 'Workspace theme' : 'My theme' }}</legend>
        <p class="ws-theme-description">{{ $workspaceScope ? 'The default colors for people working in '.$tenant->name.'. Each person can choose their own.' : 'Choose the colors you see across your workspaces.' }}</p>
        <div class="ws-theme-choices">
            <label class="ws-theme-choice">
                <input type="radio" name="theme" value="inherit" @checked($active === 'inherit')>
                <span class="ws-theme-example ws-theme-inherit" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 9h18M9 9v11"/></svg>
                </span>
                <span>{{ $workspaceScope ? 'Workspace brand' : 'Follow workspace' }}</span>
            </label>
            @foreach(config('workspace_appearance') as $key => $palette)
                <label class="ws-theme-choice" style="{{ \App\Services\Tenancy\WorkspaceAppearance::variables($key) }}">
                    <input type="radio" name="theme" value="{{ $key }}" @checked($active === $key)>
                    <span class="ws-theme-example" aria-hidden="true"><i></i><i></i><i></i></span>
                    <span>{{ $palette['name'] }}</span>
                </label>
            @endforeach
        </div>
    </fieldset>
    <button class="ws-theme-save" type="submit">{{ $workspaceScope ? 'Save workspace theme' : 'Save my theme' }}</button>
</form>
