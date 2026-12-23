<?php

namespace App\Http\Controllers;

use App\Models\ServiceInquiry;
use App\Services\Operations\OperatorAlertService;
use App\Support\Onboarding\UsBusinessConfirmation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class EvergroveServiceInquiryController extends Controller
{
    private const SITE_FORMS = ['evergrove/site', 'evergrove/media/maker-and-basket'];

    public function store(Request $request, OperatorAlertService $operatorAlerts): RedirectResponse|JsonResponse
    {
        $businessSizeKeys = array_keys((array) config('evergrove.business_sizes', []));
        $timelineKeys = array_keys((array) config('evergrove.timeline_options', []));
        $budgetKeys = array_keys((array) config('evergrove.budget_ranges', []));

        $validated = $request->validate([
            'contact_fax' => ['nullable', 'string', 'max:0'],
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190'],
            'company' => ['nullable', 'string', 'max:190'],
            'website' => ['nullable', 'url', 'max:300'],
            'business_size' => ['nullable', 'string', Rule::in($businessSizeKeys)],
            'current_tools' => ['nullable', 'string', 'max:1000'],
            'pain_point' => ['required_if:source_page,'.implode(',', self::SITE_FORMS), 'nullable', 'string', 'max:5000'],
            'timeline' => ['nullable', 'string', Rule::in($timelineKeys)],
            'budget_range' => ['nullable', 'string', Rule::in($budgetKeys)],
            'source_page' => ['nullable', 'string', 'max:120'],
            'calculator_payload' => ['nullable'],
        ]);

        $sourcePage = $this->nullableText($validated['source_page'] ?? $request->path(), 120);

        // A consultation records the terms shown. It cannot grant access, transfer
        // a subscription or approve a charge, even if the client posts prices.
        $key = match ($sourcePage) {
            'everbranch_walkthrough_solo' => 'solo',
            'everbranch_walkthrough_signature', 'everbranch_walkthrough_private' => 'signature',
            default => null,
        };
        $terms = $key ? config('product_surfaces.assisted_launches.'.$key) : null;
        $enterprise = $sourcePage === 'everbranch_walkthrough_enterprise';
        if ($terms || $enterprise) {
            $request->validate([
                'pain_point' => ['required', 'string', 'max:5000'],
                'us_business' => ['accepted'],
            ], [
                ...UsBusinessConfirmation::MESSAGES,
                'pain_point.required' => $enterprise ? 'Tell us what your team needs.' : 'Tell us what you need help with.',
            ]);
        }

        if ($enterprise) {
            $calculator = ['pricing_request' => [
                'offer' => 'enterprise', 'currency' => 'USD',
                'billing_unit' => 'department_workspace', 'unlimited_seats_per_department' => true,
                ...UsBusinessConfirmation::metadata(),
            ]];
        } elseif ($terms) {
            $calculator = ['consultation' => [
                ...$terms, 'currency' => 'USD', 'offer' => $key, 'setup_includes' => config('product_surfaces.setup_includes'),
                ...UsBusinessConfirmation::metadata(),
            ]];
        } else {
            $calculator = $this->calculatorPayload($request->input('calculator_payload'));
            // An ordinary contact cannot supply an official pricing request or launch terms.
            unset($calculator['consultation'], $calculator['pricing_request']);
        }

        $inquiry = ServiceInquiry::query()->create([
            'name' => $this->text($validated['name'] ?? '', 190),
            'email' => strtolower($this->text($validated['email'] ?? '', 190)),
            'company' => $this->nullableText($validated['company'] ?? null, 190),
            'website' => $this->nullableText($validated['website'] ?? null, 300),
            'business_size' => $this->nullableText($validated['business_size'] ?? null, 80),
            'current_tools' => $this->nullableText($validated['current_tools'] ?? null, 1000),
            'pain_point' => $this->nullableText($validated['pain_point'] ?? null, 5000),
            'timeline' => $enterprise ? null : $this->nullableText($validated['timeline'] ?? null, 80),
            'budget_range' => $enterprise ? null : $this->nullableText($validated['budget_range'] ?? null, 80),
            'source_page' => $sourcePage,
            'calculator_payload' => $calculator,
            'status' => 'new',
        ]);

        $product = str_contains((string) $sourcePage, 'everbranch') ? 'Everbranch' : 'Evergrove';
        if ($product === 'Everbranch') {
            $requestType = str_contains((string) $sourcePage, 'walkthrough') ? 'meeting' : 'contact';
            if ($enterprise) {
                $requestType = 'Enterprise pricing';
            } elseif ($terms) {
                $requestType = $terms['name'].' consultation';
            }
            $requester = trim((string) ($inquiry->company ?: $inquiry->name ?: 'New prospect'));

            try {
                $operatorAlerts->notify(
                    'service_inquiry.created',
                    "Everbranch: New {$requestType} request from {$requester}.",
                    [
                        'dedupe_key' => 'service-inquiry:'.$inquiry->id,
                        'target_type' => 'service_inquiry',
                        'target_id' => (int) $inquiry->id,
                        'request_host' => $request->getHost(),
                        'request_email' => (string) $inquiry->email,
                        'request_intent' => $requestType,
                        'request_company' => (string) $inquiry->company,
                        'request_name' => (string) $inquiry->name,
                    ]
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if (in_array($sourcePage, self::SITE_FORMS, true) && $request->expectsJson()) {
            return response()->json(['saved' => true], 201);
        }

        return back()->with('status', $enterprise
            ? 'Thanks. We received your Enterprise pricing request.'
            : "Thanks. {$product} has your note and will follow up shortly.");
    }

    /**
     * @return array<string,mixed>|null
     */
    protected function calculatorPayload(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        if (strlen($value) > 12000) {
            return ['truncated' => true];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    protected function text(mixed $value, int $limit): string
    {
        return Str::limit(trim((string) $value), $limit, '');
    }

    protected function nullableText(mixed $value, int $limit): ?string
    {
        $text = $this->text($value, $limit);

        return $text !== '' ? $text : null;
    }
}
