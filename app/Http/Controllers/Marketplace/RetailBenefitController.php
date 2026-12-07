<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RetailBenefitController extends Controller
{
    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'action' => 'required|in:grant,revoke',
            'expires_on' => 'exclude_unless:action,grant|required|date_format:Y-m-d|after_or_equal:today',
            'reference' => 'required|string|max:160',
        ]);
        DB::transaction(function () use ($request, $id, $data): void {
            $maker = Maker::lockForUpdate()->findOrFail($id);
            $details = $maker->private_details ?? [];
            $prior = $details['retail_fee_benefit'] ?? null;
            if ($data['action'] === 'grant') {
                abort_unless($maker->status === 'approved', 422, 'Approve the maker before verifying a Retail benefit.');
                $end = CarbonImmutable::parse($data['expires_on'], config('marketplace.timezone'))->endOfDay();
                $details['retail_fee_benefit'] = ['expires_at' => $end->utc()->toIso8601String(), 'reference' => $data['reference'], 'verified_by' => $request->user()->id];
            } else {
                unset($details['retail_fee_benefit']);
            }
            $maker->update(['private_details' => $details]);
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'retail.benefit.'.$data['action'], 'subject_id' => $id,
                'details' => ['before' => $prior, 'after' => $details['retail_fee_benefit'] ?? null, 'reference' => $data['reference']]]);
        });

        return back()->with('status', 'Retail fee eligibility updated.');
    }
}
