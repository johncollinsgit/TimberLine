<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\SupportMessage;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

class SupportInboxController extends Controller
{
    public function index(Request $request, MarketplaceAccess $access)
    {
        $tenantId = $access->supportTenant($request->user());
        $filters = $request->validate(['kind' => 'nullable|in:sms,voicemail,web', 'unread' => 'nullable|boolean']);
        $messages = SupportMessage::forTenantId($tenantId)
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
            ->when($request->boolean('unread'), fn ($query) => $query->whereNull('read_at'))
            ->latest('id')->paginate(25)->withQueryString();

        return response()->view('marketplace.support-inbox', compact('messages', 'filters'))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $messageId, MarketplaceAccess $access)
    {
        $tenantId = $access->supportTenant($request->user());
        $message = SupportMessage::forTenantId($tenantId)->findOrFail($messageId);

        return response()->view('marketplace.support-message', compact('message'))->header('Cache-Control', 'private, no-store');
    }

    public function markRead(Request $request, int $messageId, MarketplaceAccess $access)
    {
        $tenantId = $access->supportTenant($request->user());
        $message = SupportMessage::forTenantId($tenantId)->findOrFail($messageId);
        SupportMessage::forTenantId($tenantId)->whereKey($message->id)->whereNull('read_at')
            ->update(['read_by' => $request->user()->id, 'read_at' => now()]);

        return redirect()->route('marketplace.operator.support.show', $message->id)->with('status', 'Message marked as read.');
    }
}
