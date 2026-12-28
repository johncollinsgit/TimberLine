<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAlertTransport;
use App\Services\Marketplace\MarketSupportInbox;
use App\Services\Voice\TwilioCallEventAdapter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;

class SupportPhoneController extends Controller
{
    public function sms(Request $request, MarketSupportInbox $inbox): Response
    {
        [$form, $tenantId] = $this->verified($request);
        $this->verifyRecipient($form);
        $id = $form['MessageSid'] ?? '';
        $from = $form['From'] ?? '';
        abort_unless(preg_match('/^(?:SM|MM)[a-f0-9]{32}$/iD', $id) && preg_match('/^\+[1-9][0-9]{6,14}$/D', $from), 422);
        if (app(\App\Services\Marketplace\MakerPlus::class)->incoming($from, $form['Body'] ?? '', $form['OptOutType'] ?? '')) {
            return $this->twiml('');
        }
        $keyword = strtoupper(trim($form['Body'] ?? ''));
        if (in_array(strtoupper($form['OptOutType'] ?? ''), ['HELP', 'START'], true) || in_array($keyword, ['START', 'UNSTOP'], true)) {
            // Advanced Opt-Out has already responded. START alone must never restore subscriptions.
            return $this->twiml('');
        }
        if (in_array($keyword, ['HELP', 'INFO'], true) && (app(MarketplaceAlertTransport::class)->smsReady() || app(MarketplaceAlertTransport::class)->reminderSmsReady())) {
            $help = htmlspecialchars('Markets & Makers alerts. Help: https://'.config('marketplace.host').'/help. Reply STOP to unsubscribe.', ENT_XML1);

            return $this->twiml('<Message>'.$help.'</Message>');
        }
        $media = [];
        $count = $form['NumMedia'] ?? '0';
        abort_unless(ctype_digit($count) && (int) $count <= 10, 422);
        for ($i = 0; $i < (int) $count; $i++) {
            $root = 'https://api.twilio.com/2010-04-01/Accounts/'.$form['AccountSid'].'/Messages/'.$id.'/Media/';
            $url = $form['MediaUrl'.$i] ?? '';
            abort_unless(str_starts_with($url, $root), 422);
            $sid = substr($url, strlen($root));
            abort_unless(preg_match('/^ME[a-f0-9]{32}$/iD', $sid), 422);
            $media[] = $sid;
        }
        $inbox->receive($tenantId, 'sms', $id, $from, $form['Body'] ?? '', $media);

        return $this->twiml('');
    }

    public function alertStatus(Request $request, string $ref): Response
    {
        [$form] = $this->verified($request);
        abort_unless(($form['From'] ?? null) === config('marketplace.support_phone')
            && preg_match('/^SM[0-9a-f]{32}$/iD', (string) ($form['MessageSid'] ?? '')), 403);
        app(\App\Services\Marketplace\MarketplaceEventAlerts::class)->receipt('sms', $ref, $form['MessageStatus'] ?? '', $form['MessageSid']);

        return $this->twiml('');
    }

    public function voice(Request $request): Response
    {
        [$form, $tenantId] = $this->verified($request);
        $this->verifyRecipient($form);
        $call = $form['CallSid'] ?? '';
        abort_unless(preg_match('/^CA[a-f0-9]{32}$/iD', $call) && ($form['Direction'] ?? null) === 'inbound', 422);
        $from = $form['From'] ?? '';
        $caller = preg_match('/^\+[1-9][0-9]{6,14}$/D', $from) ? $from : 'Anonymous caller';
        $ticket = Crypt::encryptString(json_encode(['tenant' => $tenantId, 'call' => $call, 'caller' => $caller, 'until' => now()->addWeek()->timestamp], JSON_THROW_ON_ERROR));
        $callback = $this->endpoint('recording').'?'.http_build_query(['ticket' => $ticket], '', '&', PHP_QUERY_RFC3986);
        $done = $this->endpoint('goodbye');

        return $this->twiml('<Say>Thanks for calling Markets and Makers. To leave a recorded voicemail for our team, speak after the tone. Press pound when you are finished, or hang up.</Say>'
            .'<Record action="'.e($done).'" method="POST" recordingStatusCallback="'.e($callback).'" recordingStatusCallbackMethod="POST" recordingStatusCallbackEvent="completed" maxLength="120" timeout="5" finishOnKey="#" playBeep="true" />');
    }

    public function recording(Request $request, MarketSupportInbox $inbox): Response
    {
        [$form, $tenantId] = $this->verified($request);
        try {
            $ticket = json_decode(Crypt::decryptString((string) $request->query('ticket')), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(403);
        }
        abort_unless(is_array($ticket) && ($ticket['tenant'] ?? null) === $tenantId && ($ticket['call'] ?? null) === ($form['CallSid'] ?? '')
            && ($ticket['until'] ?? 0) >= now()->timestamp, 403);
        $sid = $form['RecordingSid'] ?? '';
        abort_unless(preg_match('/^RE[a-f0-9]{32}$/iD', $sid) && ($form['RecordingStatus'] ?? null) === 'completed', 422);
        $duration = $form['RecordingDuration'] ?? '';
        abort_unless(ctype_digit($duration) && strlen($duration) < 5, 422);
        if ((int) $duration > 0) {
            $inbox->receive($tenantId, 'voicemail', $sid, $ticket['caller'], 'Voicemail · '.(int) $duration.' seconds', [$sid]);
        }

        return response()->noContent();
    }

    public function goodbye(Request $request): Response
    {
        [$form] = $this->verified($request);
        $this->verifyRecipient($form);

        return $this->twiml('<Say>Thank you for calling Markets and Makers. Goodbye.</Say><Hangup/>');
    }

    private function verified(Request $request): array
    {
        // Verify the original URL-encoded values, including whitespace and empty provider fields.
        abort_unless(str_starts_with((string) $request->header('Content-Type'), 'application/x-www-form-urlencoded'), 415);
        $raw = $request->getContent();
        abort_if(strlen($raw) > 65536, 413);
        parse_str($raw, $form);
        [$expectedAccount, $token] = app(MarketplaceAlertTransport::class)->credentials();
        $url = 'https://'.config('marketplace.host').$request->getRequestUri();
        abort_unless($expectedAccount !== '' && $token !== '' && ($form['AccountSid'] ?? null) === $expectedAccount
            && app(TwilioCallEventAdapter::class)->verifies($url, $form, (string) $request->header('X-Twilio-Signature'), $token), 403);
        $store = app(MarketplaceAccess::class)->store();
        abort_unless($store && $store->tenant_id > 0, 503);

        return [$form, (int) $store->tenant_id];
    }

    private function verifyRecipient(array $form): void
    {
        abort_unless(filled(config('marketplace.support_phone')) && ($form['To'] ?? '') === config('marketplace.support_phone'), 403);
    }

    private function endpoint(string $action): string
    {
        return 'https://'.config('marketplace.host').route('marketplace.public.phone.'.$action, [], false);
    }

    private function twiml(string $body): Response
    {
        return response('<?xml version="1.0" encoding="UTF-8"?><Response>'.$body.'</Response>', 200, ['Content-Type' => 'application/xml']);
    }
}
