<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications)
    {
        $identity = $access->identity($request);
        if (! $identity) {
            return redirect()->route('marketplace.public.account');
        }

        $items = $notifications->inbox($identity)->orderByDesc('created_at')->orderByDesc('event_key')->paginate(20);

        return view('marketplace.notifications', compact('items'));
    }

    public function read(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications, ?string $key = null)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $query = $notifications->inbox($identity);
        if ($key !== null) {
            $query->where('event_key', $key)->firstOrFail();
        }
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->route('marketplace.public.account.notifications');
    }
}
