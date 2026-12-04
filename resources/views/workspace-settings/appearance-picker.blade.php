@php
    $workspaceScope = $scope === 'workspace';
    $personalSetup = $personalSetup ?? false;
    $finishWorkspaceSetup = $finishWorkspaceSetup ?? false;
    $action = match (true) {
        $personalSetup => route('workspace-settings.personal.save', ['tenant' => $tenant->slug]),
        $workspaceScope => route('workspace-settings.appearance.save', ['tenant' => $tenant->slug]),
        default => route('ui.preferences.theme'),
    };
    $saveLabel = match (true) {
        $finishWorkspaceSetup => 'Finish workspace setup',
        $personalSetup => 'Save my setup and open workspace',
        $workspaceScope => 'Save workspace theme',
        default => 'Save my theme',
    };
@endphp
<form class="ws-theme-picker" method="POST" action="{{ $action }}">
    @csrf
    @if($workspaceScope || $personalSetup)
        @method('PUT')
    @else
        <input type="hidden" name="appearance_only" value="1">
    @endif
    @if($finishWorkspaceSetup)<input type="hidden" name="finish_setup" value="1">@endif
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
    @if($personalSetup)
        <input type="hidden" name="show_reminder" value="0">
        <label class="ws-choice"><input type="checkbox" name="show_reminder" value="1" @checked(old('show_reminder', ! $hideReminder))>Show my setup reminder in {{ $tenant->name }}</label>
    @endif
    <button class="ws-theme-save" type="submit">{{ $saveLabel }}</button>
</form>
