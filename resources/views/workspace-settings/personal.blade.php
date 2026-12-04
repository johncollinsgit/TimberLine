<x-layouts::app title="My workspace setup">
<div class="ws-settings">
    @include('workspace-settings.header', ['heading' => 'Set up your workspace view', 'description' => 'Choose how your tables display and whether you see a reminder here.'])
    @if($savedAt)<p class="ws-muted">Your personal setup is saved. You can update these settings anytime.</p>@endif
    <section class="ws-card" aria-label="My workspace preferences">
        <form method="post" action="{{ route('workspace-settings.personal.save', ['tenant' => $tenant->slug]) }}">
            @csrf @method('PUT')
            <div class="grid gap-3">
                <input type="hidden" name="compact_tables" value="0">
                <label class="ws-choice"><input type="checkbox" name="compact_tables" value="1" @checked(old('compact_tables', $compactTables))><span><strong class="block">Compact tables</strong><small class="block">Use tighter row spacing across your workspaces.</small></span></label>
                <input type="hidden" name="show_reminder" value="0">
                <label class="ws-choice"><input type="checkbox" name="show_reminder" value="1" @checked(old('show_reminder', ! $hideReminder))>Show my setup reminder in {{ $tenant->name }}</label>
            </div>
            <div class="ws-actions"><button class="ws-button" type="submit">Save my setup and open workspace</button></div>
        </form>
    </section>
    @if(! $hasWorkspaceAdmin)
        <section class="ws-card" aria-label="Organization setup">
            <h2>Organization setup</h2>
            <p class="ws-muted">{{ $tenant->name }} has no active workspace owner or administrator. You can save your own settings now. Everbranch support can review who should manage this workspace.</p>
            @if($canUseAccountHelp)
                <a class="ws-button secondary" href="{{ route('account-help.index', ['tenant' => $tenant->slug]) }}#setup-support">Open setup support</a>
            @else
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
