<x-layouts::app title="Branches">
    @php
        $payload = is_array($moduleStorePayload ?? null) ? $moduleStorePayload : [];
        $currentPlan = is_array($payload['current_plan'] ?? null) ? $payload['current_plan'] : ['label' => 'your current plan'];
        $blueprintRecommendations = is_array($payload['blueprint_recommendations'] ?? null) ? $payload['blueprint_recommendations'] : [];
        $blueprintContext = is_array($blueprintRecommendations['context'] ?? null) ? $blueprintRecommendations['context'] : [];
        $blueprintRows = array_values((array) ($blueprintRecommendations['rows'] ?? []));
        $modules = collect((array) ($payload['modules'] ?? []))->values();
        $focusModule = is_string(request('module')) ? strtolower(trim(request('module'))) : '';
        $categories = $modules
            ->groupBy(fn (array $module): string => (string) ($module['category'] ?? 'other'))
            ->map(fn ($items, string $key): array => [
                'key' => $key,
                'label' => (string) data_get($items->first(), 'category_label', str($key)->headline()),
            ])
            ->sortBy('label')
            ->values();
        $canManage = (bool) ($canManageBranches ?? false);
        $canPurchase = $canManage && (bool) ($canViewAgreement ?? false) && (bool) ($hostedBillingReady ?? false);
        $tenantArgs = isset($branchTenant) ? ['tenant' => $branchTenant->slug] : [];
        $canAssist = $canManage && ($canRequestSoftware ?? false);
        $eligibleAddons = $eligibleAddons ?? [];
        $branchMenu = $branchMenu ?? [];
        $branchTools = $branchTools ?? [];
        $planLink = $planLink ?? null;
        $offerName = $offerName ?? null;
        $moduleCards = $modules->map(function (array $module) use ($focusModule, $canManage, $canPurchase, $canAssist, $tenantArgs, $eligibleAddons, $branchMenu, $branchTools, $planLink, $offerName): array {
            $state = is_array($module['module_state'] ?? null) ? (array) $module['module_state'] : [];
            $purchase = is_array($module['purchase'] ?? null) ? (array) $module['purchase'] : [];
            $buyerSetup = is_array($module['buyer_setup'] ?? null) ? (array) $module['buyer_setup'] : [];
            $moduleKey = (string) ($module['module_key'] ?? '');
            $owned = (bool) ($state['has_access'] ?? false);
            $restrictedTool = in_array($moduleKey, ['diagnostics_advanced', 'additional_channels'], true) || array_key_exists($moduleKey, $branchTools);
            $ready = $owned && ($restrictedTool ? isset($branchTools[$moduleKey]) : ($state['ui_state'] ?? '') === 'active');
            $ready = $ready && ($branchTools[$moduleKey]['ready'] ?? true);
            $paused = $owned && ($branchTools[$moduleKey]['paused'] ?? false);
            $needsSetup = $owned && ! $ready && ! $paused && (! $restrictedTool || isset($branchTools[$moduleKey]));
            $pending = ! $owned && (bool) ($module['request_pending'] ?? false);
            $cta = (string) ($state['cta'] ?? 'none');
            $included = (bool) ($module['included_in_offer'] ?? false);
            $assigned = ! $owned && ($module['has_recorded_access'] ?? false);
            $planReview = ($module['requires_plan_review'] ?? false) || $cta === 'upgrade';
            $addon = $purchase['addon_key'] ?? null;
            $activation = $cta === 'add' && ! $addon && ($module['billing_mode'] ?? null) === 'included';
            $review = fn (string $label) => $canAssist ? [
                'kind' => 'assisted',
                'label' => $label,
                'url' => route('custom-module-requests.create', $tenantArgs + ['intent' => 'branch_review', 'related_module_key' => $moduleKey]),
            ] : null;
            $action = null;
            if ($owned) {
                if ($restrictedTool) {
                    $action = $branchTools[$moduleKey] ?? null;
                } elseif (isset($branchMenu[$moduleKey])) {
                    $action = ['kind' => 'link', 'label' => $ready ? 'Open Branch' : 'Continue setup', 'url' => $branchMenu[$moduleKey]];
                } elseif (in_array($cta, ['open', 'setup'], true) && filled($state['cta_href'] ?? null)) {
                    $action = ['kind' => 'link', 'label' => (string) ($state['cta_label'] ?? 'Open Branch'), 'url' => $state['cta_href']];
                }
            } elseif (! $pending && ! $assigned) {
                if ($included) {
                    $action = $planLink ? ['kind' => 'link', 'label' => 'Review included tools', 'url' => $planLink] : null;
                } elseif ($module['requires_plan_review'] ?? false) {
                    $action = $review('Review plan');
                } elseif ($canManage && $cta === 'add' && $addon) {
                    // Hosted add-on checkout currently has one recurring line and no setup line.
                    $hosted = $canPurchase && in_array($addon, $eligibleAddons, true)
                        && ($purchase['setup_price_cents'] ?? null) === 0;
                    $action = $hosted
                        ? ['kind' => 'purchase', 'label' => 'Review purchase', 'url' => route('billing.addons.checkout', $tenantArgs + ['addonKey' => $addon])]
                        : $review('Review add-on');
                } elseif ($canManage && $activation) {
                    $action = ['kind' => 'add', 'label' => 'Add Branch', 'url' => route('marketing.modules.activate', $tenantArgs + ['moduleKey' => $moduleKey])];
                } elseif ($canManage && in_array($cta, ['request', 'upgrade'], true)) {
                    $action = ['kind' => 'request', 'label' => $planReview ? 'Request plan review' : 'Request access', 'url' => route('marketing.modules.request', $tenantArgs + ['moduleKey' => $moduleKey])];
                }
            }

            $label = match (true) {
                $pending => 'Awaiting review',
                $paused => 'Paused',
                $ready => 'Ready',
                $needsSetup => 'Setup needed',
                $assigned || ($owned && $restrictedTool) => 'Access limited',
                $included => 'Included',
                $planReview => 'Plan review',
                $activation => 'Available',
                $cta === 'request' => 'By request',
                filled($addon) => 'Add-on',
                default => 'Unavailable',
            };
            $price = match (true) {
                $included => 'Included with '.$offerName,
                $owned && ($module['is_separate_addon'] ?? false) => 'Separate add-on',
                $owned => 'Part of your current access',
                $assigned => 'Check access with your owner',
                (bool) ($module['requires_plan_review'] ?? false) => 'Separate pricing',
                $planReview => 'Plan change needed',
                $activation => 'Included with your plan',
                filled($purchase['price_display'] ?? null) => $purchase['price_display'],
                $cta === 'request' => 'Pricing on request',
                default => 'Activation unavailable',
            };

            return [
                'key' => $moduleKey,
                'icon' => match ($moduleKey) {
                    'field_service' => 'briefcase',
                    'rewards' => 'gift',
                    'additional_channels' => 'squares-plus',
                    'bulk_email_marketing' => 'envelope-open',
                    'documents' => 'folder-open',
                    'managed_website' => 'globe-alt',
                    'messaging' => 'chat-bubble-left-right',
                    'quickbooks' => 'calculator',
                    'sms' => 'chat-bubble-left-ellipsis',
                    'workflow_automations' => 'bolt',
                    'diagnostics_advanced' => 'chart-bar',
                    'ai' => 'sparkles',
                    'birthdays' => 'cake',
                    'campaigns' => 'megaphone',
                    'wishlist' => 'heart',
                    'accounting_command_center' => 'banknotes',
                    'class_scheduling' => 'calendar-days',
                    'email' => 'envelope',
                    'everbranch_billing' => 'credit-card',
                    default => 'squares-2x2',
                },
                'name' => (string) ($module['display_name'] ?? str($moduleKey)->headline()),
                'description' => (string) ($module['short_description'] ?? $module['description'] ?? ''),
                'category' => (string) ($module['category'] ?? 'other'),
                'category_label' => (string) ($module['category_label'] ?? 'Other'),
                'cover_image' => (string) ($module['cover_image'] ?? '/images/branch-covers/customer-operations.png'),
                'state_label' => $label,
                'owned' => $owned,
                'ready' => $ready,
                'needs_setup' => $needsSetup,
                'pending' => $pending,
                'setup_description' => (string) ($state['setup_description'] ?? ''),
                'price' => $price,
                'action' => $action,
                'separate' => (bool) ($module['is_separate_addon'] ?? false),
                'outcome' => (string) ($buyerSetup['outcome'] ?? $module['description'] ?? ''),
                'best_for' => (string) ($buyerSetup['best_for'] ?? ''),
                'what_you_need' => array_values(array_filter(array_map('strval', (array) ($buyerSetup['what_you_need'] ?? [])))),
                'setup_steps' => array_values(array_filter(array_map('strval', (array) ($buyerSetup['setup_steps'] ?? [])))),
                'help_text' => (string) ($buyerSetup['help_text'] ?? ''),
                'focused' => $focusModule !== '' && $focusModule === $moduleKey,
            ];
        })->values();
        $allowedTabs = ['plan', 'branches', 'add', 'setup'];
        $focused = $moduleCards->firstWhere('focused', true);
        $defaultTab = match (true) {
            !$focused => 'plan',
            $focused['needs_setup'] || $focused['pending'] => 'setup',
            $focused['owned'] => 'branches',
            default => 'add',
        };
        $initialTab = request('tab', $defaultTab);
        $initialTab = in_array($initialTab, $allowedTabs, true) ? $initialTab : 'plan';
        $readyCount = $moduleCards->filter(fn (array $card): bool => $card['ready'])->count();
        $setupCount = $moduleCards->where('needs_setup', true)->count();
        $pendingCount = $moduleCards->where('pending', true)->count();
        $premiumRows = collect((array) ($premiumProducts ?? []));
        $premiumOwnedCount = $premiumRows->whereStrict('owned', true)->count();
        $premiumAttentionCount = $premiumRows->whereStrict('owned', true)->where('needs_attention', true)->count();
        $hasFollowUp = $setupCount + $premiumAttentionCount + $pendingCount > 0;
    @endphp

    <style>
        [x-cloak] { display: none !important; }
        .branch-directory { max-width: 1440px; margin: 0 auto; color: var(--fb-text-primary, #0d1b1e); }
        .branch-directory__header h1 { font-size: 1.5rem; font-weight: 650; letter-spacing: -.025em; line-height: 1.25; margin: 0; }
        .branch-directory__header p, .branch-directory__copy { color: var(--fb-text-secondary, #526562); font-size: .9rem; line-height: 1.55; margin: .5rem 0 0; max-width: 72ch; }
        .branch-directory__next { background: #eff6f2; border-radius: 10px; padding: 1rem 1.2rem; }
        .branch-directory__next p { font-size: .9rem; margin-top: .3rem; }
        .branch-directory__header-links { align-items: center; }
        .branch-directory__jump { color: #234046; display: inline-flex; font-size: .875rem; text-decoration: underline; padding: .65rem 0; }
        .branch-directory__advanced { margin-top: 2rem; border-top: 1px solid var(--fb-border, #e7eceb); padding-top: 1.25rem; }
        .branch-directory__advanced > p, .branch-directory__advanced > div > p { font-size: .9rem; color: #526562; margin-top: .35rem; }
        .branch-directory__header-links { display: flex; flex-wrap: wrap; gap: .8rem; margin-top: 1rem; }
        .branch-directory__header-links a { color: var(--fb-brand, #123c43); font-size: .84rem; font-weight: 750; text-decoration: underline; text-underline-offset: 3px; }
        .branch-directory__guidance { align-items: baseline; border-left: 3px solid var(--fb-brand-2, #1e5a63); color: var(--fb-text-secondary, #5d6b6a); display: flex; flex-wrap: wrap; font-size: .82rem; gap: .35rem .6rem; line-height: 1.45; margin-top: 1rem; padding-left: .75rem; }
        .branch-directory__guidance strong { color: var(--fb-text-primary, #0d1b1e); }
        .branch-directory__layout { align-items: start; display: grid; gap: 2rem; grid-template-columns: 220px minmax(0, 1fr); padding-top: 1.5rem; }
        .branch-directory__filter-title { color: var(--fb-text-secondary, #5d6b6a); font-size: .68rem; font-weight: 800; letter-spacing: .12em; margin: 0 0 .65rem; text-transform: uppercase; }
        .branch-directory__categories { border-top: 1px solid var(--fb-border, #e7eceb); display: grid; }
        .branch-directory__category { align-items: center; background: transparent; border: 0; border-bottom: 1px solid var(--fb-border, #e7eceb); color: var(--fb-text-secondary, #5d6b6a); display: flex; font: inherit; font-size: .86rem; font-weight: 650; justify-content: space-between; min-height: 44px; padding: 0 .35rem; text-align: left; width: 100%; }
        .branch-directory__category:hover, .branch-directory__category[aria-pressed="true"] { background: #f2f6f5; color: var(--fb-brand, #123c43); }
        .branch-directory__category:focus-visible, .branch-directory__search:focus-visible, .branch-directory__button:focus-visible, .branch-directory__dialog-close:focus-visible { outline: 3px solid rgba(30, 90, 99, .3); outline-offset: 2px; }
        .branch-directory__category small { color: inherit; font-size: .72rem; }
        .branch-directory__search { background: white; border: 1px solid #b9c8c5; border-radius: 8px; color: inherit; font: inherit; min-height: 46px; padding: 0 .85rem; width: 100%; }
        .branch-directory__search::placeholder { color: #71807d; }
        .branch-directory__result-head { align-items: end; display: flex; gap: 1rem; justify-content: space-between; margin-bottom: 1rem; }
        .branch-directory__result-head h2 { font-size: 1.15rem; margin: 0; }
        .branch-directory__result-head p { color: var(--fb-text-secondary, #5d6b6a); font-size: .83rem; margin: 0; }
        .branch-directory__grid { display: grid; border-top: 1px solid var(--fb-border, #e7eceb); container-type: inline-size; }
        .branch-directory__card { border-bottom: 1px solid var(--fb-border, #e7eceb); display: grid; grid-template-columns: minmax(120px, 20%) minmax(0, 1fr); align-items: center; padding: 1rem 0; gap: 1rem; }
        .branch-directory__card[data-focused="true"] { background: #eff6f2; }
        .branch-directory__image { display: grid; place-items: center; color: #204c42; background: #e5ecea; border-radius: 10px; border: 0; height: auto; overflow:hidden; width: 100%; }
        a.branch-directory__image, button.branch-directory__image { cursor: pointer; text-decoration: none; }
        a.branch-directory__image:hover, button.branch-directory__image:hover { filter: brightness(.96); }
        a.branch-directory__image:focus-visible, button.branch-directory__image:focus-visible { outline: 3px solid rgba(30, 90, 99, .5); outline-offset: -4px; }
        .branch-directory__card-body { display: grid; gap: .35rem 1rem; grid-template-columns: minmax(0, 1fr) minmax(9rem, 28%); align-items: center; overflow-wrap: anywhere; }
        .branch-directory__meta { color: var(--fb-brand-2, #1e5a63); display: flex; flex-wrap: wrap; align-items: center; gap: .35rem .7rem; font-size: .75rem; font-weight: 600; }
        .branch-directory__meta span:last-child { border-radius: 5px; padding: .2rem .5rem; background: #edf3f0; }
        .branch-directory__card[data-pending="1"] .branch-directory__meta span:last-child, .branch-directory__card[data-setup="1"] .branch-directory__meta span:last-child { background: #fff3d8; color: #73470a; }
        .branch-directory__card-body > :is(h3,p,.branch-directory__meta) { grid-column: 1; }
        .branch-directory__card-body > .branch-directory__button { display: inline-flex; align-items: center; justify-content: center; grid-column: 2; grid-row: 2 / span 2; }
        .branch-directory__card h3 { font-size: 1.02rem; line-height: 1.2; margin: 0; }
        .branch-directory__card p { color: var(--fb-text-secondary, #5d6b6a); font-size: .84rem; line-height: 1.48; margin: 0; }
        .branch-directory__price { color: #344d45; font-size: .8rem; font-weight: 600; grid-column: 2; grid-row: 1; text-align: center; }
        @container (max-width: 570px) {
            .branch-directory__card { grid-template-columns: 1fr; }
            .branch-directory__card .branch-directory__image { display: grid; width: 100%; max-width: 300px; }
            .branch-directory__card-body { grid-template-columns: minmax(0, 1fr); gap: .5rem; }
            .branch-directory__card-body > .branch-directory__button, .branch-directory__price { grid-column: 1; grid-row: auto; text-align: left; }
        }
        .branch-directory__button, .branch-directory__dialog-close { background: #123c43; border: 1px solid #123c43; border-radius: 8px; color: white; cursor: pointer; font: inherit; font-size: .84rem; font-weight: 750; min-height: 42px; padding: 0 .9rem; text-align: center; text-decoration: none; }
        .branch-directory__button:hover { background: #0d3036; }
        .branch-directory__button--quiet, .branch-directory__dialog-close { background: white; color: #234046; }
        .branch-directory__button--quiet:hover, .branch-directory__dialog-close:hover { background: #f2f6f5; }
        .branch-directory__empty { border: 1px dashed #b9c8c5; color: var(--fb-text-secondary, #5d6b6a); padding: 2.5rem 1.5rem; text-align: center; }
        .branch-directory__backdrop { align-items: center; background: rgba(13, 27, 30, .5); display: flex; inset: 0; justify-content: center; padding: 1rem; position: fixed; z-index: 80; }
        .branch-directory__dialog { background: white; border-radius: 12px; box-shadow: 0 24px 70px -20px rgba(0, 0, 0, .45); max-width: 580px; overflow: hidden; width: 100%; }
        .branch-directory__dialog-image { height: 150px; object-fit: cover; width: 100%; }
        .branch-directory__dialog-body { padding: 1.3rem; }
        .branch-directory__dialog-step { color: var(--fb-brand-2, #1e5a63); font-size: .7rem; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; }
        .branch-directory__dialog h2 { font-size: 1.45rem; letter-spacing: -.025em; margin: .35rem 0 0; }
        .branch-directory__dialog p { color: var(--fb-text-secondary, #5d6b6a); font-size: .9rem; line-height: 1.55; }
        .branch-directory__dialog-list { color: var(--fb-text-secondary, #5d6b6a); display: grid; font-size: .88rem; gap: .6rem; line-height: 1.45; margin: 1rem 0 0; padding-left: 1.2rem; }
        .branch-directory__recommendations { display: grid; gap: .65rem; margin-top: 1rem; }
        .branch-directory__recommendation { border: 1px solid var(--fb-border, #e7eceb); padding: .8rem; }
        .branch-directory__recommendation strong { display: block; font-size: .9rem; }
        .branch-directory__recommendation span { color: var(--fb-text-secondary, #5d6b6a); display: block; font-size: .79rem; line-height: 1.45; margin-top: .2rem; }
        .branch-directory__dialog-actions { border-top: 1px solid var(--fb-border, #e7eceb); display: flex; gap: .65rem; justify-content: space-between; margin-top: 1.25rem; padding-top: 1rem; }
        .branch-directory__dialog-actions > div { display: flex; gap: .65rem; }
        .branch-directory__category-select { display: none; }
        .branch-directory__catalog-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; flex-wrap: wrap; }
        .branch-directory__dialog-actions .branch-directory__button { display: inline-flex; align-items: center; justify-content: center; }
        .branch-directory__dialog-actions .branch-directory__button:disabled { opacity: .7; cursor: progress; }
        .branch-directory__tabs { display: flex; gap: 1.5rem; overflow-x: auto; border-bottom: 1px solid var(--fb-border, #e7eceb); margin: 1.5rem 0; }
        .branch-directory__tab { flex: 0 0 auto; min-height: 48px; padding: .75rem .15rem; border: 0; border-bottom: 3px solid transparent; background: transparent; color: #526562; font: inherit; font-size: .9rem; font-weight: 650; }
        .branch-directory__tab[aria-selected="true"] { color: #173e3b; border-bottom-color: #173e3b; }
        .branch-directory__tab:focus-visible { outline: 3px solid #173e3b; outline-offset: -3px; }
        .branch-directory__overview { display: grid; gap: 1.25rem; max-width: 980px; }
        .branch-directory__overview h2 { font-size: 1.45rem; margin: 0; }
        .branch-directory__overview p { color: #526562; line-height: 1.55; max-width: 72ch; font-size: .9rem; }
        .branch-directory__summary { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; margin: 0; }
        .branch-directory__summary div, .branch-directory__premium { border: 1px solid var(--fb-border, #e7eceb); border-radius: 10px; background: #fff; padding: 1.2rem; }
        .branch-directory__summary dt { color: #526562; font-size: .85rem; }
        .branch-directory__summary dd { margin: .4rem 0 0; font-size: 1.65rem; font-weight: 650; }
        .branch-directory__premium-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; margin: 1rem 0 2rem; }
        .branch-directory__premium h3 { font-size: 1rem; margin: 0; }
        .branch-directory__premium details { margin: .8rem 0; font-size: .85rem; line-height: 1.5; }
        .branch-directory__premium summary { cursor: pointer; min-height: 44px; color: #234046; }
        .branch-directory__premium .branch-directory__button { display: inline-flex; align-items: center; min-height: 44px; }
        @media (max-width: 1100px) { .branch-directory__premium-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .branch-directory__premium summary:focus-visible { outline: 3px solid #173e3b; outline-offset: 3px; }
        .branch-directory__premium p { margin: .5rem 0 1rem; font-size: .86rem; line-height: 1.5; color: #526562; }
        dialog.branch-directory__backdrop { border: 0; background: transparent; margin: 0; max-width: none; max-height: none; width: 100vw; height: 100dvh; }
        dialog.branch-directory__backdrop:not([open]) { display: none; }
        dialog.branch-directory__backdrop::backdrop { background: rgba(13, 27, 30, .5); }
        .branch-directory__dialog { max-height: calc(100dvh - 2rem); overflow-y: auto; }
        @media (max-width: 600px) { .branch-directory__summary, .branch-directory__premium-grid { grid-template-columns: 1fr; } .branch-directory__tabs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 .75rem; overflow: visible; } .branch-directory__tab { text-align: left; } }
        @media(max-width:760px) {
            .branch-directory .branch-directory__grid {grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;align-items:stretch;border:0}
            .branch-directory .branch-directory__card {display:flex;flex-direction:column;align-items:stretch;min-width:0;gap:0;border:1px solid #dddcca;border-radius:14px;background:#fffef8;overflow:hidden;padding:0}
            .branch-directory .branch-directory__card .branch-directory__image {max-width:none;aspect-ratio:1.25;border-radius:0;min-width:0;padding:0}
            .branch-directory .branch-directory__image img {height:100% !important;object-fit:cover}
            .branch-directory .branch-directory__card-body {display:flex;flex:1;flex-direction:column;align-items:stretch;gap:7px;padding:10px;line-height:1.25}
            .branch-directory .branch-directory__card-body h3 {font-size:1rem;line-height:1.16;overflow-wrap:anywhere}
            .branch-directory .branch-directory__card-body>p,.branch-directory .branch-directory__meta span:first-child {display:none}
            .branch-directory .branch-directory__card-body .branch-directory__meta {margin:0;flex-wrap:wrap}
            .branch-directory .branch-directory__price {margin:0 0 auto;text-align:left;font-size:.86rem;white-space:normal;color:#1f4b3b}
            .branch-directory .branch-directory__card-body .branch-directory__button {width:100%;min-height:46px;white-space:normal;line-height:1.18;text-align:center;font-size:14px;padding:8px;justify-content:center}
            .branch-directory .branch-directory__card-body summary {list-style:none;min-height:44px;text-align:center;cursor:pointer}
            .branch-directory .branch-directory__card-body summary::-webkit-details-marker {display:none}
            .branch-directory .branch-directory__filters {margin-bottom:8px}
            .branch-directory .branch-directory__header {display:flex;align-items:center;gap:10px;justify-content:space-between;flex-wrap:wrap;padding:0}
            .branch-directory .branch-directory__header h1 {font-size:1.4rem;line-height:1.12;margin:0}
            .branch-directory .branch-directory__summary {grid-template-columns:repeat(3,minmax(0,1fr));gap:6px}
            .branch-directory .branch-directory__summary>div {padding:10px 6px;text-align:center}
            .branch-directory .branch-directory__summary dt {font-size:13px;min-height:34px;line-height:1.25}
            .branch-directory .branch-directory__summary dd {margin:3px 0}
            .branch-directory .branch-directory__tabs {gap:4px;margin:4px 0 12px;padding:4px;background:#fffdf1eb;border-radius:16px}
            .branch-directory .branch-directory__tab {padding:8px 6px;min-height:44px;text-align:center;border:0;border-radius:12px}
            .branch-directory .branch-directory__tab[aria-selected="true"] {background:#173b2d;color:#fff}
            .branch-directory .branch-directory__button,.branch-directory .branch-directory__dialog-close {min-height:44px}
            .branch-directory .branch-directory__filter-title,.branch-directory .branch-directory__result-head {position:absolute;width:1px;height:1px;clip-path:inset(50%);overflow:hidden;margin:0}
            .branch-directory .branch-directory__categories {display:none}
            .branch-directory .branch-directory__category-select {display:block;margin-top:8px;min-width:0}
            .branch-directory .branch-directory__jump {margin:0;padding:10px 0;font-size:14px;min-height:44px}
            .branch-directory .branch-directory__layout {display:block}
            .branch-directory .branch-directory__dialog-body {padding:1rem}
            .branch-directory .branch-directory__dialog-actions {flex-wrap:wrap}
            .branch-directory .branch-directory__dialog-actions>div:has(.branch-directory__button) {flex:1 1 9rem}
            .branch-directory .branch-directory__dialog-actions :is(form,.branch-directory__button) {width:100%}
            .branch-directory .branch-directory__dialog-actions>div:not(:has(.branch-directory__button)) {display:none}
            .branch-directory .branch-directory__copy {line-height:1.35;margin:4px 0;font-size:14px}
            .branch-directory .branch-directory__card-body h3 {font-weight:700}
            .branch-directory .branch-directory__card-body .branch-directory__button {min-height:50px}
            .branch-directory .branch-directory__layout {padding-top:10px}
        }
    </style>

    <div class="branch-directory" x-data="{
        tab: @js($initialTab), tabs: ['plan', 'branches', 'add', 'setup'],
        query: '', category: 'all', selected: null, opener: null, guidanceOpener: null, visibleCount: {{ $moduleCards->count() }},
        categoryCounts: {}, submitting: false, categories: @js($categories->all()),
        inTab(el) {
            return this.tab === 'branches' ? el.dataset.owned === '1' : this.tab === 'setup' ? (el.dataset.setup === '1' || el.dataset.pending === '1') : el.dataset.owned !== '1';
        },
        matches(el) {
            return this.inTab(el) && (this.category === 'all' || el.dataset.category === this.category) && (el.dataset.search || '').includes(this.query.trim().toLowerCase());
        },
        updateCount() {
            const cards = [...this.$root.querySelectorAll('[data-branch-card]')].filter(el => this.inTab(el));
            const counts = { all: cards.length };
            cards.forEach(el => { const key = el.dataset.category; counts[key] = (counts[key] || 0) + 1; });
            this.categoryCounts = counts;
            this.visibleCount = cards.filter(el => this.matches(el)).length;
        },
        setCategory(category) { this.category = category; this.updateCount(); },
        setTab(tab, focus = false) {
            if (!this.tabs.includes(tab)) return;
            // The tab is already visible. Focus it before hiding the shortcut's panel.
            if (focus) document.getElementById('branch-tab-' + tab)?.focus();
            this.tab = tab; this.query = ''; this.category = 'all'; this.updateCount();
            const url = new URL(window.location.href); url.searchParams.set('tab', tab); window.history.replaceState({}, '', url);
        },
        moveTab(amount) { this.setTab(this.tabs[(this.tabs.indexOf(this.tab) + amount + this.tabs.length) % this.tabs.length], true); },
        trapDialog(event) {
            const items = [...event.currentTarget.querySelectorAll('a[href], summary, button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled])')].filter(el => el.getClientRects().length > 0);
            if (!items.length) { event.preventDefault(); return; }
            event.preventDefault();
            const index = items.indexOf(document.activeElement);
            const next = index < 0 ? (event.shiftKey ? items.length - 1 : 0) : (index + (event.shiftKey ? -1 : 1) + items.length) % items.length;
            items[next].focus();
        },
        openBranch(trigger) {
            this.submitting = false;
            this.opener = trigger;
            this.$refs.optionalSteps.open = false;
            this.selected = JSON.parse(trigger.closest('[data-branch-card]').dataset.branchCard);
            this.$nextTick(() => this.$refs.dialog.showModal());
        },
        closeBranch() { this.$refs.dialog.close(); this.selected = null; this.$nextTick(() => this.opener?.focus()); },
        openGuidance(trigger) { this.guidanceOpener = trigger || document.activeElement; this.$refs.guidanceDialog.showModal(); },
        closeGuidance() { this.$refs.guidanceDialog.close(); this.$nextTick(() => this.guidanceOpener?.focus()); },
    }" @pageshow.window="submitting = false" x-init="$watch('query', () => updateCount()); updateCount()">
        @if(session('status_error'))
            <p role="alert" class="text-sm font-medium text-rose-800">{{ session('status_error') }}</p>
        @endif
        <header class="branch-directory__header" x-show="tab === 'plan'">
            <h1>Plan and Branches</h1>
            @if($blueprintRows !== [])
                <button type="button" class="branch-directory__button branch-directory__button--quiet" @click="openGuidance($event.currentTarget)">Setup guidance</button>
            @endif
            @if($blueprintContext['is_demo'] ?? false)
                <span>Demo workspace</span>
            @elseif($blueprintContext['is_sandbox'] ?? false)
                <span>Sandbox workspace</span>
            @endif
        </header>

        <nav class="branch-directory__tabs" role="tablist" aria-label="Plan and branch settings" @keydown.right.prevent="moveTab(1)" @keydown.left.prevent="moveTab(-1)" @keydown.home.prevent="setTab('plan', true)" @keydown.end.prevent="setTab('setup', true)">
            @foreach(['plan' => 'Your plan', 'branches' => 'Your branches', 'add' => 'Add software', 'setup' => 'Setup'] as $key => $label)
                <button id="branch-tab-{{ $key }}" class="branch-directory__tab" role="tab" type="button" :aria-selected="tab === '{{ $key }}'" :tabindex="tab === '{{ $key }}' ? 0 : -1" aria-controls="{{ $key === 'plan' ? 'branch-panel-plan' : 'branch-panel-catalog' }}" @click="setTab('{{ $key }}')">{{ $label }}</button>
            @endforeach
        </nav>

        <section id="branch-panel-plan" class="branch-directory__overview" role="tabpanel" aria-labelledby="branch-tab-plan" x-show="tab === 'plan'">
            <div><h2>{{ $currentPlan['label'] ?? 'Your current package' }}</h2><p>Your signed agreement defines pricing, usage and any additional services.</p></div>
            @include('marketing.partials.branch-billing')
            <dl class="branch-directory__summary">
                <div><dt>Ready</dt><dd>{{ $readyCount }}</dd></div>
                <div><dt>Setup needed</dt><dd>{{ $setupCount }}</dd></div>
                <div><dt>Awaiting review</dt><dd>{{ $pendingCount }}</dd></div>
            </dl>
            @if($premiumSummaryKnown ?? true)
                <p>{{ $premiumOwnedCount }} advanced {{ $premiumOwnedCount === 1 ? 'product is' : 'products are' }} part of this workspace. {{ $premiumAttentionCount }} {{ $premiumAttentionCount === 1 ? 'needs' : 'need' }} attention.</p>
            @else
                <p>Advanced software status needs review. Open Your branches to see the next step.</p>
            @endif
            <div class="branch-directory__next">
                <strong>{{ $setupCount + $premiumAttentionCount > 0 ? 'Finish setting up your tools' : ($pendingCount ? 'Check your requests' : 'Choose your next tool') }}</strong>
                <p>Review pricing and requirements before you confirm.</p>
                <div class="branch-directory__header-links">
                    @if($hasFollowUp)
                        <button class="branch-directory__button" type="button" @click="setTab('setup', true)">Continue setup</button>
                    @endif
                    <button @class(['branch-directory__button', 'branch-directory__button--quiet' => $hasFollowUp]) type="button" @click="setTab('add', true)">{{ $canManage ? 'Add a Branch' : 'Browse Branches' }}</button>
                    <button class="branch-directory__button branch-directory__button--quiet" type="button" @click="setTab('branches', true)">See your branches</button>
                </div>
            </div>
            <div class="branch-directory__header-links">
                @if($canRequestSoftware ?? false)
                    <a href="{{ route('custom-module-requests.create', $tenantArgs) }}">Request something custom</a>
                @endif
                @if($canViewAgreement ?? false)
                    <a href="{{ route('agreements.index', $tenantArgs) }}">Review your agreement and receipts</a>
                @else
                    <p>Your workspace owner manages agreement and billing details.</p>
                @endif
            </div>
        </section>

        <section id="branch-panel-catalog" role="tabpanel" :aria-labelledby="'branch-tab-' + tab" x-show="tab !== 'plan'" x-cloak>
            @unless($hostedBillingReady ?? false)
                <p class="branch-directory__copy" x-show="tab === 'add'">Add-on checkout is not active here.</p>
            @endunless
            @unless($canManage)
                <p class="branch-directory__copy">You can review this workspace. Ask your workspace administrator to make changes.</p>
            @endunless
            <div class="branch-directory__catalog-head" x-show="tab !== 'setup'">
                <h1 class="text-xl font-semibold" x-show="tab === 'add'">Find a Branch</h1>
                <h1 class="text-xl font-semibold" x-show="tab === 'branches'">Your Branches</h1>
                <a class="branch-directory__jump" href="#branch-advanced">Advanced software</a>
            </div>
            <div x-show="tab === 'setup'"><h1 class="text-xl font-semibold">Finish setup</h1><p class="branch-directory__copy">Review next steps and pending requests.</p></div>
        <div class="branch-directory__layout">

            <aside class="branch-directory__filters" aria-label="Filter Branches">
                <label class="branch-directory__filter-title" for="branch-search">Find a Branch</label>
                <input id="branch-search" class="branch-directory__search" type="search" x-model="query" placeholder="Search Branches" autocomplete="off">
                <p class="branch-directory__filter-title" style="margin-top: 1.5rem">Categories</p>
                <select class="branch-directory__search branch-directory__category-select" aria-label="Filter by category" @change="setCategory($event.target.value)" :value="category">
                    <option value="all" x-text="'All Branches (' + (categoryCounts.all || 0) + ')'"></option>
                    <template x-for="item in categories.filter(item => categoryCounts[item.key])" :key="item.key">
                        <option :value="item.key" x-text="item.label + ' (' + categoryCounts[item.key] + ')'"></option>
                    </template>
                </select>
                <div class="branch-directory__categories">
                    <button class="branch-directory__category" type="button" :aria-pressed="category === 'all'" @click="setCategory('all')">All Branches <small x-text="categoryCounts.all"></small></button>
                    @foreach($categories as $category)
                        <button class="branch-directory__category" type="button" x-show="categoryCounts[@js($category['key'])]" :aria-pressed="category === @js($category['key'])" @click="setCategory(@js($category['key']))">{{ $category['label'] }} <small x-text="categoryCounts[@js($category['key'])]"></small></button>
                    @endforeach
                </div>
            </aside>

            <div class="min-w-0">
                <div class="branch-directory__result-head">
                    <div><h2 x-text="tab === 'branches' ? 'Your core branches' : tab === 'setup' ? 'Setup and requests' : 'Browse Branches'">Browse Branches</h2><p aria-live="polite" aria-atomic="true" x-text="visibleCount + (visibleCount === 1 ? ' Branch' : ' Branches') + ' shown'"></p></div>
                    <p>{{ $currentPlan['label'] ?? 'Your current plan' }}</p>
                </div>
                <div class="branch-directory__grid">
                    @foreach($moduleCards as $card)
                        <article class="branch-directory__card" data-branch-card="{{ json_encode($card, JSON_UNESCAPED_SLASHES) }}" data-owned="{{ $card['owned'] ? '1' : '0' }}" data-setup="{{ $card['needs_setup'] ? '1' : '0' }}" data-pending="{{ $card['pending'] ? '1' : '0' }}" data-focused="{{ $card['focused'] ? 'true' : 'false' }}" data-category="{{ $card['category'] }}" data-search="{{ strtolower(implode(' ', [$card['name'], $card['description'], $card['category_label'], $card['outcome']])) }}" x-show="matches($el)" x-cloak>
                            @if($card['action'] && $card['action']['kind'] === 'link')
                                <a class="branch-directory__image" href="{{ $card['action']['url'] }}" aria-label="Open {{ $card['name'] }} Branch">
                            @elseif($card['action'])
                                <button class="branch-directory__image" type="button" @click="openBranch($event.currentTarget)" aria-label="Review {{ $card['name'] }}">
                            @else
                                <div class="branch-directory__image" aria-hidden="true">
                            @endif
                                <img src="{{ $card['cover_image'] }}" width="600" height="320" alt="" loading="lazy" style="width:100%;height:auto">
                            @if($card['action'] && $card['action']['kind'] === 'link')
                                </a>
                            @elseif($card['action'])
                                </button>
                            @else
                                </div>
                            @endif
                            <div class="branch-directory__card-body">
                                <div class="branch-directory__meta"><span>{{ $card['category_label'] }}</span><span>{{ $card['state_label'] }}</span></div>
                                <h3>{{ $card['name'] }}</h3>
                                <p>{{ config('branch_examples.'.$card['key'], $card['description']) }}</p>
                                <div class="branch-directory__price">{{ $card['price'] }}</div>
                                @if($card['action'])
                                    @if($card['action']['kind'] === 'link')
                                        <a class="branch-directory__button" href="{{ $card['action']['url'] }}">{{ $card['action']['label'] }}</a>
                                    @else
                                        <button class="branch-directory__button" type="button" @click="openBranch($event.currentTarget)">{{ $card['action']['label'] }}</button>
                                    @endif
                                @else
                                    <button class="branch-directory__button branch-directory__button--quiet" type="button" @click="openBranch($event.currentTarget)">View setup guide</button>
                                @endif
                                @if($card['owned'] && isset($branchMenu[$card['key']]))
                                    @include('marketing.partials.branch-menu')
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="branch-directory__empty" x-show="visibleCount === 0" x-cloak>
                    <p x-show="query || category !== 'all'">No Branches match those filters.</p>
                    <button type="button" class="branch-directory__button branch-directory__button--quiet mt-3" x-show="query || category !== 'all'" @click="query = ''; setCategory('all')">Clear filters</button>
                    <p x-show="!query && category === 'all'" x-text="tab === 'setup' ? 'No core Branches need setup or review.' : tab === 'branches' ? 'No core Branches here yet. Explore Add software.' : 'No more core Branches to add. Check Your branches.'"></p>
                </div>
            </div>
        </div>
            <div class="branch-directory__advanced" id="branch-advanced" tabindex="-1" x-show="tab !== 'setup' || @js($premiumRows->contains('needs_attention', true) || !($premiumSummaryKnown ?? true))">
                <h2 x-show="tab === 'setup'" class="text-xl font-semibold">Advanced software to review</h2>
                <div x-show="tab === 'add'"><h2 class="text-xl font-semibold">Separate premium software</h2><p>Teams, Trajectory, and Markets &amp; Makers have separate pricing and a review before activation.</p></div>
                <div x-show="tab === 'branches'"><h2 class="text-xl font-semibold">Your advanced software</h2><p>See what is part of this workspace and what still needs attention.</p></div>
                @unless($premiumSummaryKnown ?? true)
                    <p role="status">Software status could not be confirmed. Ask your workspace owner or try again.</p>
                @endunless
                @if(($premiumSummaryKnown ?? true) && $premiumOwnedCount === 0)
                    <p x-show="tab === 'branches'">No advanced software is assigned to this workspace. Review the choices in Add software.</p>
                @elseif(($premiumSummaryKnown ?? true) && $premiumOwnedCount === $premiumRows->count())
                    <p x-show="tab === 'add'">Your advanced software is already listed in Your branches.</p>
                @endif
                <div class="branch-directory__premium-grid" aria-label="Advanced software status">
                    @foreach((array) ($premiumProducts ?? []) as $product)
                        <article class="branch-directory__premium" data-premium-product="{{ $product['key'] }}" data-premium-owned="{{ $product['owned'] === null ? 'unknown' : ($product['owned'] ? '1' : '0') }}" data-premium-state="{{ $product['state'] }}"
                            x-show="tab === 'add' ? {{ $product['owned'] !== true ? 'true' : 'false' }} : tab === 'setup' ? {{ $product['needs_attention'] ? 'true' : 'false' }} : {{ $product['owned'] !== false ? 'true' : 'false' }}">
                            <h3>{{ $product['name'] }}</h3>
                            <p><strong>{{ $product['state_label'] }}</strong></p>
                            <p>{{ $product['description'] }}</p>
                            <details><summary>What happens next</summary>
                                @if($product['components'] !== [])
                                    <ul>@foreach($product['components'] as $component)<li>{{ $component['name'] }} · {{ $component['label'] }}</li>@endforeach</ul>
                                @endif
                                <p>Workspace access does not confirm payment setup or external connections. Your workspace owner can review those separately.</p>
                            </details>
                            @if($product['open_url'])
                                <a class="branch-directory__button branch-directory__button--quiet" href="{{ $product['open_url'] }}">Open {{ $product['name'] }}</a>
                            @elseif($product['owned'] === false && ($canRequestSoftware ?? false))
                                <a class="branch-directory__button branch-directory__button--quiet" href="{{ route('custom-module-requests.create', $tenantArgs + ['intent' => 'branch_review', 'premium' => $product['key']]) }}">Discuss {{ $product['name'] }}</a>
                            @endif
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        @if($blueprintRows !== [])
            <dialog @keydown.tab="trapDialog($event)" class="branch-directory__backdrop" x-ref="guidanceDialog" @click.self="closeGuidance()" @cancel.prevent="closeGuidance()" aria-label="Setup guidance">
                <section class="branch-directory__dialog" tabindex="-1" aria-label="Setup guidance">
                    <div class="branch-directory__dialog-body">
                        <div class="branch-directory__dialog-step">Your setup</div>
                        <h2>Recommended for your setup</h2>
                        <p>These are planning suggestions only. They do not change your access or billing.</p>
                        <div class="branch-directory__recommendations">
                            @foreach($blueprintRows as $row)
                                <div class="branch-directory__recommendation">
                                    <strong>{{ $row['label'] ?? 'Branch' }} · {{ $row['display_state_label'] ?? 'Planned' }}</strong>
                                    <span>{{ $row['reason'] ?? 'Recommended by your setup profile.' }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="branch-directory__dialog-actions">
                            <button class="branch-directory__dialog-close" type="button" @click="closeGuidance()">Close</button>
                        </div>
                    </div>
                </section>
            </dialog>
        @endif

        <dialog @keydown.tab="trapDialog($event)" class="branch-directory__backdrop" x-ref="dialog" @click.self="closeBranch()" @cancel.prevent="closeBranch()" :aria-label="selected ? selected.name + ' setup' : 'Branch setup'">
            <section class="branch-directory__dialog">
                <img class="branch-directory__dialog-image" :src="selected?.cover_image" alt="">
                <div class="branch-directory__dialog-body">
                    <h2 tabindex="-1" x-text="selected?.name"></h2>
                    <p x-text="selected?.outcome"></p>
                    <p><strong x-text="selected?.price"></strong></p>
                    <div x-show="selected?.what_you_need?.length">
                        <h3 class="mt-3 font-semibold">What you’ll need</h3>
                        <ul class="branch-directory__dialog-list"><template x-for="(item, index) in (selected?.what_you_need || [])" :key="index"><li x-text="item"></li></template></ul>
                    </div>
                    <p x-show="selected?.action?.kind === 'assisted'">Request pricing and setup details. Your access and billing stay the same.</p>
                    <p x-show="selected?.action?.kind === 'request'">Everbranch will review this request. Sending it won’t start a subscription.</p>
                    <p x-show="selected?.pending">Your request is awaiting review.</p>
                    <p x-show="!selected?.action && !selected?.pending" x-text="selected?.setup_description || 'Ask your workspace administrator for access.'"></p>
                    <details x-show="selected?.setup_steps?.length || selected?.help_text" x-ref="optionalSteps">
                        <summary class="cursor-pointer py-3 font-semibold">Setup details</summary>
                        <ol class="branch-directory__dialog-list"><template x-for="(step, index) in (selected?.setup_steps || [])" :key="index"><li x-text="step"></li></template></ol>
                        <p x-show="selected?.help_text" x-text="selected?.help_text"></p>
                    </details>
                    <div class="branch-directory__dialog-actions">
                        <button class="branch-directory__dialog-close" type="button" @click="closeBranch()">Cancel</button>
                        <div>
                            <template x-if="!selected?.pending && selected?.action && !['link', 'assisted'].includes(selected.action.kind)">
                                <form method="POST" :action="selected.action.url" @submit="if (submitting) { $event.preventDefault() } else { submitting = true }">
                                    @csrf
                                    <button class="branch-directory__button" type="submit" :disabled="submitting" x-text="submitting ? 'Please wait…' : selected.action.kind === 'purchase' ? 'Review price and terms' : selected.action.label"></button>
                                </form>
                            </template>
                            <template x-if="!selected?.pending && ['link', 'assisted'].includes(selected?.action?.kind)"><a class="branch-directory__button" :href="selected.action.url" x-text="selected.action.kind === 'assisted' ? 'Request a review' : selected.action.label"></a></template>
                        </div>
                    </div>
                </div>
            </section>
        </dialog>
    </div>
</x-layouts::app>
