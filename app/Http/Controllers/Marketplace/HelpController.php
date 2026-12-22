<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\SupportMessage;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceSupportSms;
use App\Services\Marketplace\OrderSupportReceipt;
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

    public function store(Request $request, MarketplaceAccess $access, OrderSupportReceipt $supportReceipt)
    {
        $member = $access->identity($request);
        abort_unless($member, 403);
        $data = $request->validate(['request_id' => 'required|uuid', 'topic' => 'required|in:Orders,Pickup,Shopify,Account,Other', 'message' => 'required|string|min:5|max:3000', 'order_id' => 'required_with:order_line_id|integer|min:1',
            'order_line_id' => 'sometimes|integer|min:1']);
        $order = $line = null;
        if (isset($data['order_id'])) {
            $order = Order::forBuyer($member)->findOrFail($data['order_id']);
            $data['topic'] = 'Orders';
            $context = 'Order '.$order->number;
            if (isset($data['order_line_id'])) {
                $line = $order->lines()->whereKey($data['order_line_id'])->firstOrFail();
                $context .= "\nItem ".$line->id.' · '.$line->title;
            }
            $data['message'] = $context."\n\n".$data['message'];
        }
        $tenant = $access->store()?->tenant_id;
        abort_unless($tenant, 503);
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-help:'.$member->id.':'.$data['request_id']);
        $message = DB::transaction(function () use ($member, $tenant, $key, $data, $order, $line, $supportReceipt) {
            $body = $data['topic']."\n\n".$data['message'];
            $message = SupportMessage::firstOrCreate(['tenant_id' => $tenant, 'kind' => 'web', 'provider_id' => $key->getHex()->toString()],
                ['sender' => $member->email, 'body' => $body, 'media' => []]);
            if (! $message->wasRecentlyCreated && $message->body !== $body) {
                return null;
            }
            if ($order) {
                $supportReceipt->record($message, $member, $order->id, $line?->id);
            }
            app(MarketplaceSupportSms::class)->queue($message);

            return $message;
        }, 3);

        if (! $message) {
            $notice = 'Your earlier message was received. Send these changes as a new request.';
            abort_if($request->expectsJson(), 409, $notice);

            return back()->withErrors(['message' => $notice])->withInput($request->only('message', 'topic', 'order_id', 'order_line_id'));
        }

        if ($message->wasRecentlyCreated && isset($order) && $order->identity_id === $member->id && $order->test_mode === false) {
            $request->attributes->set('study_support_order', $order->id);
        }

        if (isset($order) && $request->expectsJson()) {
            return response()->json(['reference' => 'MM-'.$message->id], $message->wasRecentlyCreated ? 201 : 200)
                ->header('Cache-Control', 'private, no-store');
        }
        if ($order) {
            $review = $line && config('marketplace.product_reviews') && $order->identity_id === $member->id;
            $destination = $review ? route('marketplace.public.reviews.show', [$order->id, $line->id])
                : route('marketplace.public.account.order', $order->id);

            return redirect()->to($destination.'#order-help-receipt', 303);
        }

        return redirect()->route('marketplace.public.help')->with('status', 'Your support request was received. Your reference is MM-'.$message->id.'.');
    }
}
