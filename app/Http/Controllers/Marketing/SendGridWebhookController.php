<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\ManagedWebsite\WebsiteOrderDeliveryEvidence;
use App\Services\Marketing\MarketingEmailDeliveryTrackingService;
use App\Services\Marketing\SendGridEventWebhookSignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SendGridWebhookController extends Controller
{
    public function events(
        Request $request,
        MarketingEmailDeliveryTrackingService $trackingService,
        SendGridEventWebhookSignatureVerifier $signatureVerifier,
        WebsiteOrderDeliveryEvidence $orderEvidence,
    ): JsonResponse {
        if (! $signatureVerifier->verify(
            $request->getContent(),
            $request->header('X-Twilio-Email-Event-Webhook-Signature'),
            $request->header('X-Twilio-Email-Event-Webhook-Timestamp'),
        )) {
            return response()->json(['ok' => false, 'error' => 'invalid_signature'], 403);
        }

        $payload = $request->json()->all();
        $events = is_array($payload) ? array_map(
            fn ($event) => is_array($event) ? [...$event, 'provider' => 'sendgrid'] : $event,
            $payload,
        ) : [];

        foreach ($events as $key => $event) {
            if (is_array($event) && array_key_exists(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::ARGUMENT, $event)) {
                app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class)->receive($event);
                unset($events[$key]);

                continue;
            }
            if (is_array($event) && array_key_exists(WebsiteOrderDeliveryEvidence::ARGUMENT, $event)) {
                // Native receipts never affect marketing consent or delivery history.
                // Outside production the stock verifier can be disabled for marketing fixtures.
                if (app()->environment('production') || config('marketing.messaging.responses.verify_sendgrid_event_signature')) {
                    $orderEvidence->receive($event);
                }
                unset($events[$key]);

                continue;
            }
            // Divert only signed callbacks tied to an existing marketplace email.
            if (is_array($event) && is_string($event['mm_plus_delivery'] ?? null)
                && (app()->environment('production') || config('marketing.messaging.responses.verify_sendgrid_event_signature'))
                && app(\App\Services\Marketplace\MarketplaceEventAlerts::class)->receipt('email', $event['mm_plus_delivery'], (string) ($event['event'] ?? ''))) {
                unset($events[$key]);
            }
        }

        $summary = $trackingService->handleSendGridEvents($events);

        return response()->json([
            'ok' => true,
            'processed' => $summary['processed'],
            'matched' => $summary['matched'],
            'updated' => $summary['updated'],
            'duplicates' => $summary['duplicates'],
            'unmatched' => $summary['unmatched'],
        ]);
    }
}
