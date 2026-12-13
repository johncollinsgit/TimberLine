<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantBudSetting;
use App\Services\Bud\TenantBudService;
use App\Services\Mobile\TenantMobileSupportService;
use App\Services\Onboarding\SelfServiceTrialService;
use App\Services\Onboarding\TenantOnboardingCompletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantSupportTicketController extends Controller
{
    public function __construct(private TenantMobileSupportService $support, private TenantBudService $bud) {}

    public function index(Request $request): View
    {
        $tenant = $this->tenant($request);

        return view('account-help.index', [
            'tickets' => $this->support->index($tenant->id)['tickets'],
            'budSetting' => TenantBudSetting::query()->firstOrCreate(['tenant_id' => $tenant->id], ['status' => 'disabled']),
            'budCoreEnabled' => (bool) config('bud.core_enabled', true),
            'canRequestBudAi' => ! app(SelfServiceTrialService::class)->unpaidTrialForTenant($tenant)
                && app(TenantOnboardingCompletionService::class)->isComplete($tenant),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:180'], 'category' => ['required', 'in:help,bug,billing,feature,account'], 'priority' => ['required', 'in:low,normal,high,urgent'], 'body' => ['required', 'string', 'max:8000']]);
        $this->support->create($this->tenant($request), $request->user(), $data);

        return back()->with('success', 'Your ticket is in the Everbranch support queue.');
    }

    public function show(Request $request, int $ticket): View
    {
        return view('account-help.show', ['payload' => $this->support->show($this->tenant($request)->id, $ticket)]);
    }

    public function reply(Request $request, int $ticket): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:8000']]);
        $this->support->reply($this->tenant($request)->id, $ticket, $request->user(), $data['body'], 'tenant');

        return back()->with('success', 'Reply sent.');
    }

    public function requestBud(Request $request): RedirectResponse
    {
        $this->tenant($request);

        return back()->with('success', 'Bud is already included with your workspace. You can ask it a question now.');
    }

    public function askBud(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'question' => ['required_without:escalate', 'nullable', 'string', 'max:3000'],
            'escalate' => ['nullable', 'boolean'],
            'workflow' => ['nullable', 'in:setup,branches,website,domains,payments,integrations'],
        ]);
        $question = trim((string) ($data['question'] ?? ''));
        if ($data['escalate'] ?? false) {
            $question = 'Human help requested. '.$question;
        }
        $answer = $this->bud->respond($this->tenant($request), $request->user(), $question, [], $data['workflow'] ?? null);

        return back()->with('bud_answer', $answer)->with('bud_context', [
            'tenant_id' => $this->tenant($request)->id,
            'question' => empty($answer['ticket_id']) ? ($data['question'] ?? '') : '',
            'workflow' => $data['workflow'] ?? 'setup',
        ]);
    }

    public function requestBudAi(Request $request): RedirectResponse
    {
        $this->bud->requestAi($this->tenant($request), $request->user());

        return back()->with('success', 'Bud AI was requested. Everbranch will confirm the paid plan, workspace cap, and provider before it is enabled.');
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
