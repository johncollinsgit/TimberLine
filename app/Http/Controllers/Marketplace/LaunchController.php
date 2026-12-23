<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCashControl;
use App\Services\Marketplace\MarketplaceLaunch;
use App\Services\Marketplace\MarketplaceStripeSandbox;
use App\Services\Marketplace\MarketplaceSupportSms;
use Illuminate\Http\Request;

class LaunchController extends Controller
{
    public function show(MarketplaceAccess $access, MarketplaceLaunch $launch, MarketplaceCashControl $funds, MarketplaceStripeSandbox $sandbox)
    {
        $settings = $access->settings();
        $choices = $launch->options();
        $native = config('marketplace.checkout_provider') === 'everbranch';
        foreach ($choices as $key => &$choice) {
            $choice['checks'] = $launch->checklist($key, $choice);
        }
        unset($choice);

        return response()->view('marketplace.launch', [
            'opening' => app(\App\Services\Marketplace\OpeningAnnouncement::class)->status(),
            'choices' => $choices, 'selected' => $launch->selection($settings), 'revision' => $launch->revision($settings),
            'reviewedAt' => now()->timezone(config('marketplace.timezone', 'America/New_York')),
            'funds' => $native && $funds->required() ? $funds->status() : null,
            'sandboxVerifiedAt' => $native ? ($sandbox->verified($access->store())?->result['verified_at'] ?? null) : null,
            'support' => Operation::where('kind', 'mm_support_alert')->latest('id')->first(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function receipt(MarketplaceSupportSms $support)
    {
        $notice = Operation::where('kind', 'mm_support_alert')->latest('id')->firstOrFail();
        $support->refreshReceipt($notice);

        return redirect()->route('marketplace.operator.launch')->with('status', 'Support delivery receipt checked.');
    }

    public function funds(MarketplaceCashControl $funds)
    {
        abort_unless(config('marketplace.checkout_provider') === 'everbranch' && $funds->required(), 404);
        $funds->refresh();

        return redirect()->route('marketplace.operator.launch')->withFragment('launch-refund-reserve');
    }

    public function activate(Request $request, MarketplaceLaunch $launch)
    {
        $data = $request->validate(['revision' => 'required|string|size:64', 'channels' => 'required|array|min:1',
            'channels.*' => ['required', 'string', 'distinct', 'regex:/^(marketplace|shopify:[1-9][0-9]*)$/D']]);
        $launch->apply($data['channels'], $data['revision'], $request->user()->id);

        return redirect()->route('marketplace.operator.launch')->with('status', 'Checkout is open for the selected sales channels.');
    }

    public function pause(Request $request, MarketplaceLaunch $launch)
    {
        $data = $request->validate(['revision' => 'required|string|size:64']);
        $launch->apply([], $data['revision'], $request->user()->id);

        return redirect()->route('marketplace.operator.launch')->with('status', 'New checkouts are paused. Existing orders remain in your order queue.');
    }
}
