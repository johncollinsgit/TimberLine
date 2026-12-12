@php
    $labels = ['complete' => 'Complete', 'in_progress' => 'In progress', 'not_started' => 'Not started', 'unknown' => 'Unable to verify', 'verification_pending' => 'Verification pending', 'optional' => 'Optional'];
    $trial = app(\App\Services\Onboarding\SelfServiceTrialService::class)->status($tenant);
    $privateTrial = $trial['registered_trial'] && $trial['state'] !== 'paid';
    $steps = collect($guide['steps'])->map(function ($step) use ($privateTrial, $trial, $tenant) {
        if ($privateTrial && $step['url']) {
            $step['url'] = app(\App\Services\Navigation\UnifiedAppNavigationService::class)->trialReadHref($step['url'], $tenant, request());
            if (!$trial['can_edit_private'] && $step['id'] !== 'business' && $step['state'] !== 'complete') {
                $step['url'] = null;
                $step['note'] = 'You can review saved work. Activate your plan to create new records.';
            }
        }

        return $step;
    });
    $required = $steps->where('required', true);
    $optional = $steps->where('required', false);
@endphp
<x-layouts::app title="Your setup guide">
<div class="ws-settings">
    @include('workspace-settings.header', ['heading' => $guide['owner'] ? 'Workspace setup' : 'A good place to start', 'description' => $guide['owner'] ? 'Your business profile and first goal.' : 'A few useful steps for your organization. Your existing work counts, and you can return anytime.'])
    <p><a href="{{ route('workspace-settings.index', ['tenant' => $tenant->slug]) }}">← Settings</a></p>
    @if($guide['owner'])
        @include('workspace-settings.owner-setup-summary')
        @if($guide['required_count'] > 0)
            <div class="my-4 flex flex-wrap items-center gap-3">
                <label for="setup-progress" class="text-sm font-medium">{{ $guide['required_complete'] }} of {{ $guide['required_count'] }} starting steps complete</label>
                <progress class="h-2 w-40 accent-emerald-800" id="setup-progress" max="{{ $guide['required_count'] }}" value="{{ $guide['required_complete'] }}"></progress>
            </div>
        @endif
    @else
        <section class="ws-card">
            <h2>My setup preferences</h2><p class="ws-muted">Choose your table spacing and set a reminder for this workspace.</p>
            <a class="ws-button" href="{{ route('workspace-settings.personal', ['tenant' => $tenant->slug]) }}">My setup preferences →</a>
        </section>
    @endif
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
    <div class="ws-actions">
        @if($privateTrial)
            <a class="ws-button secondary" href="{{ route('workspace.guide', ['tenant' => $tenant->slug]) }}">Explore your Branches</a>
            <a href="{{ route('workspace-settings.personal', ['tenant' => $tenant->slug]) }}">My setup preferences</a>
        @else
            <a class="ws-button secondary" href="{{ route('marketing.modules', ['tenant' => $tenant->slug, 'tab' => 'branches']) }}">Your branches</a>
            <a href="{{ route('marketing.modules', ['tenant' => $tenant->slug, 'tab' => 'add']) }}">Browse more Branches</a>
            <a href="{{ route('profile.edit', ['tenant' => $tenant->slug]) }}">My account</a>
        @endif
    </div>
</div>
@vite('resources/js/workspace-settings.js')
</x-layouts::app>
