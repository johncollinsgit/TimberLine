@php
    $stage = $guide['owner_setup']['stage'];
    $context = $guide['context'];
@endphp
<section class="ws-card" id="workspace-setup-summary" aria-labelledby="workspace-setup-summary-title">
    @if($stage === 'complete')
        <h2 id="workspace-setup-summary-title">{{ $guide['owner_setup']['review'] ? 'Workspace settings saved' : 'Workspace setup complete' }}</h2>
        <p class="ws-muted">Your settings are saved for {{ $tenant->name }}.</p>
        @if($guide['owner_setup']['review'])
            <p>{{ $guide['owner_setup']['review'] === 'waiting_on_tenant' ? 'Everbranch is waiting for information from your team.' : 'Everbranch review is still pending.' }}</p>
        @endif
        <dl class="grid gap-3 sm:grid-cols-2">
            <div><dt>Organization type</dt><dd><strong>{{ config('workspace_setup.categories.'.$context['category']) }}</strong>@if(filled($context['specialty'] ?? null)) · {{ $context['specialty'] }}@endif</dd></div>
            <div><dt>What you offer</dt><dd><strong>{{ config('workspace_setup.models.'.$context['model']) }}</strong></dd></div>
            @foreach(['channels' => 'Where you work or sell', 'customer_types' => 'Who you serve'] as $field => $label)
                @if(!empty($context[$field]))
                    <div><dt>{{ $label }}</dt><dd>{{ implode(', ', array_intersect_key(config('workspace_setup.'.$field), array_flip((array) $context[$field]))) }}</dd></div>
                @endif
            @endforeach
            <div><dt>First goal</dt><dd><strong>{{ $guide['goals'][$context['goal'] ?? ''] ?? (filled($context['goal'] ?? null) ? 'Previously selected goal is currently unavailable' : 'Decide later') }}</strong></dd></div>
            <div><dt>Workspace theme</dt><dd><strong>{{ config('workspace_appearance.'.$workspaceAppearance.'.name', 'Workspace brand') }}</strong></dd></div>
        </dl>
        <div class="ws-actions"><a class="ws-button" href="{{ $guide['owner_setup']['home_url'] }}">Go to workspace</a>
            <a href="{{ route('workspace-settings.business', ['tenant' => $tenant->slug]) }}">Edit business profile</a>
            @if(filled($context['goal'] ?? null) && ($goal = collect($guide['steps'])->firstWhere('id', $context['goal'])) && $goal['url'])
                <a href="{{ $goal['url'] }}">{{ $goal['state'] === 'complete' ? 'View your work' : $goal['label'] }} →</a>
            @endif
        </div>
    @elseif($stage === 'blocked')
        <h2 id="workspace-setup-summary-title">Business profile setup needs a workspace record</h2>
        <p class="ws-muted">Everbranch needs to finish provisioning {{ $tenant->name }} before you can save its business profile. You can choose the workspace theme below.</p>
        @if(in_array(auth()->user()->role, ['admin', 'manager', 'marketing_manager', 'member'], true))
            <a class="ws-button" href="{{ route('account-help.index', ['tenant' => $tenant->slug]) }}">Open account help</a>
        @endif
    @else
        <h2 id="workspace-setup-summary-title">{{ $stage === 'business' ? 'Set up your workspace' : 'Continue workspace setup' }}</h2>
        <p class="ws-muted">{{ match($stage) {
            'model' => 'Your organization type is saved. Choose what you offer and where you work.',
            'goal' => 'Your business details are saved. Choose your first goal or decide later.',
            'appearance' => 'Your business profile is saved. Choose the colors your team will see, or keep your current workspace brand.',
            default => 'Describe your organization, pick your first goal, and choose the colors your team will see.',
        } }}</p>
        <a class="ws-button" href="{{ $guide['owner_setup']['next_url'] }}">{{ match($stage) {
            'business' => 'Start business profile', 'model' => 'Continue to operating model', 'goal' => 'Choose first goal', default => 'Choose workspace theme',
        } }} →</a>
    @endif
</section>
