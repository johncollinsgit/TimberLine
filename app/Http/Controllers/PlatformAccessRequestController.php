<?php

namespace App\Http\Controllers;

use App\Notifications\WholesaleApplicationReviewNotification;
use App\Services\Forms\TenantFormSubmissionService;
use App\Services\Onboarding\CustomerAccessRequestService;
use App\Services\Onboarding\WholesaleApplicationReviewInboxResolver;
use App\Services\Operations\OperatorAlertService;
use App\Services\Tenancy\TenantCommercialExperienceService;
use App\Support\Onboarding\UsBusinessConfirmation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Throwable;

class PlatformAccessRequestController extends Controller
{
    public function store(
        Request $request,
        CustomerAccessRequestService $service,
        WholesaleApplicationReviewInboxResolver $reviewInboxResolver,
        TenantCommercialExperienceService $experienceService,
        OperatorAlertService $operatorAlerts,
    ): RedirectResponse {
        $formOptions = $experienceService->publicAccessRequestOptions();
        $businessTypeKeys = array_keys((array) ($formOptions['business_types'] ?? []));
        $teamSizeKeys = array_keys((array) ($formOptions['team_sizes'] ?? []));
        $timelineKeys = array_keys((array) ($formOptions['timelines'] ?? []));
        $importPathKeys = array_keys((array) ($formOptions['import_paths'] ?? []));
        $mobileInterestKeys = array_keys((array) ($formOptions['mobile_interests'] ?? []));
        $branchKeys = array_column((array) ($experienceService->publicPlansPayload()['branch_cards'] ?? []), 'key');

        $validated = $request->validate([
            'intent' => ['required', 'string', 'in:demo,production'],
            'us_business' => ['exclude_unless:intent,production', 'accepted'],
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190'],
            'company' => ['nullable', 'string', 'max:190'],
            'requested_tenant_slug' => ['nullable', 'string', 'max:120'],
            'business_type' => ['nullable', 'string', 'max:80', Rule::in($businessTypeKeys)],
            'team_size' => ['nullable', 'string', 'max:80', Rule::in($teamSizeKeys)],
            'timeline' => ['nullable', 'string', 'max:80', Rule::in($timelineKeys)],
            'import_path' => ['nullable', 'string', 'max:80', Rule::in($importPathKeys)],
            'mobile_interest' => ['nullable', 'string', 'max:80', Rule::in($mobileInterestKeys)],
            'website' => ['nullable', 'url', 'max:300'],
            'message' => ['nullable', 'string', 'max:2000'],
            'preferred_plan_key' => ['nullable', 'string', Rule::in(array_keys((array) config('module_catalog.offers', [])))],
            'addons_interest' => ['prohibited'],
            'branches_interest' => ['nullable', 'array', 'max:50'],
            'branches_interest.*' => ['string', 'distinct', Rule::in($branchKeys)],
        ], UsBusinessConfirmation::MESSAGES);

        $requestRecord = $service->submit([
            'intent' => (string) $validated['intent'],
            'application_kind' => \App\Models\CustomerAccessRequest::KIND_PLATFORM_ACCESS,
            'country' => $validated['intent'] === 'production' ? 'US' : null,
            'name' => (string) $validated['name'],
            'email' => (string) $validated['email'],
            'company' => (string) ($validated['company'] ?? ''),
            'requested_tenant_slug' => (string) ($validated['requested_tenant_slug'] ?? ''),
            'business_type' => (string) ($validated['business_type'] ?? ''),
            'team_size' => (string) ($validated['team_size'] ?? ''),
            'timeline' => (string) ($validated['timeline'] ?? ''),
            'import_path' => (string) ($validated['import_path'] ?? ''),
            'mobile_interest' => (string) ($validated['mobile_interest'] ?? ''),
            'website' => (string) ($validated['website'] ?? ''),
            'message' => (string) ($validated['message'] ?? ''),
            'preferred_plan_key' => (string) ($validated['preferred_plan_key'] ?? ''),
            'addons_interest' => (array) ($validated['addons_interest'] ?? []),
            'branches_interest' => (array) ($validated['branches_interest'] ?? []),
        ]);

        $this->notifyReviewInbox($requestRecord, $reviewInboxResolver);
        $this->notifyOperatorOfPlatformRequest($request, $requestRecord, $operatorAlerts);

        return redirect()
            ->route('platform.request-submitted', ['intent' => (string) $validated['intent']])
            ->with('status', 'Request received. We will email you once access is approved.');
    }

