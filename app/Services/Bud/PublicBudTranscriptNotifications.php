<?php

namespace App\Services\Bud;

use App\Mail\PublicBudConversationMail;
use App\Mail\PublicBudVisitorMail;
use App\Models\ServiceInquiry;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Throwable;

class PublicBudTranscriptNotifications
{
    private const INQUIRY_EMAIL = 'bud-chat@theeverbranch.com';

    private const IDLE_MINUTES = 5;

    public function record(string $sessionId, string $conversationId, array $inquiryData, string $question, string $reply, ?string $followUp, ?string $visitorEmail): void
    {
        DB::transaction(function () use ($sessionId, $conversationId, $inquiryData, $question, $reply, $followUp, $visitorEmail): void {
            $key = $this->key($sessionId, $conversationId);
            $inquiry = $this->openConversation($key);
            if ($inquiry !== null && $inquiry->calculator_payload['bud_notify_after'] <= now()->utc()->toIso8601String()) {
                $inquiry = null;
            }
            $history = $inquiry?->calculator_payload['transcript'] ?? [];
            $history[] = ['role' => 'user', 'text' => $question];
            $history[] = ['role' => 'assistant', 'text' => $reply];
            if ($followUp !== null) {
                $history[] = ['role' => 'assistant', 'text' => $followUp];
            }

            $inquiryData['calculator_payload'] = array_replace($inquiry?->calculator_payload ?? [], $inquiryData['calculator_payload'] + [
                'conversation_id' => $conversationId,
                'bud_conversation_key' => $key,
                'bud_notify_after' => now()->addMinutes(self::IDLE_MINUTES)->utc()->toIso8601String(),
                'bud_question' => $question,
                'bud_reply' => $reply,
                'bud_follow_up' => $followUp,
                'transcript' => $history,
            ]);

            if ($visitorEmail !== null && ! isset($inquiryData['calculator_payload']['bud_visitor_email'])) {
                $inquiryData['calculator_payload']['bud_visitor_email'] = $visitorEmail;
            }

            if ($inquiry === null) {
                ServiceInquiry::query()->create($inquiryData + ['email' => self::INQUIRY_EMAIL, 'status' => 'new']);

                return;
            }

            $inquiry->update($inquiryData);
        });
    }

    public function finish(string $sessionId, string $conversationId): void
    {
        DB::transaction(function () use ($sessionId, $conversationId): void {
            $inquiry = $this->openConversation($this->key($sessionId, $conversationId));
            if ($inquiry === null) {
                return;
            }

            $payload = $inquiry->calculator_payload;
            $payload['bud_closed_at'] = $payload['bud_notify_after'] = now()->utc()->toIso8601String();
            $inquiry->update(['calculator_payload' => $payload]);
        });
    }

    public function sendDue(): void
    {
        $recipient = trim((string) config('everbranch.bud.support_email', ''));
        if ($recipient !== '') {
            $this->deliver($this->endedConversations(), 'bud_notification', function (ServiceInquiry $inquiry) use ($recipient): bool {
                $payload = $inquiry->calculator_payload;
                Mail::to($recipient)->send(new PublicBudConversationMail(
                    $inquiry, $payload['bud_question'], $payload['bud_reply'], $payload['context'], $payload['transcript'],
                ));

                return true;
            });
        }

        $this->deliver(
            $this->conversations()->whereNotNull('calculator_payload->bud_visitor_email')
                ->where('created_at', '>=', now()->subDay()),
            'bud_verification',
            function (ServiceInquiry $inquiry): bool {
                $email = $inquiry->calculator_payload['bud_visitor_email'];
                $limitKey = 'public-bud-verification:'.hash('sha256', strtolower($email));

                return RateLimiter::attempt($limitKey, 3, function () use ($inquiry, $email): bool {
                    $url = URL::temporarySignedRoute('platform.bud.transcripts.confirm', now()->addDay(), ['inquiry' => $inquiry->id]);
                    Mail::to($email)->send(new PublicBudVisitorMail($url));

                    return true;
                }, 3600);
            },
        );

        $this->deliver(
            $this->endedConversations()->whereNotNull('calculator_payload->bud_visitor_verified_at'),
            'bud_visitor_summary',
            function (ServiceInquiry $inquiry): bool {
                $payload = $inquiry->calculator_payload;
                Mail::to($payload['bud_visitor_email'])->send(PublicBudVisitorMail::summary($payload));

                return true;
            },
        );
    }

    public function verifyVisitor(ServiceInquiry $inquiry): void
    {
        DB::transaction(function () use ($inquiry): void {
            $inquiry = $this->conversations()->lockForUpdate()->findOrFail($inquiry->id);
            $payload = $inquiry->calculator_payload;
            abort_unless(isset($payload['bud_visitor_email'], $payload['bud_verification_claimed_at']), 404);
            if (! isset($payload['bud_visitor_verified_at'])) {
                $payload['bud_visitor_verified_at'] = now()->utc()->toIso8601String();
                $inquiry->update(['calculator_payload' => $payload]);
            }
        });
    }

    private function deliver(Builder $candidates, string $kind, Closure $send): void
    {
        $candidates->whereNull("calculator_payload->{$kind}_claimed_at");
        $due = (clone $candidates)->orderBy('id')->limit(50)->pluck('id');
        foreach ($due as $id) {
            $inquiry = DB::transaction(function () use ($id, $candidates, $kind): ?ServiceInquiry {
                $inquiry = (clone $candidates)->lockForUpdate()->find($id);
                if ($inquiry !== null) {
                    $payload = $inquiry->calculator_payload;
                    // Claim before delivery so an ambiguous mail failure cannot send a duplicate.
                    $payload[$kind.'_claimed_at'] = now()->utc()->toIso8601String();
                    $inquiry->update(['calculator_payload' => $payload]);
                }

                return $inquiry;
            });

            if ($inquiry === null) {
                continue;
            }

            try {
                $outcome = $send($inquiry) ? 'sent' : 'skipped';
            } catch (Throwable $exception) {
                $outcome = 'failed';
                report($exception);
            }

            DB::transaction(function () use ($id, $kind, $outcome): void {
                $inquiry = $this->conversations()->lockForUpdate()->find($id);
                if ($inquiry !== null) {
                    $payload = $inquiry->calculator_payload;
                    $payload[$kind.'_'.$outcome.'_at'] = now()->utc()->toIso8601String();
                    $inquiry->update(['calculator_payload' => $payload]);
                }
            });
        }
    }

    private function openConversation(string $key): ?ServiceInquiry
    {
        $inquiry = $this->conversations()
            ->where('calculator_payload->bud_conversation_key', $key)
            ->latest('id')->lockForUpdate()->first();

        return isset($inquiry?->calculator_payload['bud_closed_at']) || isset($inquiry?->calculator_payload['bud_notification_claimed_at']) || isset($inquiry?->calculator_payload['bud_visitor_summary_claimed_at'])
            ? null
            : $inquiry;
    }

    /** @return Builder<ServiceInquiry> */
    private function endedConversations(): Builder
    {
        return $this->conversations()
            ->where('calculator_payload->bud_notify_after', '<=', now()->utc()->toIso8601String());
    }

    /** @return Builder<ServiceInquiry> */
    private function conversations(): Builder
    {
        return ServiceInquiry::query()->where('email', self::INQUIRY_EMAIL);
    }

    private function key(string $sessionId, string $conversationId): string
    {
        return hash('sha256', $sessionId.'|'.$conversationId);
    }
}
