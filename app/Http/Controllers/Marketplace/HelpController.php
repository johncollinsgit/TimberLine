<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\SupportMessage;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceSupportSms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class HelpController extends Controller
{
    public function show(Request $request, MarketplaceAccess $access)
    {
        $reference = $request->query('payout_reference');

        return response()->view('marketplace.help', [
            'member' => $access->identity($request),
            'payoutReference' => is_string($reference) && preg_match('/\AMM-[A-Z0-9]{10}\z/', $reference) ? $reference : null,
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, MarketplaceAccess $access)
    {
        $member = $access->identity($request);
        abort_unless($member, 403);
        $data = $request->validate(['request_id' => 'required|uuid', 'topic' => 'required|in:Orders,Pickup,Shopify,Account,Other', 'message' => 'required|string|min:5|max:3000', 'order_id' => 'sometimes|integer|min:1']);
        if (isset($data['order_id'])) {
            $order = Order::forBuyer($member)->findOrFail($data['order_id']);
            $data['topic'] = 'Orders';
            $data['message'] = 'Order '.$order->number."\n\n".$data['message'];
        }
        $tenant = $access->store()?->tenant_id;
        abort_unless($tenant, 503);
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-help:'.$member->id.':'.$data['request_id']);
        $message = DB::transaction(function () use ($member, $tenant, $key, $data) {
            $message = SupportMessage::firstOrCreate(['tenant_id' => $tenant, 'kind' => 'web', 'provider_id' => $key->getHex()->toString()],
                ['sender' => $member->email, 'body' => $data['topic']."\n\n".$data['message'], 'media' => []]);
            app(MarketplaceSupportSms::class)->queue($message);

            return $message;
        });

        if ($message->wasRecentlyCreated && isset($order) && $order->identity_id === $member->id && $order->test_mode === false) {
            $request->attributes->set('study_support_order', $order->id);
        }

        return redirect()->route('marketplace.public.help')->with('status', 'Your support request was received. Your reference is MM-'.$message->id.'.');
    }
}
