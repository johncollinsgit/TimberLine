<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\DirectoryConnections;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

final class DirectoryConnectionController extends Controller
{
    public function __invoke(Request $request, int $maker, DirectoryConnections $connections, MarketplaceAccess $access)
    {
        $business = $connections->target($maker);
        $member = $access->identity($request);
        if ($request->isMethod('post')) {
            $data = $request->validate(['action' => 'required|in:notify,stop,invite,join,login', 'confirm' => 'accepted_if:action,invite',
                'email' => 'prohibited', 'recipient' => 'prohibited', 'identity_id' => 'prohibited']);
            if (in_array($data['action'], ['join', 'login'], true)) {
                $request->session()->put('mm_directory_return', ['target' => $maker, 'expires' => now()->addMinutes(20)->timestamp]);

                return $data['action'] === 'join' ? redirect()->route('marketplace.public.join.path', ['path' => 'shopper']) : redirect()->route('marketplace.public.account');
            }
            abort_unless($member, 403);
            if ($data['action'] === 'invite') {
                abort_unless($business, 404);
                $connections->invite($maker, $member);
                $message = 'Invitation submitted. The maker can request verification from the email.';
            } else {
                $connections->watch($member, $maker, $data['action'] === 'notify');
                $message = $data['action'] === 'notify' ? 'Your one-time notification is on.' : 'Notification turned off.';
            }

            return redirect()->route('marketplace.public.tr.connect', $maker)->with('status', $message);
        }
        $joined = $connections->joined($business);
        $watching = $connections->watching($maker, $member);
        $invitable = $member && $connections->canInvite($business);

        return response()->view('marketplace.tr.connect', compact('member', 'business', 'joined', 'watching', 'invitable'))
            ->header('Cache-Control', 'private, no-store');
    }
}
