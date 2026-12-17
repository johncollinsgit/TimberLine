@php
    $privateTrialGuide = ($trial['registered_trial'] ?? false) && ($trial['state'] ?? '') !== 'paid';
    $navigation = app(\App\Services\Navigation\UnifiedAppNavigationService::class);
    $branches = collect($catalog['modules'] ?? [])->map(function ($module) use ($privateTrialGuide, $navigation, $tenant) {
        $state = (array) ($module['module_state'] ?? []);
        $href = $state['cta_href'] ?? null;
        $module['guide_href'] = $privateTrialGuide ? $navigation->trialReadHref((string) $href, $tenant, request()) : $href;

        return $module;
    });
    [$available, $later] = $branches->partition(fn ($module) => !$privateTrialGuide || filled($module['guide_href']));
    $websiteHref = data_get($available->firstWhere('module_key', 'managed_website'), 'guide_href');
    $privateDescriptions = [
        'managed_website' => 'Your private pages, design and website preview.',
        'field_service' => 'A place for jobs, scheduling and customer visits.',
        'documents' => 'Private files, photos and supporting documents.',
    ];
    $storeGuide = (($trial['can_edit_private'] ?? false) || ($trial['state'] ?? '') === 'paid')
        && data_get($tenant->accessProfile?->metadata, 'self_service_offer') === 'store'
        && $websiteHref && app(\App\Services\ManagedWebsite\ManagedWebsiteService::class)->editorEnabledFor($tenant)
        && auth()->user()->tenants()->whereKey($tenant->id)->wherePivot('role', 'owner')->wherePivot('membership_active', true)->exists();
    $canDraft = $privateTrialGuide && ($trial['can_edit_private'] ?? false) && $websiteHref;
@endphp
<x-layouts::app :title="$storeGuide ? __('Your store') : __('Explore Everbranch')">
    <main class="eb-workspace-guide">
        @if($storeGuide)
            <h1>{{ $tenant->name }}</h1>
            @include('onboarding.partials.store-guide', ['private' => $privateTrialGuide])
            @include('onboarding.partials.trial-status', ['guideHasPrimaryAction' => true])
        @else
        @include('onboarding.partials.guide-nav', ['active' => 'explore'])
        <h1>{{ $privateTrialGuide ? $tenant->name : 'Explore Everbranch' }}</h1>
        @if($canDraft)
            <section class="eb-guide-start" aria-labelledby="guide-draft-title">
                <div>
                    <h2 id="guide-draft-title">Preview your first homepage</h2>
                    <p>Open Website, choose a design and add your business details. Edit the headline or add a photo, then preview your draft on desktop and mobile.</p>
                    <p>Your work stays private. Publishing and taking payments each need separate setup.</p>
                </div>
                <a class="fb-btn fb-btn-primary" href="{{ $websiteHref }}">Build website</a>
            </section>
        @endif
        @include('onboarding.partials.trial-status', ['showTrialPreview' => false, 'guideHasPrimaryAction' => $canDraft])

        <div class="eb-guide-heading">
            <div>
                <h2>{{ $privateTrialGuide && !($trial['can_edit_private'] ?? false) ? 'Review your work' : 'Your Branches' }}</h2>
                <p>A Branch is a tool for one part of your business. Open a tool below or return to your setup guide.</p>
            </div>
            <a href="{{ route('workspace-settings.setup', ['tenant' => $tenant->slug]) }}">Setup guide</a>
        </div>
        <div class="eb-guide-list">
            @foreach($available as $module)
                @php($state = (array) ($module['module_state'] ?? []))
                <article>
                    <div>
                        <h3>{{ $module['display_name'] }}</h3>
                        <p>{{ $privateTrialGuide ? ($privateDescriptions[$module['module_key']] ?? $module['short_description']) : $module['short_description'] }}</p>
                    </div>
                    <span>{{ $state['reason_label'] ?? 'Setup required' }}</span>
                    @if(filled($module['guide_href']))
                        <a href="{{ $module['guide_href'] }}">{{ $state['cta_label'] ?? 'View branch' }}<span class="sr-only"> {{ $module['display_name'] }}</span></a>
                    @else
                        <a href="{{ route('app.start', ['tenant' => $tenant->slug]) }}">View setup<span class="sr-only"> for {{ $module['display_name'] }}</span></a>
                    @endif
                </article>
            @endforeach
        </div>
        @if($later->isNotEmpty())
            <details class="eb-guide-later">
                <summary>After activation · {{ $later->count() }} other Branches</summary>
                <p>Availability depends on your plan, permissions and setup. Some tools need a separate connection or approval.</p>
                <ul>
                    @foreach($later as $module)
                        <li><strong>{{ $module['display_name'] }}</strong> · {{ $module['module_state']['reason_label'] ?? 'Setup required' }}</li>
                    @endforeach
                </ul>
            </details>
        @elseif(!$privateTrialGuide)
            <a class="fb-btn fb-btn-secondary mt-4" href="{{ route('marketing.modules', ['tenant' => $tenant->slug, 'tab' => 'add']) }}">Browse more Branches</a>
        @endif
        @endif
    </main>
</x-layouts::app>
