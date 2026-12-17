<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Services\Marketing\AdvancedDiagnostics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdvancedDiagnosticsController extends Controller
{
    public function __construct(private AdvancedDiagnostics $diagnostics) {}

    public function index(Request $request): Response
    {
        [$tenant, $filters, $canFilterCustomers] = $this->scope($request);
        $page = $request->integer('page', 1);
        $size = 25;
        $total = 0;
        $rows = [];
        foreach ($this->diagnostics->rows($tenant, $filters) as $row) {
            if ($total++ >= ($page - 1) * $size && count($rows) < $size) {
                $rows[] = $row;
            }
        }
        $params = ['tenant' => $tenant->slug] + $filters;
        $results = new LengthAwarePaginator($rows, $total, $size, $page, ['path' => route('marketing.diagnostics.index')]);
        $results->appends($params);

        return response()->view('marketing.diagnostics', compact('tenant', 'filters', 'params', 'results', 'canFilterCustomers'), 200,
            ['Cache-Control' => 'private, no-store']);
    }

    public function export(Request $request): StreamedResponse
    {
        [$tenant, $filters] = $this->scope($request);

        return response()->streamDownload(function () use ($tenant, $filters) {
            $file = fopen('php://output', 'wb');
            fputcsv($file, ['Delivery reference', 'Attempted UTC', 'Status', 'Sender setup', 'Next step'], ',', '"', '');
            foreach ($this->diagnostics->rows($tenant, $filters) as $row) {
                fputcsv($file, array_values($row), ',', '"', '');
            }
            fclose($file);
        }, 'email-deliveries-'.$filters['from'].'-'.$filters['to'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function scope(Request $request): array
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant && (int) $request->attributes->get('current_tenant_id') === $tenant->id
            && $this->diagnostics->available($tenant, $request->user()), 403);

        $values = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(array_keys(AdvancedDiagnostics::FILTERS))],
            'customer' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $end = CarbonImmutable::parse($values['to'] ?? 'today', 'UTC');
        $start = isset($values['from']) ? CarbonImmutable::parse($values['from'], 'UTC') : $end->subDays(6);
        if ($start->gt($end) || $start->addDays(30)->lt($end)) {
            throw ValidationException::withMessages(['from' => 'Choose a date range of 1 to 31 days.']);
        }
        $filters = ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'status' => $values['status'] ?? 'issues'];
        $canFilterCustomers = $this->diagnostics->canFilterCustomers($tenant);
        if (isset($values['customer'])) {
            abort_unless($canFilterCustomers, 403);
            $filters['customer'] = MarketingProfile::query()->forTenantId($tenant->id)->findOrFail($values['customer'])->id;
        }

        return [$tenant, $filters, $canFilterCustomers];
    }
}