    public function storeForWholesaleStorefront(
        Request $request,
        CustomerAccessRequestService $service,
        TenantFormSubmissionService $tenantFormSubmissionService
    ) {
        $validated = $request->validate([
            'intent' => ['nullable', 'string', 'in:production,demo'],
            'contact.company_fax' => ['nullable', 'string', 'max:0'],
            'contact.name' => ['required', 'string', 'max:190'],
            'contact.email' => ['required', 'email', 'max:190'],
            'contact.phone' => ['required', 'string', 'max:50'],
            'contact.company' => ['required', 'string', 'max:190'],
            'contact.store_type' => ['nullable', 'string', 'max:190'],
            'contact.city' => ['nullable', 'string', 'max:120'],
            'contact.state' => ['nullable', 'string', 'max:40'],
            'contact.website' => ['nullable', 'url', 'max:300'],
            'contact.position' => ['nullable', 'string', 'max:190'],
            'contact.referral' => ['nullable', 'string', 'max:190'],
            'contact.business_info' => ['nullable', 'string', 'max:4000'],
            'contact.current_suppliers' => ['nullable', 'string', 'max:190'],
            'contact.address' => ['nullable', 'string', 'max:190'],
            'contact.address2' => ['nullable', 'string', 'max:190'],
            'contact.zip' => ['nullable', 'string', 'max:40'],
            'contact.country' => ['nullable', 'string', 'max:120'],
            'contact.retail_license_number' => ['nullable', 'string', 'max:190'],
            'contact.contact_preference' => ['nullable', 'string', 'max:40'],
            'contact.agreement' => ['accepted'],
            'contact.body' => ['nullable', 'string', 'max:10000'],
        ]);

        $contact = (array) ($validated['contact'] ?? []);

        $requestRecord = \Illuminate\Support\Facades\DB::transaction(function () use ($service, $contact, $request, $tenantFormSubmissionService) {
            $requestRecord = $service->submit([
                'intent' => 'production',
                'application_kind' => \App\Models\CustomerAccessRequest::KIND_WHOLESALE_APPLICATION,
                'name' => trim((string) ($contact['name'] ?? '')),
                'email' => trim((string) ($contact['email'] ?? '')),
                'company' => trim((string) ($contact['company'] ?? '')),
                'requested_tenant_slug' => (string) config(
                    'product_surfaces.access_request.wholesale_storefront_tenant_slug',
                    'modern-forestry'
                ),
                'business_type' => trim((string) ($contact['store_type'] ?? '')),
                'website' => trim((string) ($contact['website'] ?? '')),
                'message' => trim((string) ($contact['body'] ?? $contact['business_info'] ?? '')),
                'phone' => trim((string) ($contact['phone'] ?? '')),
                'city' => trim((string) ($contact['city'] ?? '')),
                'state' => trim((string) ($contact['state'] ?? '')),
                'zip' => trim((string) ($contact['zip'] ?? '')),
                'country' => trim((string) ($contact['country'] ?? '')),
                'address' => trim((string) ($contact['address'] ?? '')),
                'address2' => trim((string) ($contact['address2'] ?? '')),
                'retail_license_number' => trim((string) ($contact['retail_license_number'] ?? '')),
                'position' => trim((string) ($contact['position'] ?? '')),
                'referral' => trim((string) ($contact['referral'] ?? '')),
                'current_suppliers' => trim((string) ($contact['current_suppliers'] ?? '')),
                'contact_preference' => trim((string) ($contact['contact_preference'] ?? '')),
                'agreement' => $request->boolean('contact.agreement'),
            ]);

            $tenant = \App\Models\Tenant::query()->where('slug', $requestRecord->requested_tenant_slug)->firstOrFail();
            $requestRecord->forceFill(['tenant_id' => $tenant->id])->save();
            $tenantFormSubmissionService->recordWholesaleApplicationFromAccessRequest($requestRecord);
            $delivery = app(\App\Services\Onboarding\WholesaleApplicationDeliveryService::class);
            $delivery->enqueue($requestRecord, 'review');

            return $requestRecord->fresh();
        });

        // The durable delivery state is committed before acknowledging receipt.
        // The scheduler recovers delivery even if a queue worker is unavailable.
        return $request->expectsJson()
            ? response()->json(['ok' => true, 'receipt' => 'WF-'.$requestRecord->id, 'status' => 'received'])
            : response()->noContent();
    }

    protected function notifyReviewInbox(
        \App\Models\CustomerAccessRequest $requestRecord,
        WholesaleApplicationReviewInboxResolver $reviewInboxResolver
    ): void {
        try {
            Notification::route(
                'mail',
                $reviewInboxResolver->resolve($requestRecord)
            )->notify(new WholesaleApplicationReviewNotification($requestRecord));
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function notifyOperatorOfPlatformRequest(
        Request $request,
        \App\Models\CustomerAccessRequest $requestRecord,
        OperatorAlertService $operatorAlerts
    ): void {
        try {
            $requestType = (string) $requestRecord->intent === 'demo'
                ? 'guided walkthrough'
                : 'workspace access';
            $requester = trim((string) ($requestRecord->company ?: $requestRecord->name ?: 'New prospect'));

            $operatorAlerts->notify(
                'platform_access_request.created',
                "Everbranch: New {$requestType} request from {$requester}.",
                [
                    'dedupe_key' => 'platform-access-request:'.$requestRecord->id,
                    'target_type' => 'customer_access_request',
                    'target_id' => (int) $requestRecord->id,
                    'request_host' => $request->getHost(),
                    'request_email' => (string) $requestRecord->email,
                    'request_intent' => (string) $requestRecord->intent,
                    'request_company' => (string) $requestRecord->company,
                    'request_name' => (string) $requestRecord->name,
                ]
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
