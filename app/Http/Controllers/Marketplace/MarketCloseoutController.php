<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketCloseout;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketCloseoutController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MarketCloseout $calculator) {}

    public function show(Request $request)
    {
        $state = $this->state($request);

        return response()->view('marketplace.closeout.day', $state)->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request)
    {
        $state = DB::transaction(function () use ($request) {
            $state = $this->state($request, true);
            abort_unless($state['editable'], 409, 'Close days in order. Only the latest saved day can be corrected.');
            abort_unless((string) $request->input('version') === (string) $state['version'], 409, 'Another closeout was saved. Reload to see the current balances.');
            $values = $this->calculator->balance($request->post(), $state['maker']?->id, $state['vendors'], $state['previous'], $state['values']);
            if (! $state['maker']) {
                app(MarketPlan::class)->close($state['market'], $state['identity'], $state['day']);
            }
            $prior = $state['record'];
            if ($prior && $prior->result === $values) {
                return $state;
            }
            if ($prior) {
                $prior->update(['status' => 'revised']);
            }
            $row = Operation::create([
                'uuid' => (string) Str::uuid(), 'kind' => $state['kind'], 'subject_id' => $state['subject'], 'status' => 'closed',
                'payload' => ['day' => $state['day'], 'market_id' => $state['market']?->id, 'maker_id' => $state['maker']?->id,
                    'replaces' => $prior?->id, 'currency' => 'USD', 'zone' => $state['zone']],
                'result' => $values,
            ]);
            Audit::create(['action' => $prior ? 'market.closeout_revised' : 'market.closeout_saved',
                'identity_id' => $state['identity']->id, 'subject_id' => $row->id]);

            return $state;
        }, 3);

        return redirect()->to($state['base'].'?'.http_build_query($state['params']).'#totals')
            ->with('status', 'Closeout saved. No money moved.');
    }

    private function state(Request $request, bool $write = false): array
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $makerSide = $request->route('makerId') !== null;
        $data = $request->validate([
            'market' => $makerSide ? 'nullable|integer|min:1' : 'prohibited',
            'day' => ($write ? 'required' : 'nullable').'|date_format:Y-m-d',
            'version' => $write ? 'required|integer|min:0' : 'prohibited',
        ]);
        if ($write) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($identity->id);
        }
        $maker = null;
        $markets = collect();
        $marketId = $makerSide ? ($data['market'] ?? null) : (int) $request->route('marketId');
        if ($makerSide) {
            $makerId = (int) $request->route('makerId');
            $this->access->maker($request, $makerId);
            $owner = Membership::where('identity_id', $identity->id)->where('maker_id', $makerId)->where('active', true)->where('role', 'owner');
            abort_unless($owner->when($write, fn ($q) => $q->lockForUpdate())->first(), 403);
            $maker = Maker::where('status', 'approved')->when($write, fn ($q) => $q->lockForUpdate())->findOrFail($makerId);
            $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')
                ->whereHas('makers', fn ($q) => $q->whereKey($makerId)->where('marketplace_market_makers.status', 'approved'))
                ->orderByDesc('starts_at')->get(['id', 'name', 'starts_at', 'ends_at', 'timezone']);
            if ($marketId) {
                $participation = DB::table('marketplace_market_makers')->where('market_id', $marketId)
                    ->where('maker_id', $makerId)->where('status', 'approved');
                abort_unless($participation->when($write, fn ($q) => $q->lockForUpdate())->first(), 403);
            }
        } else {
            $access = MarketOrganizer::where('market_id', $marketId)->where('identity_id', $identity->id)->where('status', 'approved');
            abort_unless($access->when($write, fn ($q) => $q->lockForUpdate())->first(), 403);
        }
        $market = $marketId ? Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->when($write, fn ($q) => $q->lockForUpdate())->findOrFail($marketId) : null;
        abort_unless($maker || $market, 404);
        $zone = $market?->timezone ?? 'America/New_York';
        $today = now($zone)->toDateString();
        $first = $market?->starts_at->copy()->setTimezone($zone)->toDateString();
        $last = $market ? min($today, $market->ends_at->copy()->setTimezone($zone)->toDateString()) : $today;
        $day = $data['day'] ?? max($first ?? '', $last);
        if (($first && $day < $first) || ($day > $last && ($write || $first !== $day))) {
            if (! $write) {
                abort(404);
            }
            throw ValidationException::withMessages(['day' => 'Choose an event day that has already started.']);
        }

        // Each maker drawer is private, even when a market also has a central desk.
        $kind = $maker ? 'mm_closeout_maker_'.($market?->id ?? 0) : 'mm_closeout_organizer';
        $subject = $maker?->id ?? $market->id;
        $ledger = Operation::where('kind', $kind)->where('subject_id', $subject)->where('status', 'closed')
            ->orderByDesc('id')->when($write, fn ($q) => $q->lockForUpdate());
        $history = (clone $ledger)->get(['id', 'payload']);
        $version = $history->first()?->id ?? 0;
        $days = $history->mapWithKeys(fn ($op) => [$op->payload['day'] => $op->id])->all();
        $record = isset($days[$day]) ? (clone $ledger)->findOrFail($days[$day]) : null;
        $latest = array_key_first($days);
        $editable = $day <= $last && (! $latest || $day >= $latest);
        $priorDay = $history->first(fn ($op) => $op->payload['day'] < $day);
        $previous = $priorDay ? (clone $ledger)->findOrFail($priorDay->id)->result : [];
        $values = $record?->result ?? [];
        $vendors = $maker ? [$maker->id => $maker->name] : $market->makers()->wherePivot('status', 'approved')
            ->where('marketplace_makers.status', 'approved')->orderBy('marketplace_makers.name')
            ->when($write, fn ($q) => $q->lockForUpdate())->pluck('marketplace_makers.name', 'marketplace_makers.id')->all();
        $rows = [];
        foreach ($previous['vendors'] ?? [] as $id => $old) {
            if ($old['due'] > 0) {
                $rows[$id] = ['opening' => $old['due']];
            }
        }
        $rows = ($values['vendors'] ?? []) + $rows;
        if ($maker) {
            $rows[$maker->id] ??= [];
        }
        $route = 'marketplace.public.'.($maker ? 'maker' : 'organizer').'.closeout';
        $args = $maker ? ['makerId' => $maker->id] : ['marketId' => $market->id];
        $base = route($route, $args);
        $params = array_filter(['market' => $maker ? $market?->id : null, 'day' => $day]);
        $export = route($route.'.export', $args + $params);

        return compact('maker', 'markets', 'market', 'identity', 'day', 'days', 'record', 'base', 'params', 'values', 'rows', 'vendors', 'previous', 'version', 'subject', 'kind', 'editable', 'zone', 'first', 'last', 'export');
    }

    public function export(Request $request)
    {
        $state = $this->state($request);
        abort_unless($state['record'], 404);
        $role = $state['maker'] ? 'maker' : 'organizer';

        return response()->streamDownload(function () use ($state, $role): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['day', 'desk', 'market_id', 'maker_id', 'source', 'category', 'amount_usd'], ',', '"', '');
            $values = $state['values'];
            $write = function ($makerId, $field, $cents) use ($file, $state, $role, $values) {
                fputcsv($file, [$state['day'], $role, $state['market']?->id, $makerId, $values['source'], $field, MarketCloseout::decimal($cents)], ',', '"', '');
            };
            foreach ($values as $field => $amount) {
                if (is_int($amount)) {
                    $write($state['maker']?->id, $field, $amount);
                }
            }
            foreach ($values['vendors'] as $makerId => $row) {
                foreach ($row as $field => $amount) {
                    $write($makerId, 'vendor_'.$field, $amount);
                }
            }
            fclose($file);
        }, 'closeout-'.$role.'-'.$state['subject'].'-'.$state['day'].'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }
}
