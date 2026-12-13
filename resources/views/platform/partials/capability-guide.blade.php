@php
    $guideModules = collect((array) data_get($catalog ?? [], 'modules', []))->keyBy('key');
    $guideGroups = [
        'customers' => ['label' => 'Customers', 'photo' => 'retail', 'title' => 'Look up a customer.', 'summary' => 'See what they bought and when you last spoke.', 'keys' => ['customers', 'lead_capture', 'messaging', 'rewards']],
        'work' => ['label' => 'Work', 'photo' => 'projects', 'title' => 'Plan the week.', 'summary' => 'Check bookings, assign jobs and find the files you need.', 'keys' => ['field_service', 'class_scheduling', 'documents', 'everbranch_billing']],
        'growth' => ['label' => 'Growth', 'photo' => 'studios', 'title' => 'Follow up after a sale.', 'summary' => 'Ask for a review or send a birthday offer.', 'keys' => ['campaigns', 'reviews', 'birthdays', 'workflow_automations']],
        'websites' => ['label' => 'Websites', 'photo' => 'retail', 'title' => 'Show customers what you offer.', 'summary' => 'Preview your pages and see where new inquiries go.', 'keys' => ['managed_website', 'lead_capture', 'everbranch_billing', 'integrations']],
    ];
    $websites = [
        'managed_website' => ['Website', 'Draft your pages and check how they look before publishing.'],
        'lead_capture' => ['Inquiries', 'Collect contact details and requests from your website.'],
        'everbranch_billing' => ['Billing', 'Send customers an invoice and check its payment status.'],
        'integrations' => ['Connected tools', 'See which services you can connect and what each one needs.'],
    ];
@endphp
<section id="explore" class="eb-guide" aria-labelledby="guide-title" data-capability-guide>
    <div class="eb-studio-container">
        <div class="eb-guide__heading">
            <h2 id="guide-title">Find your next branch.</h2>
            <a href="{{ route('platform.modules.explore') }}"><x-everbranch.action-leaf />All branches</a>
        </div>
        <nav class="eb-guide__tabs" aria-label="Explore Everbranch">
            @foreach($guideGroups as $key => $group)
                <a id="guide-tab-{{ $key }}" href="#guide-panel-{{ $key }}" data-guide-tab="{{ $key }}">{{ $group['label'] }}</a>
            @endforeach
        </nav>
        <details class="eb-motion-preview"><summary><x-everbranch.action-leaf />See how it connects</summary><video controls playsinline preload="none" width="960" height="540" poster="{{ asset('media/everbranch-branches-motion-poster.png') }}" aria-label="An animation showing Customers, Work, Growth, and Website branches connected to Everbranch"><source src="{{ asset('media/everbranch-branches-motion.mp4') }}" type="video/mp4">Your browser does not support this video.</video></details>
        @foreach($guideGroups as $key => $group)
            <section id="guide-panel-{{ $key }}" class="eb-guide__panel" aria-labelledby="guide-tab-{{ $key }}" data-guide-panel="{{ $key }}">
                <div class="eb-guide__photo">
                    <img src="{{ asset('images/public-site/guide-'.$group['photo'].'.webp') }}" width="960" height="800" alt="" loading="lazy" decoding="async">
                    <div><h3>{{ $group['title'] }}</h3><p>{{ $group['summary'] }}</p></div>
                </div>
                <div class="eb-guide__cards">
                    @foreach($group['keys'] as $moduleKey)
                        @if($module = $guideModules->get($moduleKey))
                            <a class="eb-guide__card" href="{{ route('platform.modules.show', ['module' => $moduleKey]) }}">
                                <h3>{{ $websites[$moduleKey][0] ?? $module['display_name'] }}</h3>
                                <p>{{ $websites[$moduleKey][1] ?? $module['short_description'] }}</p>
                                <span class="eb-guide__action">View details</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</section>
