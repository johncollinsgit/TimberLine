<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Jobs\NotifyMarketplaceSupport;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\SupportMessage;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class HelpController extends Controller
{
    public function show(Request $request, MarketplaceAccess $access)
    {
        return response()->view('marketplace.help', ['member' => $access->identity($request)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, MarketplaceAccess $access)
    {
        $member = $access->identity($request);
        abort_unless($member, 403);
        $data = $request->validate(['request_id' => 'required|uuid', 'topic' => 'required|in:Orders,Pickup,Shopify,Account,Other', 'message' => 'required|string|min:5|max:3000']);
        $tenant = $access->store()?->tenant_id;
        abort_unless($tenant, 503);
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-help:'.$member->id.':'.$data['request_id']);
        $message = DB::transaction(function () use ($member, $tenant, $key, $data) {
            $message = SupportMessage::firstOrCreate(['tenant_id' => $tenant, 'kind' => 'web', 'provider_id' => $key->getHex()->toString()],
                ['sender' => $member->email, 'body' => $data['topic']."\n\n".$data['message'], 'media' => []]);
            $notice = Operation::firstOrCreate(['uuid' => $key->toString()], ['subject_id' => $message->id, 'kind' => 'mm_support_alert', 'status' => 'pending', 'payload' => []]);
            if ($notice->wasRecentlyCreated) {
                NotifyMarketplaceSupport::dispatch($notice->id)->afterCommit();
            }

            return $message;
        });

        return redirect()->route('marketplace.public.help')->with('status', 'Your support request was received. Your reference is MM-'.$message->id.'.');
    }
}
