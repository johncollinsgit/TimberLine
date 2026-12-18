<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ManagedWebsite\WebsiteIncludedAddress;
use App\Services\Onboarding\FirstLoginWorkspaceProvisioner;
use App\Services\Onboarding\SelfServiceTrialService;
use App\Services\Tenancy\TenantBlueprintProfileService;
use App\Support\Onboarding\UsBusinessConfirmation;
use App\Support\Tenancy\TenantHostBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class FirstLoginWorkspaceController extends Controller
{
    public function availability(Request $request, WebsiteIncludedAddress $addresses): JsonResponse
    {
        $user = $request->user();
        abort_unless(config('self_service.registration_enabled') && $user instanceof User
            && $user->is_active && $user->hasVerifiedEmail()
            && (! $user->tenants()->exists() || FirstLoginWorkspaceProvisioner::canAddStore($user)), 403);
        $input = $request->validate([
            'name' => ['required_without:address', 'string', 'max:120'],
            'address' => ['required_without:name', 'string', 'max:63'],
        ]);
        $label = isset($input['address']) ? strtolower($input['address']) : $addresses->suggest($input['name']);
        $available = $addresses->available($label);

        return response()->json(['address' => $label, 'available' => $available,
            'url' => $available ? 'https://'.$addresses->hostname($label) : null])
            ->header('Cache-Control', 'private, no-store');
    }

    public function addStore(Request $request): Response
    {
        abort_unless(FirstLoginWorkspaceProvisioner::canAddStore($request->user()), 403);

        return response()->view('onboarding.self-service-workspace', [
            'workspaceName' => '', 'storeStart' => true, 'additionalStore' => true,
            'requestId' => (string) Str::uuid(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function storeAdditional(Request $request, FirstLoginWorkspaceProvisioner $provisioner, TenantHostBuilder $hosts): RedirectResponse
    {
        $owner = $request->user();
        abort_unless(FirstLoginWorkspaceProvisioner::canAddStore($owner), 403);
        $input = $request->validate([
            'workspace_name' => ['required', 'string', 'max:120'],
            'us_business' => ['accepted'],
            'request_id' => ['required', 'uuid'],
            'address' => ['nullable', 'string', 'max:63'],
        ], UsBusinessConfirmation::MESSAGES);
        $modules = app(\App\Services\Onboarding\BranchSelectionService::class)
            ->normalize(config('module_catalog.offers.store.included_module_keys', []), false);
        try {
            $result = $provisioner->provision($owner, $input['workspace_name'], 'candle_maker', $modules, [
                'business_template' => 'candle_maker', 'store_start' => true, 'branch_selection' => $modules,
                'start_path' => 'self', 'us_business' => true,
            ], isset($input['address']) ? strtolower($input['address']) : null, $input['request_id']);
        } catch (UniqueConstraintViolationException $error) {
            if (! isset($input['address']) || app(WebsiteIncludedAddress::class)->available(strtolower($input['address']))) {
                throw $error;
            }

            return back()->withInput()->withErrors(['address' => 'That address is unavailable. Try another name.']);
        }
        $request->session()->put('tenant_id', $result['tenant_id']);
        $destination = app(SelfServiceTrialService::class)->activeForTenant($result['tenant_id'])
            && config('managed_website.editor_enabled') ? 'managed-website.products.create' : 'dashboard';
        $path = route($destination, ['tenant_id' => $result['tenant_id']], false);

        return redirect()->to($hosts->canonicalLandlordUrlForPath($path) ?? $path);
    }

    public function show(TenantBlueprintProfileService $blueprintService): Response|RedirectResponse
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);

        if ($user->tenants()->exists()) {
            return redirect()->to(route('dashboard', absolute: false));
        }

        if (strtolower(trim((string) $user->role)) === 'platform_admin') {
            return redirect()->to(route('landlord.dashboard', absolute: false));
        }

        if (in_array((string) $user->requested_via, ['self_service_registration', 'google'], true) && ! $user->hasVerifiedEmail()) {
            return redirect()->route('self-service.verify.notice');
        }

        if (config('self_service.registration_enabled') && in_array((string) $user->requested_via, ['self_service_registration', 'google'], true)) {
            $template = $this->selfServiceTemplate($user, request());
            if (! $template) {
                return redirect()->route('platform.build')->with('status', 'Choose a template to continue.');
            }

            return response()->view('onboarding.self-service-workspace', [
                'workspaceName' => $this->defaultWorkspaceName($user),
                'selectedBusinessTemplate' => $template,
                'storeStart' => $this->storeStart($user, request()),
            ]);
        }

        $user->refresh();
        $savedDraft = (array) data_get($user->onboarding_guide_answers, 'workspace_draft', []);
        $draftFields = array_replace((array) ($savedDraft['fields'] ?? []), array_intersect_key((array) session()->getOldInput(), array_flip(['workspace_name', 'template_key', 'team_size', 'hardest_part', 'start_path', 'module_choices', 'owner_need'])));
        unset($draftFields['workspace_theme']);

        // New personable, popup-based flow (feature-flagged); falls back to the
        // original full-page guide while the flag is off.
        if (config('features.first_login_modal')) {
            return response()->view('onboarding.first-login-workspace', [
                'workspaceName' => filled($draftFields['workspace_name'] ?? null) ? $draftFields['workspace_name'] : $this->defaultWorkspaceName($user),
                'draftAnswers' => $draftFields, 'draftRevision' => (int) ($savedDraft['revision'] ?? 0),
                'businessTypes' => $this->businessTypeCards($blueprintService),
                'teamSizes' => $this->teamSizeOptions(),
                'hardestParts' => $this->hardestPartOptions(),
                'toolOptions' => $this->moduleOptions(),
                'recommendedTools' => $this->toolRecommendationMap(),
            ]);
        }

        $options = $blueprintService->formOptions();

        return response()->view('onboarding.first-login', [
            'authTenantPresentation' => [
                'tenant_label' => 'Everbranch Work',
                'hero_title' => 'Tell us what your business actually needs',
                'hero_subtitle' => 'A guided setup for owners who have enough tabs open already.',
                'hero_tagline' => 'Small business setup',
            ],
            'workspaceName' => filled($draftFields['workspace_name'] ?? null) ? $draftFields['workspace_name'] : $this->defaultWorkspaceName($user),
            'draftAnswers' => $draftFields, 'draftRevision' => (int) ($savedDraft['revision'] ?? 0),
            'templateOptions' => $this->templateCards($options['business_templates'] ?? []),
            'defaultTemplateKey' => 'trades_electrical',
            'guideQuestions' => $this->guideQuestions(),
            'guideSlides' => $this->guideSlides(),
            'moduleOptions' => $this->moduleOptions(),
            'appointmentSlots' => $this->appointmentSlots(),
            'bookedAppointmentSlots' => $this->bookedAppointmentSlots(),
        ]);
    }

    /** Save only this account's questionnaire, never create a tenant or grant access. */
    public function saveDraft(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active !== false && $user->email_verified_at, 403);
        $input = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'fields' => ['required', 'array:workspace_name,template_key,team_size,hardest_part,start_path,module_choices,owner_need,workspace_theme,resume_step,surface'],
            'fields.workspace_theme' => ['exclude'],
            'fields.workspace_name' => ['nullable', 'string', 'max:120'],
            'fields.template_key' => ['nullable', Rule::in($this->allowedTemplateKeys())],
            'fields.team_size' => ['nullable', Rule::in(array_keys($this->teamSizeOptions()))],
            'fields.hardest_part' => ['nullable', Rule::in(array_keys($this->hardestPartOptions()))],
            'fields.start_path' => ['nullable', Rule::in(['guided', 'self'])],
            'fields.module_choices' => ['nullable', 'array', 'max:20'],
            'fields.module_choices.*' => [Rule::in(array_keys($this->moduleOptions()))],
            'fields.owner_need' => ['nullable', 'array', 'max:4'],
            'fields.owner_need.*' => [Rule::in(array_keys($this->ownerNeedOptions()))],
            'fields.resume_step' => ['nullable', 'integer', 'between:0,7'],
            'fields.surface' => ['required', Rule::in(['popup', 'page'])],
        ]);
        $revision = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $input): int {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->tenants()->exists(), 409, 'This account already has a workspace.');
            $answers = (array) $locked->onboarding_guide_answers;
            $current = (int) data_get($answers, 'workspace_draft.revision', 0);
            abort_unless($current === (int) $input['revision'], 409, 'This draft changed in another session. Reload to continue.');
            $answers['workspace_draft'] = ['revision' => $current + 1, 'fields' => $input['fields']];
            $locked->onboarding_guide_answers = $answers;
            $locked->save();

            return $current + 1;
        });

        return response()->json(['saved' => true, 'revision' => $revision]);
    }

    public function store(Request $request, FirstLoginWorkspaceProvisioner $provisioner): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        if (in_array((string) $user->requested_via, ['self_service_registration', 'google'], true) && ! $user->hasVerifiedEmail()) {
            return redirect()->route('self-service.verify.notice');
        }

        if ($user->tenants()->exists()) {
            return redirect()->to(route('dashboard', absolute: false));
        }

        if (strtolower(trim((string) $user->role)) === 'platform_admin') {
            return redirect()->to(route('landlord.dashboard', absolute: false));
        }

        $template = null;
        if (config('self_service.registration_enabled') && in_array((string) $user->requested_via, ['self_service_registration', 'google'], true)) {
            $template = $this->selfServiceTemplate($user, $request);
            if (! $template) {
                return redirect()->route('platform.build')->with('status', 'Choose a template to continue.');
            }
            $request->merge(['template_key' => $template['blueprint_template'], 'start_path' => 'self']);
        }

        $validated = $request->validate([
            'workspace_name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:63'],
            ...($template ? ['us_business' => ['accepted']] : []),
            'template_key' => ['required', 'string', Rule::in($this->allowedTemplateKeys())],
            'hardest_part' => ['nullable', 'string', Rule::in(array_keys($this->hardestPartOptions()))],
            'team_size' => ['nullable', 'string', Rule::in(array_keys($this->teamSizeOptions()))],
            'owner_need' => ['nullable', 'array', 'max:4'],
            'owner_need.*' => ['string', Rule::in(array_keys($this->ownerNeedOptions()))],
            'start_path' => ['required', 'string', Rule::in(['guided', 'self'])],
            'appointment_slot' => [
                'nullable',
                'string',
                Rule::in(array_keys($this->appointmentSlots())),
                Rule::notIn($this->bookedAppointmentSlots()),
            ],
            'appointment_name' => ['nullable', 'string', 'max:120'],
            'appointment_email' => ['nullable', 'email', 'max:255'],
            'appointment_phone' => ['nullable', 'string', 'max:40'],
            'module_choices' => ['nullable', 'array', 'max:20'],
            'module_choices.*' => ['string', Rule::in(array_keys($this->moduleOptions()))],
        ], UsBusinessConfirmation::MESSAGES);

        $workspaceName = trim((string) $validated['workspace_name']);
        $selectedModuleKeys = $template ? [] : $this->normalizeSelectedModules((array) ($validated['module_choices'] ?? []));
        $selection = app(\App\Services\Onboarding\BranchSelectionService::class);
        $publicChoices = $template
            ? app(\App\Services\Onboarding\SelfServiceTemplateSelectionService::class)->branches($template['key'])
            : $selection->normalize((array) $request->session()->get(\App\Services\Onboarding\BranchSelectionService::SESSION_KEY, data_get($user->onboarding_guide_answers, 'branch_selection', [])), false);
        $store = $template && $this->storeStart($user, $request);
        if ($store) {
            $publicChoices = $selection->normalize(config('module_catalog.offers.store.included_module_keys', []), false);
        }
        if ($template) {
            $request->session()->put(\App\Services\Onboarding\BranchSelectionService::SESSION_KEY, $publicChoices);
        }
        $selectedModuleKeys = array_values(array_unique(array_merge($selectedModuleKeys, $publicChoices)));
        $guideAnswers = $this->guideAnswerPayload($validated, $selectedModuleKeys);
        if ($template) {
            $guideAnswers['us_business'] = true;
        }
        $guideAnswers['business_template'] = $template['key'] ?? $validated['template_key'];
        $guideAnswers['branch_selection'] = $publicChoices;
        if ($store) {
            $guideAnswers['store_start'] = true;
            $guideAnswers['store_branch'] = $request->session()->get('everbranch.store_branch', data_get($user->onboarding_guide_answers, 'store_branch'));
        }

        try {
            $result = $provisioner->provision(
                $user,
                $workspaceName,
                (string) $validated['template_key'],
                $selectedModuleKeys,
                $guideAnswers,
                $store && isset($validated['address']) ? strtolower($validated['address']) : null
            );
        } catch (UniqueConstraintViolationException $error) {
            if (! $store || ! isset($validated['address']) || app(WebsiteIncludedAddress::class)->available(strtolower($validated['address']))) {
                throw $error;
            }

            return back()->withInput()->withErrors(['address' => 'That address is unavailable. Try another name.']);
        } catch (RuntimeException) {
            return back()
                ->withErrors(['workspace_name' => 'Workspace creation did not complete. Please try again.'])
                ->withInput();
        }

        $request->session()->forget(['everbranch.store_start', 'everbranch.store_branch']);
        $request->session()->put('tenant_id', $result['tenant_id']);

        if (\App\Models\TenantAccessProfile::query()->where('tenant_id', $result['tenant_id'])->where('metadata->self_service_registration', true)->exists()) {
            if (app(\App\Services\Onboarding\SelfServiceTrialService::class)->activeForTenant((int) $result['tenant_id'])) {
                if ($store && config('managed_website.editor_enabled')) {
                    return redirect()->route('managed-website.products.create', ['tenant' => $result['tenant_slug']]);
                }

                return redirect()->route('workspace.guide', ['tenant' => $result['tenant_slug']])->with('status', 'Your private trial is ready.');
            }

            return redirect()->route('self-service.purchase', ['tenant' => $result['tenant_slug']])->with('status', 'Workspace created. Review your plan.');
        }

        return redirect()
            ->to(route('dashboard', ['tenant' => $result['tenant_slug']], false))
            ->with('status', 'Workspace created.');
    }

    private function storeStart(User $user, Request $request): bool
    {
        return $request->session()->get('everbranch.store_start', data_get($user->onboarding_guide_answers, 'store_start')) === true;
    }

    private function selfServiceTemplate(User $user, Request $request): ?array
    {
        $templates = app(\App\Services\Onboarding\SelfServiceTemplateSelectionService::class);
        $key = $this->storeStart($user, $request) ? 'candle_maker' : $request->session()->get(\App\Services\Onboarding\SelfServiceTemplateSelectionService::SESSION_KEY, data_get($user->onboarding_guide_answers, 'business_template'));

        return is_string($key) ? collect($templates->templates())->firstWhere('key', $key) : null;
    }

    /**
     * Domain-neutral business types for the popup, sourced from config-driven
     * blueprint templates (candle maker, landscaping, electrician, law, apparel,
     * generic, custom) so it works for any business without code changes.
     *
     * @return array<int,array{key:string,label:string,blurb:string}>
     */
    protected function businessTypeCards(TenantBlueprintProfileService $blueprintService): array
    {
        $blurbs = [
            'generic' => 'A clean, flexible workspace for any small business.',
            'candle_maker' => 'Orders, batches, products, and the makers behind them.',
            'landscaping' => 'Jobs, crews, properties, and seasonal work.',
            'electrician' => 'Jobs, estimates, parts, and scheduling for the field.',
            'law' => 'Clients, matters, and the work that moves them forward.',
            'apparel' => 'Products, orders, and the customers who love them.',
            'custom' => 'Not sure yet — we will shape it around how you work.',
        ];

        $cards = [];
        foreach ($blueprintService->templateOptions() as $key => $label) {
            $cards[] = [
                'key' => (string) $key,
                'label' => (string) $label,
                'blurb' => (string) ($blurbs[$key] ?? 'Shaped around how your business works.'),
            ];
        }

        return $cards;
    }

    /**
     * Light per-business-type "popular starting point" highlight for the tool
     * picker. Display-only guidance; picks are recorded as interests, not enabled.
     *
     * @return array<string,array<int,string>>
     */
    protected function toolRecommendationMap(): array
    {
        $common = ['customers', 'billing', 'messaging', 'reporting'];

        return [
            'generic' => $common,
            'custom' => $common,
            'candle_maker' => ['customers', 'billing', 'shopify', 'campaigns', 'reporting'],
            'apparel' => ['customers', 'billing', 'shopify', 'campaigns', 'reporting'],
            'landscaping' => ['customers', 'field_service', 'billing', 'messaging', 'reporting'],
            'electrician' => ['customers', 'field_service', 'billing', 'messaging', 'reporting'],
            'law' => ['customers', 'billing', 'messaging', 'reporting'],
        ];
    }

    /**
     * @param  array<string,string>  $options
     * @return array<int,array{key:string,label:string,description:string}>
     */
    protected function templateCards(array $options): array
    {
        return [
            [
                'key' => 'trades',
                'label' => (string) ($options['trades'] ?? 'Trades'),
                'description' => 'General trades workspace',
            ],
            [
                'key' => 'trades_electrical',
                'label' => (string) ($options['trades_electrical'] ?? 'Electrical'),
                'description' => 'Electrical preset',
            ],
            [
                'key' => 'trades_plumbing',
                'label' => (string) ($options['trades_plumbing'] ?? 'Plumbing'),
                'description' => 'Plumbing preset',
            ],
            [
                'key' => 'home_residential',
                'label' => (string) ($options['home_residential'] ?? 'Home / Residential'),
                'description' => 'Home jobs and follow-up',
            ],
        ];
    }

    protected function defaultWorkspaceName(User $user): string
    {
        $name = trim((string) $user->name);

        return $name !== '' ? $name : 'My workspace';
    }

    /**
     * Accepts both the original trades presets and the config-driven blueprint
     * template keys (+ their aliases), so the popup and the fallback both validate.
     *
     * @return array<int,string>
     */
    protected function allowedTemplateKeys(): array
    {
        $legacy = ['trades', 'trades_electrical', 'trades_plumbing', 'home_residential', 'electrician'];

        $blueprintKeys = [];
        foreach ((array) config('tenant_blueprints.templates', []) as $key => $definition) {
            $blueprintKeys[] = (string) $key;
            foreach ((array) data_get($definition, 'aliases', []) as $alias) {
                $blueprintKeys[] = Str::slug(strtolower(trim((string) $alias)), '_');
            }
        }

        return array_values(array_unique(array_filter(array_merge($legacy, $blueprintKeys))));
    }

    /**
     * @param  array<int,mixed>  $selectedModules
     * @return array<int,string>
     */
    protected function normalizeSelectedModules(array $selectedModules): array
    {
        $allowed = array_keys($this->moduleOptions());

        return array_values(array_intersect(array_unique(array_filter(array_map(
            static fn (mixed $value): string => strtolower(trim((string) $value)),
            $selectedModules
        ))), $allowed));
    }

    /**
     * @param  array<string,mixed>  $validated
     * @param  array<int,string>  $selectedModuleKeys
     * @return array<string,mixed>
     */
    protected function guideAnswerPayload(array $validated, array $selectedModuleKeys): array
    {
        $hardestPart = (string) ($validated['hardest_part'] ?? '');
        $teamSize = (string) ($validated['team_size'] ?? '');
        $ownerNeeds = array_values(array_map('strval', (array) ($validated['owner_need'] ?? [])));
        $startPath = (string) $validated['start_path'];
        $appointmentSlot = trim((string) ($validated['appointment_slot'] ?? ''));
        $appointmentSlots = $this->appointmentSlots();

        return [
            'version' => 1,
            'completed_at' => now()->toIso8601String(),
            'questions' => [
                'hardest_part' => [
                    'value' => $hardestPart,
                    'label' => (string) data_get($this->hardestPartOptions(), $hardestPart.'.label', $hardestPart),
                ],
                'team_size' => [
                    'value' => $teamSize,
                    'label' => (string) data_get($this->teamSizeOptions(), $teamSize, $teamSize),
                ],
                'owner_need' => collect($ownerNeeds)
                    ->map(fn (string $need): array => [
                        'value' => $need,
                        'label' => (string) data_get($this->ownerNeedOptions(), $need.'.label', $need),
                    ])
                    ->values()
                    ->all(),
            ],
            'start_path' => $startPath,
            'appointment' => $startPath === 'guided' ? [
                'slot' => $appointmentSlot,
                'slot_label' => (string) ($appointmentSlots[$appointmentSlot] ?? $appointmentSlot),
                'name' => trim((string) ($validated['appointment_name'] ?? '')),
                'email' => strtolower(trim((string) ($validated['appointment_email'] ?? ''))),
                'phone' => trim((string) ($validated['appointment_phone'] ?? '')),
            ] : null,
            'selected_modules' => collect($selectedModuleKeys)
                ->map(fn (string $moduleKey): array => [
                    'key' => $moduleKey,
                    'label' => (string) data_get($this->moduleOptions(), $moduleKey.'.label', Str::headline($moduleKey)),
                    'description' => (string) data_get($this->moduleOptions(), $moduleKey.'.description', ''),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string,array{label:string,description:string}>
     */
    protected function hardestPartOptions(): array
    {
        return [
            'too_many_apps' => [
                'label' => 'Too many apps, tabs, and passwords',
                'description' => 'The classic "which login did I use for that?" situation.',
            ],
            'keeping_up_with_customers' => [
                'label' => 'Keeping up with customers',
                'description' => 'Messages, follow-ups, notes, and the occasional "I swear I replied."',
            ],
            'billing_and_cash_flow' => [
                'label' => 'Billing and cash flow',
                'description' => 'Invoices, payments, subscriptions, and knowing what is actually owed.',
            ],
            'team_and_work_tracking' => [
                'label' => 'Team and work tracking',
                'description' => 'Who is doing what, when, and whether the sticky note survived.',
            ],
            'marketing_and_growth' => [
                'label' => 'Marketing and growth',
                'description' => 'Finding the right customers without turning into a full-time ad manager.',
            ],
            'reports_and_decisions' => [
                'label' => 'Reports and decisions',
                'description' => 'Getting answers without building a spreadsheet monument.',
            ],
        ];
    }

    /**
     * @return array<string,string>
     */
    protected function teamSizeOptions(): array
    {
        return [
            'solo' => 'Just me',
            '2_5' => '2-5 people',
            '6_15' => '6-15 people',
            '16_50' => '16-50 people',
            '50_plus' => '50+ people',
            'depends_on_the_day' => 'Depends who actually shows up today',
        ];
    }

    /**
     * @return array<string,array{label:string,description:string}>
     */
    protected function ownerNeedOptions(): array
    {
        return [
            'one_dashboard' => [
                'label' => 'One dashboard',
                'description' => 'Put the scattered branches of the business in one place.',
            ],
            'custom_app' => [
                'label' => 'A custom app',
                'description' => 'Something built around how the business already works.',
            ],
            'customer_followup' => [
                'label' => 'Customer follow-up',
                'description' => 'Keep leads, replies, reminders, and notes from drifting away.',
            ],
            'billing_help' => [
                'label' => 'Billing help',
                'description' => 'Invoices, payments, plans, and less billing fog.',
            ],
            'team_visibility' => [
                'label' => 'Team visibility',
                'description' => 'Know what work is moving and what needs a nudge.',
            ],
            'less_software_chaos' => [
                'label' => 'Less software chaos',
                'description' => 'Fewer mystery tools, fewer mystery charges, fewer mystery passwords.',
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    protected function guideQuestions(): array
    {
        return [
            'hardest_parts' => $this->hardestPartOptions(),
            'team_sizes' => $this->teamSizeOptions(),
            'owner_needs' => $this->ownerNeedOptions(),
        ];
    }

    /**
     * @return array<int,array{headline:string,body:string,visual:string}>
     */
    protected function guideSlides(): array
    {
        return [
            [
                'headline' => 'We know the 10-app shuffle.',
                'body' => 'We are small business owners too. Ten apps, ten bills, ten logins, and somehow one more thing to check before lunch.',
                'visual' => '🧾',
            ],
            [
                'headline' => 'Business got complicated. Tools should not.',
                'body' => 'Everbranch simplifies the mess, but not by forcing you into a generic box. We shape tools around how your business actually runs.',
                'visual' => '🧭',
            ],
            [
                'headline' => 'All your branches, one dashboard.',
                'body' => 'Invoicing, supplies, customers, employees, messaging, and the daily work all come back to one simple operating view.',
                'visual' => '🌿',
            ],
            [
                'headline' => 'Stop auditioning apps that almost fit.',
                'body' => 'Instead of trying another tool that solves 70% of the problem, let us design the missing 30% with you.',
                'visual' => '🛠',
            ],
            [
                'headline' => 'Custom does not have to mean confusing.',
                'body' => 'We start with useful modules, then adapt labels, workflows, and dashboards to match the way your team talks and works.',
                'visual' => '📌',
            ],
            [
                'headline' => 'Click what matters. We will map the first build.',
                'body' => 'Choose the apps and workflows that fit your business now. Your selections become the starting point for your Everbranch setup.',
                'visual' => '🚀',
            ],
        ];
    }

    /**
     * @return array<string,array{label:string,description:string,icon:string}>
     */
    protected function moduleOptions(): array
    {
        return [
            'website' => ['label' => 'Website', 'description' => 'Public pages, forms, and service info.', 'icon' => '🌐'],
            'mobile_connection' => ['label' => 'Mobile app', 'description' => 'Phone-friendly workflows for owners and field teams.', 'icon' => '📱'],
            'lead_capture' => ['label' => 'Sales conversations', 'description' => 'Lead capture, intake, and follow-up.', 'icon' => '💬'],
            'billing' => ['label' => 'Billing', 'description' => 'Invoices, subscriptions, and payment handoffs.', 'icon' => '💳'],
            'customers' => ['label' => 'Customers', 'description' => 'Profiles, notes, contact history, and context.', 'icon' => '👥'],
            'field_service' => ['label' => 'Jobs / work orders', 'description' => 'Jobs, tasks, materials, photos, and vehicles.', 'icon' => '🧰'],
            'messaging' => ['label' => 'Messaging', 'description' => 'Direct and group customer messaging.', 'icon' => '✉️'],
            'email' => ['label' => 'Email', 'description' => 'Email channel setup and templates.', 'icon' => '📨'],
            'sms' => ['label' => 'Text messaging', 'description' => 'SMS reminders, outreach, and replies.', 'icon' => '💬'],
            'reporting' => ['label' => 'Reporting', 'description' => 'Numbers you can actually act on.', 'icon' => '📊'],
            'integrations' => ['label' => 'Integrations', 'description' => 'Connectors and sync readiness.', 'icon' => '🔌'],
            'quickbooks' => ['label' => 'QuickBooks', 'description' => 'Accounting sync planning.', 'icon' => '📒'],
            'shopify' => ['label' => 'Shopify', 'description' => 'Storefront, customer, and order workflows.', 'icon' => '🛍'],
            'square' => ['label' => 'Square', 'description' => 'POS and commerce intake.', 'icon' => '◼'],
            'workflow_automations' => ['label' => (string) config('module_catalog.modules.workflow_automations.display_name', 'Workflow Automations'), 'description' => 'Turn connected work and orders into dependable calendar workflows.', 'icon' => '⚡'],
            'ai' => ['label' => 'AI assistant', 'description' => 'Guided opportunities and drafted next steps.', 'icon' => '✨'],
            'uploads' => ['label' => 'Imports', 'description' => 'CSV and manual data import.', 'icon' => '⬆️'],
            'notifications' => ['label' => 'Notifications', 'description' => 'Alerts, reminders, and status nudges.', 'icon' => '🔔'],
            'campaigns' => ['label' => 'Campaigns', 'description' => 'Audience and lifecycle marketing.', 'icon' => '📣'],
            'settings' => ['label' => 'Settings', 'description' => 'Business-specific labels and configuration.', 'icon' => '🎛'],
        ];
    }

    /**
     * @return array<string,string>
     */
    protected function appointmentSlots(): array
    {
        $slots = [];
        $start = now()->addDay()->startOfDay();

        for ($day = 1; $day <= 8; $day++) {
            $date = $start->copy()->addDays($day);

            if ($date->isWeekend()) {
                continue;
            }

            foreach ([10, 14, 16] as $hour) {
                $slot = $date->copy()->setTime($hour, 0);
                $key = $slot->format('Y-m-d\TH:i');
                $slots[$key] = $slot->format('D, M j \a\t g:i A');
            }
        }

        return array_slice($slots, 0, 12, true);
    }

    /**
     * @return array<int,string>
     */
    protected function bookedAppointmentSlots(): array
    {
        if (! Schema::hasColumn('users', 'onboarding_guide_answers')) {
            return [];
        }

        return User::query()
            ->whereNotNull('onboarding_guide_answers')
            ->get(['id', 'onboarding_guide_answers'])
            ->map(function (User $user): string {
                $answers = is_array($user->onboarding_guide_answers) ? $user->onboarding_guide_answers : [];

                return trim((string) data_get($answers, 'appointment.slot', ''));
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
