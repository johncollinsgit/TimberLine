@php
    $stage = $guide['owner_setup']['stage'];
    $context = $guide['context'];
    $goal = $steps->firstWhere('id', $context['goal'] ?? null);
    $goalPending = filled($context['goal'] ?? null) && ($goal['state'] ?? null) !== 'complete';
    $canStartGoal = $goalPending && ($goal['state'] ?? null) === 'not_started' && filled($goal['url'] ?? null);
@endphp
<section class="ws-card" id="workspace-setup-summary" aria-labelledby="workspace-setup-summary-title">
    @if($stage === 'complete')
        <h2 id="workspace-setup-summary-title">{{ $guide['owner_setup']['review'] || $goalPending || $guide['required_complete'] < $guide['required_count'] ? 'Workspace settings saved' : 'Workspace setup complete' }}</h2>
        <p class="ws-muted">Your profile is saved for {{ $tenant->name }}. @if($canStartGoal)Your next step is to {{ lcfirst($goal['label']) }}.@endif</p>
        <div class="ws-actions">
            @if($canStartGoal)
                <a class="ws-button" href="{{ $goal['url'] }}">{{ $goal['label'] }} →</a>
            @endif
            <a @class(['ws-button', 'secondary' => $canStartGoal]) href="{{ $guide['owner_setup']['home_url'] }}">Go to workspace</a>
        </div>
        @if($guide['owner_setup']['review'])
            <p>{{ $guide['owner_setup']['review'] === 'waiting_on_tenant' ? 'Everbranch is waiting for information from your team.' : 'Everbranch review is still pending.' }}</p>
        @endif
        <details>
            <summary>Review business profile</summary>
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt>Organization type</dt><dd><strong>{{ config('workspace_setup.categories.'.$context['category']) }}</strong>@if(filled($context['specialty'] ?? null)) · {{ $context['specialty'] }}@endif</dd></div>
                <div><dt>What you offer</dt><dd><strong>{{ config('workspace_setup.models.'.$context['model']) }}</strong></dd></div>
                @foreach(['channels' => 'Where you work or sell', 'customer_types' => 'Who you serve'] as $field => $label)
                    @if(!empty($context[$field]))
                        <div><dt>{{ $label }}</dt><dd>{{ implode(', ', array_intersect_key(config('workspace_setup.'.$field), array_flip((array) $context[$field]))) }}</dd></div>
                    @endif
                @endforeach
                <div><dt>First goal</dt><dd><strong>{{ $guide['goals'][$context['goal'] ?? ''] ?? (filled($context['goal'] ?? null) ? 'Previously selected goal is currently unavailable' : 'Decide later') }}</strong></dd></div>
            </dl>
            <a href="{{ route('workspace-settings.business', ['tenant' => $tenant->slug]) }}">Edit business profile</a>
        </details>
    @elseif($stage === 'blocked')
        <h2 id="workspace-setup-summary-title">Business profile setup needs a workspace record</h2>
        <p class="ws-muted">Everbranch needs to finish provisioning {{ $tenant->name }} before you can save its business profile.</p>
        @if(in_array(auth()->user()->role, ['admin', 'manager', 'marketing_manager', 'member'], true))
            <a class="ws-button" href="{{ route('account-help.index', ['tenant' => $tenant->slug]) }}">Open account help</a>
        @endif
    @else
        <h2 id="workspace-setup-summary-title">{{ $stage === 'business' ? 'Set up your workspace' : 'Continue workspace setup' }}</h2>
        <p class="ws-muted">{{ match($stage) {
            'model' => 'Your organization type is saved. Choose what you offer and where you work.',
            'goal' => 'Your business details are saved. Choose your first goal or decide later.',
            default => 'Describe your organization and choose a first goal.',
        } }}</p>
        <a class="ws-button" href="{{ $guide['owner_setup']['next_url'] }}">{{ match($stage) {
            'business' => 'Start business profile', 'model' => 'Continue to operating model', 'goal' => 'Choose first goal',
        } }} →</a>
    @endif
</section>
