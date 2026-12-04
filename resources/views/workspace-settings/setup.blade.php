@php
    $labels = ['complete' => 'Complete', 'in_progress' => 'In progress', 'not_started' => 'Not started', 'unknown' => 'Unable to verify', 'verification_pending' => 'Verification pending', 'optional' => 'Optional'];
    $required = collect($guide['steps'])->where('required', true);
    $optional = collect($guide['steps'])->where('required', false);
@endphp
<x-layouts::app title="Your setup guide">
<div class="ws-settings">
    @if($finishAppearance)
        @include('workspace-settings.header', ['heading' => 'Choose the workspace theme', 'description' => 'Step 4 of 4. Keep the workspace brand or select the colors your team will see.'])
        <section class="ws-card" id="workspace-appearance">
            @include('workspace-settings.appearance-picker', ['scope' => 'workspace', 'active' => $workspaceAppearance, 'finishWorkspaceSetup' => true])
            <a class="ws-mode-link" href="{{ route('workspace-settings.setup', ['tenant' => $tenant->slug]) }}">Finish later</a>
        </section>
    @else
    @include('workspace-settings.header', ['heading' => $guide['owner'] ? 'Workspace setup' : 'A good place to start', 'description' => $guide['owner'] ? 'Business profile, workspace appearance and your first goal.' : 'A few useful steps for your organization. Your existing work counts, and you can return anytime.'])
    <p><a href="{{ route('workspace-settings.index', ['tenant' => $tenant->slug]) }}">← Settings</a></p>
    @if($guide['owner'])
        @include('workspace-settings.owner-setup-summary')
    @else
        <section class="ws-card">
            <h2>My setup preferences</h2><p class="ws-muted">Set your personal theme and reminders for this workspace.</p>
            <a class="ws-button" href="{{ route('workspace-settings.personal', ['tenant' => $tenant->slug]) }}">My setup preferences →</a>
        </section>
    @endif
    <section class="ws-card" id="workspace-appearance" aria-label="Appearance">
        @if($canManageAppearance)
            @include('workspace-settings.appearance-picker', ['scope' => 'workspace', 'active' => $workspaceAppearance])
            <details class="ws-personal-theme"><summary>My theme · {{ config('workspace_appearance.'.$personalAppearance.'.name', 'Follow workspace') }}</summary>
                @include('workspace-settings.appearance-picker', ['scope' => 'personal', 'active' => $personalAppearance])
            </details>
        @else
            @include('workspace-settings.appearance-picker', ['scope' => 'personal', 'active' => $personalAppearance])
        @endif
        <a class="ws-mode-link" href="{{ route('appearance.edit', ['tenant' => $tenant->slug]) }}">Light, dark or system display →</a>
    </section>
    @foreach(['Starting steps' => $required, 'Optional improvements' => $optional] as $heading => $steps)
        @if($steps->isNotEmpty())<h2 class="my-5">{{ $heading }}</h2>@endif
        @foreach($steps as $step)
            <section class="ws-card ws-guide-row">
                <div><span class="ws-state @if(in_array($step['state'], ['unknown', 'verification_pending'])) attention @endif">{{ $step['dismissed'] ? 'Dismissed for you · not completed' : $labels[$step['state']] }}</span><h2>{{ $step['label'] }}</h2><p class="ws-muted">{{ $step['description'] }}</p>@if($step['note'])<p class="ws-muted">{{ $step['note'] }}</p>@endif</div>
                @if($step['url'])<a class="ws-button secondary" href="{{ $step['url'] }}">{{ $step['state'] === 'complete' ? 'View your work' : 'Open' }}</a>@endif
            </section>
        @endforeach
    @endforeach
    <details><summary>Control your setup guidance</summary>
        <p class="ws-muted">These choices affect only your reminders in {{ $tenant->name }}. They never mark organization work complete or affect a teammate’s progress.</p>
        <form method="post" action="{{ route('workspace-settings.preferences', ['tenant' => $tenant->slug]) }}">@csrf @method('PUT')
            <input type="hidden" name="hidden" value="0"><label class="ws-choice"><input type="checkbox" name="hidden" value="1" @checked($guide['guidance_hidden'])>Hide the setup reminder on my home screen</label>
            @foreach($optional as $step)<label class="ws-choice"><input type="checkbox" name="dismissed_steps[]" value="{{ $step['id'] }}" @checked($step['dismissed'])>Dismiss {{ $step['label'] }} for me</label>@endforeach
            @if($optional->isNotEmpty())<input type="hidden" name="dismissed_steps_present" value="1">@endif
            <div class="ws-actions"><button class="ws-button" type="submit">Save my guidance preferences</button></div>
        </form>
    </details>
    <div class="ws-actions"><a class="ws-button secondary" href="{{ route('marketing.modules', ['tenant' => $tenant->slug, 'tab' => 'branches']) }}">Your branches</a><a href="{{ route('profile.edit', ['tenant' => $tenant->slug]) }}">My account</a></div>
    @endif
</div>
@vite('resources/js/workspace-settings.js')
</x-layouts::app>
