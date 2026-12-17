<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAlertTransport;
use App\Services\Marketplace\MarketSupportInbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class SupportMediaController extends Controller
{
    public function show(Request $request, int $messageId, string $sid, MarketplaceAccess $access, MarketSupportInbox $inbox)
    {
        $tenantId = $access->supportTenant($request->user());
        $media = $inbox->media((int) $tenantId, $messageId, $sid);
        [$account, $token] = app(MarketplaceAlertTransport::class)->credentials();
        abort_if(blank($account) || blank($token), 503);
        $isRecording = $media['kind'] === 'voicemail';
        $path = $isRecording ? 'Recordings/'.$sid.'.mp3' : 'Messages/'.$media['provider_id'].'/Media/'.$sid;
        $http = Http::timeout(15)->withoutRedirecting();
        $source = $http->withBasicAuth($account, $token)
            ->get('https://api.twilio.com/2010-04-01/Accounts/'.$account.'/'.$path);
        if ($source->redirect()) {
            $url = (string) $source->header('Location');
            $parts = parse_url($url);
            $host = strtolower((string) ($parts['host'] ?? ''));
            abort_unless(($parts['scheme'] ?? null) === 'https' && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port'])
                && (str_ends_with($host, '.twiliocdn.com') || str_ends_with($host, '.twilio.com') || str_ends_with($host, '.amazonaws.com')), 502);

            // Fetch the signed media link without carrying Twilio account credentials across hosts.
            $source = Http::timeout(15)->withoutRedirecting()->get($url);
        }
        abort_unless($source->successful(), $source->notFound() ? 404 : 502);
        $type = strtolower(explode(';', (string) $source->header('Content-Type'))[0]);
        $types = ['audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $extension = $types[$type] ?? 'bin';
        abort_if($isRecording && ! str_starts_with($type, 'audio/'), 502);

        return response($source->body(), 200, [
            'Content-Type' => isset($types[$type]) ? $type : 'application/octet-stream',
            'Content-Disposition' => (isset($types[$type]) ? 'inline' : 'attachment').'; filename="market-message.'.$extension.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
