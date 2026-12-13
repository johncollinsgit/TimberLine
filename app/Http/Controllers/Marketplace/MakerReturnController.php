<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\MakerReturn;
use App\Models\Marketplace\Order;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MakerReturnController extends Controller
{
    public function requestReturn(Request $request, int $orderId, int $lineId, MarketplaceAccess $access, MarketplaceNotifications $notices)
    {
        $buyer = $access->identity($request);
        abort_unless($buyer, 403);
        $data = $request->validate(['request_key' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:99', 'message' => 'required|string|max:1200']);
        DB::transaction(function () use ($orderId, $lineId, $buyer, $data, $notices): void {
            $order = Order::where('email_hash', hash('sha256', $buyer->email))->lockForUpdate()->findOrFail($orderId);
            $line = $order->lines()->lockForUpdate()->findOrFail($lineId);
            $previous = MakerReturn::where('request_key', $data['request_key'])->first();
            if ($previous) {
                abort_unless($previous->order_line_id == $line->id && $previous->quantity === (int) $data['quantity'] && $previous->buyer_message === $data['message'], 409);

                return;
            }
            abort_unless($line->fulfillment_status === 'fulfilled' && $data['quantity'] <= $line->quantity - $line->refunded_quantity, 422, 'Choose a delivered or collected item with refundable units.');
            foreach ($line->returns()->where('status', '!=', 'declined')->get() as $active) {
                abort_unless($active->refundConfirmed(), 409, 'A return is already open for this item.');
            }
            $case = $line->returns()->create(['request_key' => $data['request_key'], 'quantity' => $data['quantity'], 'buyer_message' => $data['message'], 'status' => 'requested']);
            $notices->makerReturnRequested($line->maker, $case->id);
        });

        return back()->with('status', 'Your return request was sent to the maker.');
    }

    public function review(Request $request, int $makerId, int $caseId, MarketplaceAccess $access, MarketplaceNotifications $notices)
    {
        $maker = $access->maker($request, $makerId);
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate(['status' => 'required|in:approved,declined,received', 'message' => 'required_unless:status,received|nullable|string|max:1600']);
        DB::transaction(function () use ($caseId, $maker, $identity, $data, $notices): void {
            $case = MakerReturn::whereHas('line', fn ($q) => $q->where('maker_id', $maker->id))->lockForUpdate()->findOrFail($caseId);
            $status = $data['status'];
            if ($case->status === $status) {
                abort_unless($status === 'received' || $case->maker_message === $data['message'], 409);

                return;
            }
            $from = $status === 'received' ? 'approved' : 'requested';
            abort_unless($case->status === $from, 409, 'Refresh to see the latest return decision.');
            $case->status = $status;
            $case->reviewed_by_identity_id = $identity->id;
            if ($status !== 'received') {
                $case->maker_message = $data['message'];
            }
            $case->save();
            $notices->pickupOrderNotice($case->line, 'return_update', $case->id.':'.$status, 'Your maker updated a return. Open your order for details.');
        });

        return back()->with('status', 'Return updated.');
    }

    public function maker(Request $request, int $makerId, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $makerId);
        $cases = MakerReturn::with('line.order')->whereHas('line', fn ($q) => $q->where('maker_id', $maker->id))->latest('updated_at')->orderByDesc('id')->paginate(20);

        return view('marketplace.returns.maker', compact('maker', 'cases'));
    }

    public function operations()
    {
        $cases = MakerReturn::with('line.order', 'line.maker')->where('status', 'received')->latest('updated_at')->orderByDesc('id')->paginate(20);

        return view('marketplace.returns.operations', compact('cases'));
    }
}
