<x-layouts::app title="My workspace setup">
<div class="ws-settings">
    @include('workspace-settings.header', ['heading' => 'Make this workspace yours', 'description' => 'Choose the colors you use across Everbranch and whether you want a setup reminder here.'])
    @if($savedAt)<p class="ws-muted">Your personal setup is saved. You can update these choices anytime.</p>@endif
    <section class="ws-card" aria-label="My workspace preferences">
        @include('workspace-settings.appearance-picker', ['scope' => 'personal', 'active' => old('theme', $active), 'personalSetup' => true])
    </section>
    @if(! $hasWorkspaceAdmin)
        <section class="ws-card" aria-label="Organization setup">
            <h2>Organization setup</h2>
            <p class="ws-muted">{{ $tenant->name }} has no active workspace owner or administrator. You can save your personal choices now. Everbranch support can review who should manage this workspace.</p>
            @if($canUseAccountHelp)
                <a class="ws-button secondary" href="{{ route('account-help.index', ['tenant' => $tenant->slug]) }}#setup-support">Open setup support</a>
            @else
                @if(session('setup_support_saved'))
                    <p id="setup-support-confirmation" class="ws-notice scroll-mt-16" role="status" tabindex="-1">Your setup request is in the Everbranch support queue.</p>
                @endif
                <details id="setup-support-request" @if($errors->has('setup_message')) open @endif>
                    <summary>Open setup support</summary>
                    <form method="post" action="{{ route('workspace-settings.personal.support', ['tenant' => $tenant->slug]) }}">
                        @csrf
                        <label for="setup-message">What should Everbranch review?</label>
                        <textarea id="setup-message" class="ws-input" name="setup_message" required maxlength="8000" rows="3">{{ old('setup_message') }}</textarea>
                        <button class="ws-button" type="submit">Send setup request</button>
                    </form>
                </details>
            @endif
        </section>
    @endif
    <a href="{{ route('workspace-settings.index', ['tenant' => $tenant->slug]) }}">Workspace settings</a>
</div>
@vite('resources/js/workspace-settings.js')
</x-layouts::app>
