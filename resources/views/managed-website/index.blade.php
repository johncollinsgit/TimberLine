<x-layouts::app.sidebar title="Website">
    <flux:main>
        @php
            $setupHasErrors = collect(['theme_key', 'contact_name', 'contact_email', 'contact_phone', 'hours', 'service_area', 'service_title', 'service_description'])->contains(fn ($field) => $errors->has($field));
            $setupErrorStep = $errors->has('theme_key') ? 2 : (($errors->has('service_title') || $errors->has('service_description')) ? 4 : ($setupHasErrors ? 3 : 1));
            $privateTrial = data_get($trial ?? [], 'registered_trial', false) && data_get($trial ?? [], 'state') !== 'paid';
            $previewPage = $site ? ($pages->firstWhere('slug', '/') ?: $pages->first()) : null;
            $canViewDrafts = $canViewDrafts ?? $isEditorEnabled;
            $canPublishSite = $canPublishSite ?? $isPublishingEnabled;
            $publishedHomeAvailable = $publishedHomeAvailable ?? false;
            $displayOff = ! ($isPublicRenderEnabled ?? true);
            $requiredSteps = collect($checklist ?? [])->where('key', '!=', 'publish');
            $remainingSteps = $requiredSteps->where('complete', false);
            $savedThemeKey = data_get($site?->draftSiteVersion?->settings ?? $site?->settings, 'theme_key', 'custom');
            $selectedThemeKey = old('theme_key', $site ? $savedThemeKey : ($recommendedThemeKey ?? data_get($themes, '0.key')));
        @endphp
        <div class="eb-website-overview mx-auto max-w-6xl space-y-5 pb-12">
            @php
                $showStoreMenu = $site && $canViewDrafts && data_get($retailGuide ?? [], 'can_manage_catalog', true)
                    && app(\App\Services\ManagedWebsite\StoreReadiness::class)->isStore($tenant);
            @endphp
            @if($showStoreMenu)
                @include('managed-website.catalog.nav', ['trialCatalog' => $privateTrial, 'canEdit' => $isEditorEnabled])
            @endif
            @if(session('status'))<div class="border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-950" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950" role="alert">
                    <p class="font-semibold">Check your details.</p>
                    <ul class="mt-2 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    @if($setupHasErrors)
                        <button class="mt-3 font-semibold underline" type="button" onclick="document.getElementById('website-setup').showModal()">Edit details</button>
                    @endif
                </div>
            @endif
            <header class="eb-admin-page-header">
                <div class="eb-admin-page-title">
                    <span class="eb-admin-page-icon" aria-hidden="true"><flux:icon.globe-alt class="size-5" /></span>
                    <h1>Website</h1>
                </div>
                @if($isEditorEnabled)
                    <div class="eb-admin-page-actions">
                        @if($publishedHomeAvailable)<a class="eb-admin-button" target="_blank" rel="noopener" href="{{ $publicUrl }}">View site</a>@endif
                        <button class="eb-admin-button" type="button" data-website-setup-step="{{ $site ? 3 : 1 }}" onclick="document.getElementById('website-setup').showModal()">{{ $site ? 'Edit details' : 'Set up website' }}</button>
                        @if($previewPage)
                            <a class="eb-admin-button eb-admin-button--primary" href="{{ route('managed-website.editor', ['page' => $previewPage, 'tenant' => $tenant->slug]) }}">Edit website</a>
                        @endif
                    </div>
                @endif
            </header>
            @include('onboarding.partials.trial-status')
            @if(! $isEditorEnabled && ! $canViewDrafts)
                <section class="border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">Website access is still being approved for this workspace. Nothing public, billable, or connected has been created.</section>
            @elseif(! $site)
                @if($isEditorEnabled)
                <section class="eb-admin-panel p-6" aria-labelledby="website-ready-heading">
                    <p class="text-xs font-bold uppercase tracking-[.14em] text-emerald-800">Ready to begin</p>
                    <h2 id="website-ready-heading" class="mt-2 text-2xl font-bold tracking-tight text-zinc-950">Build your first private draft</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-zinc-600">Choose a starting design and add the business details you want customers to see. Your draft stays private. Publishing, domain setup and billing are separate steps.</p>
                    <button class="eb-admin-button eb-admin-button--primary mt-5" type="button" data-website-setup-step="1" onclick="document.getElementById('website-setup').showModal()">Start website setup</button>
                </section>
                @else
                    <section class="eb-admin-panel rounded-[20px] p-6"><p>No website drafts yet. Activate your plan when you are ready to build.</p></section>
                @endif
            @else
                @php
                    $draftTheme = $site->draftSiteVersion;
                @endphp
                @php $siteDomains = $site->domains->whereIn('status', ['pending', 'verified', 'active'])->sortByDesc('is_primary'); @endphp

                <section class="eb-admin-panel p-5" aria-label="Website status">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="sr-only">Website status</p>
                            @unless($draftTheme?->thumbnail_path || $previewPage)
                                <p class="break-all text-sm text-zinc-600">{{ parse_url($platformUrl, PHP_URL_HOST) }}</p>
                            @endunless
                            <h2 class="mt-1 text-xl font-semibold text-zinc-950">{{ $publishedHomeAvailable ? 'Your homepage is published' : ($site->public_enabled ? ($displayOff ? 'Website saved · Public display off' : 'Public homepage unavailable') : 'Your draft is private') }}</h2>
                            <p class="mt-1 max-w-xl text-sm leading-6 text-zinc-600">
                                @if($publishedHomeAvailable)
                                    Visitors see the last published version. Preview your edits before publishing again.
                                @elseif($site->public_enabled && $displayOff)
                                    Visitors cannot see this website while public display is off. You can still preview your pages here.
                                @elseif($site->public_enabled)
                                    Check the published homepage and address with your workspace administrator.
                                @elseif($privateTrial)
                                    Preview your pages here. Activate your plan when you’re ready to publish.
                                @elseif($remainingSteps->isNotEmpty())
                                    Next up · {{ $remainingSteps->first()['label'] }}
                                @else
                                    Check the private preview on your phone and computer before publishing.
                                @endif
                            </p>
                        </div>
                        @if($previewPage && $canViewDrafts)
                            <a class="eb-admin-button" href="{{ route('managed-website.editor.preview.site', ['page' => $previewPage, 'tenant' => $tenant->slug]) }}">Preview saved draft</a>
                        @endif
                    </div>
                    @if(($retailGuide ?? null) || data_get($storefront ?? [], 'is_retail_starter') || data_get($retailCards ?? [], 'products.0'))
                        <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-zinc-200 pt-4 text-sm">
                            <div>
                                <dt class="font-semibold text-zinc-950">Website checkout</dt>
                                <dd class="text-zinc-600">{{ $privateTrial || data_get($storefront ?? [], 'quote_only') || !data_get($storefront ?? [], 'merchant_ready') ? 'Off' : 'Setup checks passed. Verify a sale separately.' }}</dd>
                            </div>
                            <div>
                                <dt class="font-semibold text-zinc-950">Website shipping</dt>
                                <dd class="text-zinc-600">{{ !$privateTrial && ($shippingRollout ?? false) ? 'Available for setup. Verify rates and labels separately.' : 'Off' }}</dd>
                            </div>
                        </dl>
                        <p class="mt-2 text-xs text-zinc-600">Publishing pages does not switch checkout or shipping from another store.</p>
                    @endif
                </section>

                <nav class="eb-admin-page-actions" aria-label="Website tools">
                    <a class="eb-admin-button" href="#website-pages">Pages</a>
                    @if($isEditorEnabled)<a class="eb-admin-button" href="#theme-library-heading">Design</a>@endif
                    @unless($privateTrial)
                        @if(!$showStoreMenu && $isEditorEnabled && data_get($retailGuide ?? [], 'can_manage_catalog', true))
                            <a class="eb-admin-button" href="{{ route('managed-website.products.index', ['tenant' => $tenant->slug]) }}">Shop</a>
                        @endif
                    @endunless
                    @if(!$privateTrial || ($canEditAddress ?? false))
                        <a class="eb-admin-button" href="#website-domains" aria-controls="website-domains">Domains</a>
                    @endif
                </nav>
                @if($draftTheme?->thumbnail_path || $previewPage)
                <section class="eb-site-theme-card" aria-labelledby="active-website-heading">
                    <div class="eb-site-preview-stage">
                        @if($draftTheme?->thumbnail_path)
                            <div class="eb-site-browser-frame">
                                <div class="eb-site-browser-bar"><span></span><span></span><span></span><strong>{{ parse_url($platformUrl, PHP_URL_HOST) }}</strong></div>
                                <img src="{{ route('managed-website.thumbnails.show', ['siteVersion' => $draftTheme]) }}" alt="Current website draft screenshot">
                            </div>
                        @elseif($previewPage)
                            <div class="eb-site-browser-frame">
                                <div class="eb-site-browser-bar"><span></span><span></span><span></span><strong>{{ parse_url($platformUrl, PHP_URL_HOST) }}</strong></div>
                                <iframe title="Website draft preview" src="{{ route('managed-website.editor.preview', ['page' => $previewPage, 'overview' => 1]) }}"></iframe>
                            </div>
                        @endif
                    </div>
                    <div class="eb-site-theme-footer">
                        <div>
                            <div class="eb-site-theme-name">
                                <h2 id="active-website-heading">{{ data_get($draftTheme?->settings, 'theme_name', data_get($site->settings, 'theme_name', 'Website')) }}</h2>
                                @if($previewPage)<x-ui.status-badge tone="neutral">Draft preview</x-ui.status-badge>@endif
                            </div>
                            <p>{{ parse_url($platformUrl, PHP_URL_HOST) }} · {{ $pages->count() }} {{ str('page')->plural($pages->count()) }}</p>
                        </div>

                    </div>
                </section>
                @endif

                @if(!$privateTrial && ($isEditorEnabled || $canPublishSite))
                    <section class="eb-admin-panel p-5" aria-label="Publishing checklist">
                        <h2 class="text-base font-semibold">
                            {{ $remainingSteps->isEmpty() ? 'Ready to publish' : 'Before you publish' }}
                            <span class="ml-2 text-sm font-normal text-zinc-600">{{ $requiredSteps->count() - $remainingSteps->count() }} of {{ $requiredSteps->count() }} complete</span>
                        </h2>
                        <ol class="my-3 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                            @foreach($requiredSteps as $item)
                                <li class="{{ $item['complete'] ? 'text-emerald-800' : 'font-semibold text-zinc-900' }}">
                                    <span aria-hidden="true">{{ $item['complete'] ? '✓' : '○' }}</span>
                                    <span class="sr-only">{{ $item['complete'] ? 'Ready' : 'Needed' }}</span>{{ $item['label'] }}
                                </li>
                            @endforeach
                        </ol>
                        @if($isEditorEnabled && $remainingSteps->contains('key', 'details'))
                            <button type="button" class="text-sm font-semibold underline" data-website-setup-step="3" onclick="document.getElementById('website-setup').showModal()">{{ ($isSelfServiceWebsite ?? false) ? 'Add business name and email' : 'Edit business details' }}</button>
                        @elseif($isEditorEnabled && $previewPage && $remainingSteps->contains('key', 'mobile'))
                            @include('managed-website.mobile-review')
                        @elseif($isEditorEnabled && $canPublishSite && $remainingSteps->isEmpty())
                            <form method="POST" action="{{ route('managed-website.publish', ['tenant' => $tenant->slug]) }}">
                                @csrf
                                <p class="mb-3 text-sm text-zinc-600">This publishes every draft page, the theme and navigation together.@if($displayOff) Public display is off. Visitors won’t see these changes yet.@endif</p>
                                <button class="eb-admin-button" type="submit">Publish all drafts</button>
                            </form>
                        @elseif(!$canPublishSite)
                            <p class="text-sm text-zinc-600">Publishing is unavailable for this account. Your drafts are saved.</p>
                        @endif
                    </section>
                @endif

                @if($retailGuide ?? null)@include('managed-website.retail-setup')@endif
                @if(app(\App\Services\ManagedWebsite\StoreReadiness::class)->isStore($tenant))
                    @include('managed-website.store-launch')
                @endif

                @include('managed-website.page-addresses')
                @if(!$privateTrial || ($canEditAddress ?? false))@include('managed-website.domain-guide')@endif
                @if($isEditorEnabled)
                    @include('managed-website.design-library')
                @endif
            @endif
        </div>
    </flux:main>
    @if($isEditorEnabled)
    <dialog id="website-setup" aria-labelledby="setup-title" class="m-auto rounded-2xl w-[min(92vw,620px)] border border-zinc-200 bg-white p-0 shadow-2xl backdrop:bg-zinc-950/40">
        <form method="POST" action="{{ route('managed-website.setup.save', ['tenant_id' => $tenant->id]) }}" class="p-6" data-wizard data-start-step="{{ $setupErrorStep }}">@csrf
            <input type="hidden" name="tenant_id" value="{{ $tenant->id }}">
            @unless($site)<input type="hidden" name="new_site" value="1">@endunless
            <p role="alert" data-save-error class="mb-3 hidden rounded-lg bg-amber-50 p-3 text-sm text-amber-950"></p>
            @if($site?->draft_site_version_id)<input type="hidden" name="site_version" value="{{ $site->draft_site_version_id }}">@endif
            <div class="flex items-center justify-between border-b border-zinc-200 pb-4"><div><p class="text-xs font-bold uppercase tracking-[.15em] text-emerald-800">Website setup</p><h2 id="setup-title" class="mt-1 text-xl font-bold text-zinc-950">{{ $site ? 'Edit website details' : 'Create your private draft' }}</h2>
                <p class="mt-2 text-sm text-zinc-600" role="status" data-step-count></p></div><button type="button" class="text-xl text-zinc-500" onclick="this.closest('dialog').close()" aria-label="Close">×</button></div>
            <progress class="mt-4 h-2 w-full accent-emerald-800" max="4" value="{{ $setupErrorStep }}" aria-label="Website setup progress"></progress>
            <section data-step="1" class="space-y-4 pt-5"><h3 class="text-lg font-bold">1. Your website</h3><p class="text-sm leading-6 text-zinc-600">Choose a design, add your contact details, then review what will appear on your homepage. You can change it all later.</p><div class="border border-zinc-200 bg-zinc-50 p-4 text-sm"><strong>Private draft first</strong><br>Review the pages and mobile preview before anything can be published.</div></section>
            <section data-step="2" class="hidden space-y-4 pt-5">
                <h3 class="text-lg font-bold">2. Choose a design</h3>
                @if($site)
                    <input type="hidden" name="theme_key" value="{{ $savedThemeKey }}">
                    <p class="text-sm text-zinc-600">Your saved design and pages stay in place. To replace a design, use Designs after saving your details.</p>
                @else
                <div class="grid gap-3">
                    @foreach($themes as $theme)
                        <label class="flex cursor-pointer gap-3 border border-zinc-200 p-4 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50/50">
                            <input type="radio" name="theme_key" value="{{ $theme['key'] }}" class="mt-1" @checked($selectedThemeKey === $theme['key'])>
                            <img src="{{ $theme['thumbnail'] }}" alt="" loading="lazy" class="h-20 w-28 rounded-xl object-cover"><span><strong class="block text-sm text-zinc-950">{{ $theme['name'] }} @if($theme['key'] === ($recommendedThemeKey ?? ''))<span class="font-normal text-emerald-800">· Recommended</span>@endif</strong><span class="mt-1 block text-sm leading-5 text-zinc-600">{{ $theme['description'] }}</span></span>
                        </label>
                    @endforeach
                </div>
                @endif
            </section>
            <section data-step="3" class="hidden space-y-4 pt-5"><h3 class="text-lg font-bold">3. Business details</h3><p class="text-sm text-zinc-600">These details appear on your website after publishing. {{ ($isSelfServiceWebsite ?? false) || ($retailPublicationPilot ?? false) || $privateTrial ? 'Add a name and email to publish. You can leave the rest blank.' : 'You can save now and finish the remaining details before you publish.' }}</p><div class="grid gap-3 sm:grid-cols-2"><label class="text-sm font-semibold">Business name<input name="contact_name" maxlength="120" value="{{ old('contact_name', $setup?->contact_name ?: $tenant->name) }}" class="mt-1 block w-full rounded border-zinc-300"></label><label class="text-sm font-semibold">Email<input name="contact_email" type="email" value="{{ old('contact_email', $setup?->contact_email) }}" class="mt-1 block w-full rounded border-zinc-300"></label><label class="text-sm font-semibold">Phone <span class="font-normal">(optional)</span><input name="contact_phone" value="{{ old('contact_phone', $setup?->contact_phone) }}" class="mt-1 block w-full rounded border-zinc-300"></label><label class="text-sm font-semibold">Hours <span class="font-normal">(optional)</span><input name="hours" value="{{ old('hours', $setup?->hours) }}" placeholder="Mon–Fri, 8am–5pm" class="mt-1 block w-full rounded border-zinc-300"></label><label class="text-sm font-semibold sm:col-span-2">Service area <span class="font-normal">(optional)</span><input name="service_area" value="{{ old('service_area', $setup?->service_area) }}" placeholder="Towns, counties, or neighborhoods you serve" class="mt-1 block w-full rounded border-zinc-300"></label></div></section>
            <section data-step="4" class="hidden space-y-4 pt-5">
                @if($retailPublicationPilot ?? false)
                    <h3 class="text-lg font-bold">4. Private preview</h3>
                    <p class="text-sm leading-6 text-zinc-600">Save your draft and preview it before publishing. Add products from your catalog.</p>
                @elseif($privateTrial)
                    <h3 class="text-lg font-bold">4. Private preview</h3>
                    <p class="text-sm leading-6 text-zinc-600">Save your draft, then try the desktop and mobile previews. Activate your plan to publish or connect a domain.</p>
                @else
                    <h3 class="text-lg font-bold">4. Add an offering <span class="font-normal text-zinc-500">(optional)</span></h3>
                    <p class="text-sm leading-6 text-zinc-600">Leave this blank to save just your website details. Entering a name creates an active quote item in your catalog. It may appear on an already published site. No payment is collected.</p>
                    <label class="block text-sm font-semibold">Offering name<input name="service_title" value="{{ old('service_title') }}" placeholder="Custom project consultation" class="mt-1 block w-full rounded border-zinc-300"></label>
                    <label class="block text-sm font-semibold">Clear description<textarea name="service_description" rows="3" placeholder="Tell customers what this offering includes and how to get started." class="mt-1 block w-full rounded border-zinc-300">{{ old('service_description') }}</textarea></label>
                @endif
            </section>
            <div class="mt-6 flex flex-wrap items-center justify-between gap-y-2 border-t border-zinc-200 pt-4">
                <button class="fb-btn fb-btn-secondary invisible" type="button" data-back>Back</button>
                <div data-next>
                    <button class="fb-btn fb-btn-primary" type="button">Continue</button>
                </div>
                <div class="hidden" data-finish>
                    <button class="fb-btn fb-btn-primary" type="submit">{{ $site ? 'Save details' : 'Save private draft' }}</button>
                </div>
            </div>
        </form>
    </dialog>
    <script>
        document.querySelectorAll('[data-wizard]').forEach(form => {
            const steps = [...form.querySelectorAll('[data-step]')];
            const progress = form.querySelector('progress');
            const next = form.querySelector('[data-next]');
            const finish = form.querySelector('[data-finish]');
            const back = form.querySelector('[data-back]');
            let step = Number(form.dataset.startStep) || 1;

            function render(number, focus = true) {
                step = Math.max(1, Math.min(steps.length, number));
                steps.forEach((panel, i) => panel.classList.toggle('hidden', i !== step - 1));
                form.querySelector('[data-step-count]').textContent = 'Step ' + step + ' of ' + steps.length;
                progress.value = step;
                back.classList.toggle('invisible', step === 1);
                next.classList.toggle('hidden', step === steps.length);
                finish.classList.toggle('hidden', step !== steps.length);
                finish.querySelector('button').disabled = step !== steps.length;
                if (focus) {
                    const heading = steps[step - 1].querySelector('h3');
                    heading.tabIndex = -1;
                    heading.focus({preventScroll: true});
                    form.closest('dialog').scrollTop = 0;
                }
            }
            document.querySelectorAll('[data-website-setup-step]').forEach(button => {
                button.addEventListener('click', () => render(Number(button.dataset.websiteSetupStep)));
            });
            next.addEventListener('click', () => {
                if (!steps[step - 1].querySelector(':invalid')) render(step + 1);
                else form.reportValidity();
            });
            back.addEventListener('click', () => render(step - 1));
            form.addEventListener('keydown', event => {
                if (event.key === 'Enter' && !event.isComposing && step < steps.length && event.target.matches('input')) {
                    event.preventDefault();
                    next.click();
                }
            });
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (step < steps.length) {
                    next.click();
                    return;
                }
                const save = finish.querySelector('button');
                if (save.disabled) return;
                const alert = form.querySelector('[data-save-error]');
                alert.classList.add('hidden');
                save.disabled = true;
                try {
                    const response = await fetch(form.action, {
                        method: 'POST', body: new FormData(form), redirect: 'error',
                        headers: {Accept: 'application/json'}
                    });
                    const result = await response.json();
                    if (response.ok && result.location) {
                        window.location.assign(result.location);
                        return;
                    }
                    const field = Object.keys(result.errors ?? {})[0];
                    if (field) {
                        const input = form.elements.namedItem(field);
                        const panel = form.querySelector('[name="' + CSS.escape(field) + '"]')?.closest('[data-step]');
                        if (panel) render(Number(panel.dataset.step));
                        input?.focus?.();
                        alert.textContent = result.errors[field][0];
                    } else {
                        alert.textContent = response.status === 409
                            ? 'This website changed. Your entries are still here. Reopen the website in another tab to compare.'
                            : 'Couldn’t save. Check your access to this business and try again.';
                    }
                } catch {
                    alert.textContent = 'Save unconfirmed. Check the website in another tab before trying again.';
                }
                alert.classList.remove('hidden');
                alert.scrollIntoView({block: 'nearest'});
                save.disabled = false;
            });
            form.addEventListener('invalid', event => {
                const panel = event.target.closest('[data-step]');
                if (panel && panel.classList.contains('hidden')) render(Number(panel.dataset.step));
            }, true);
            render(step, false);
        });
    </script>
    @endif
</x-layouts::app.sidebar>
