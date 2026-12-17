<?php

namespace App\Services\ManagedWebsite;

use App\Models\FormSubmission;
use App\Models\TenantSite;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;

final class WebsiteInboxReplyAddress
{
    public function forSubmission(TenantSite $site, FormSubmission $submission): ?string
    {
        $domain = $this->domain();
        $key = (string) config('app.key');
        $email = strtolower(trim((string) $submission->submitter_email));
        if (! $domain || $key === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen((string) config('managed_website.inbox_reply_oauth_secret')) < 32
            || ! in_array($site->tenant_id, (array) config('managed_website.inbox_reply_tenant_ids'), true)) {
            return null;
        }

        $scope = json_encode(['website-inbox-reply-v1', $site->tenant_id, $site->id, $submission->id, $email, $domain], JSON_THROW_ON_ERROR);
        $tag = substr(hash_hmac('sha256', $scope, $key), 0, 32);

        return 'web+'.$submission->id.'-'.$tag.'@'.$domain;
    }

    /** The dedicated webhook authenticates the provider before admission. */
    public function receive(array $payload): bool
    {
        $domain = $this->domain();
        if (! $domain) {
            return false;
        }

        $envelope = $this->field($payload['envelope'] ?? null, 16_000);
        $recipients = $envelope ? (json_decode($envelope, true)['to'] ?? []) : [];
        if (! is_array($recipients)) {
            $recipients = [];
        }
        $recipient = count($recipients) === 1 ? strtolower($this->field($recipients[0] ?? null, 253)) : '';
        if (! preg_match('/^web\+([1-9][0-9]{0,18})-[a-f0-9]{32}@'.preg_quote($domain, '/').'$/D', $recipient, $matches)) {
            return false;
        }

        try {
            $sender = strtolower(Address::create($this->field($payload['from'] ?? null, 1024))->getAddress());
        } catch (RfcComplianceException|\InvalidArgumentException) {
            return false;
        }

        $headers = $this->field($payload['headers'] ?? null, 64_000);
        $messageId = $this->field($this->header($headers, 'message-id'), 255);
        $inReplyTo = $this->field($this->header($headers, 'in-reply-to'), 255);
        $plainText = $this->field($payload['text'] ?? null, 64_000);
        if (! $this->messageId($messageId) || ! $this->messageId($inReplyTo)
            || $plainText === '' || preg_match('/^auto-submitted:\s*(?!no(?:[;\r\n]|$))\S/im', $headers)
            || preg_match('/^content-type:\s*multipart\/report\b/im', $headers)) {
            return false;
        }

        return DB::transaction(function () use ($matches, $recipient, $sender, $messageId, $inReplyTo, $plainText, $payload): bool {
            $submission = FormSubmission::query()->find((int) $matches[1]);
            if (! $submission || strtolower(trim((string) $submission->submitter_email)) !== $sender) {
                return false;
            }
            $site = TenantSite::query()->forTenantId($submission->tenant_id)->first();
            if (! $site || ! app(WebsiteInbox::class)->enabled($site->tenant)
                || ! app(TenantModuleAccessResolver::class)->canAccess($site->tenant_id, 'managed_website')
                || ! hash_equals((string) $this->forSubmission($site, $submission), $recipient)) {
                return false;
            }

            return app(WebsiteInbox::class)->recordCustomerReply($site, $submission->id, [
                'sender' => $sender,
                'message_id' => $messageId,
                'in_reply_to' => trim($inReplyTo, '<>'),
                'subject' => mb_substr(str_replace(["\r", "\n"], ' ', $this->field($payload['subject'] ?? null, 1024)), 0, 190),
                'body' => mb_substr($plainText, 0, 10_000),
            ]);
        }, 3);
    }

    private function domain(): ?string
    {
        $domain = strtolower(trim((string) config('managed_website.inbox_reply_domain')));

        return str_contains($domain, '.') && filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ? $domain : null;
    }

    private function field(mixed $value, int $limit): string
    {
        return is_string($value) && strlen($value) <= $limit && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
    }

    private function header(string $headers, string $name): string
    {
        $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', $headers);
        preg_match_all('/^'.preg_quote($name, '/').':[ \t]*([^\r\n]+)\r?$/im', $unfolded, $matches);

        return count($matches[1]) === 1 ? trim($matches[1][0]) : '';
    }

    private function messageId(string $value): bool
    {
        return (bool) preg_match('/^<[^<>\s@]+@[^<>\s@]+>$/D', $value);
    }
}
