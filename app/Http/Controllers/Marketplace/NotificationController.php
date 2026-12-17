<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function counts(Request $request, MarketplaceNotifications $notifications)
    {
        $shop = $request->validate(['shop' => 'nullable|integer|min:1'])['shop'] ?? null;
        $counts = $notifications->badges($request, $shop);
        abort_unless($counts, 403);

        return response()->json([
            'total' => (int) $counts->total, 'chats' => (int) $counts->chats, 'shop_chats' => (int) $counts->shop_chats,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications)
    {
        $identity = $access->identity($request);
        if (! $identity) {
            return redirect()->route('marketplace.public.account');
        }

        $messages = $request->boolean('messages');
        $items = $notifications->inbox($identity)
            ->when($messages, fn ($q) => $q->whereIn('kind', ['maker_chat', 'shopper_chat', 'market_question', 'market_answer']))
            ->orderByDesc('created_at')->orderByDesc('event_key')->paginate(20)->withQueryString();

        $chatShops = $items->getCollection()->map(fn ($item) => match ($item->kind) {
            'shopper_chat' => $item->subject_id,
            'maker_chat' => $item->maker_id,
            'maker_joined' => $item->subject_id,
            default => null,
        })->filter()->unique();
        $shops = Maker::where('status', 'approved')->whereIn('id', $chatShops)
            ->get(['id', 'name', 'slug', 'image_url'])->keyBy('id');

        return response()->view('marketplace.notifications', compact('items', 'messages', 'shops'))->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications, ?string $key = null)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $query = $notifications->inbox($identity);
        if ($request->boolean('messages')) {
            $query->whereIn('kind', ['maker_chat', 'shopper_chat', 'market_question', 'market_answer']);
        }
        if ($key !== null) {
            $query->where('event_key', $key)->firstOrFail();
        }
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->route('marketplace.public.account.notifications', $request->boolean('messages') ? ['messages' => 1] : []);
    }
}
