<?php

namespace App\Services\ManagedWebsite;

use App\Mail\WebsiteQuoteReplyMail;
use App\Models\FormSubmission;
use App\Models\MarketingProfile;
use App\Models\MessagingConversation;
use App\Models\MessagingConversationMessage;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderNotification;
use App\Services\Marketing\CustomerCommerceSnapshotService;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Project original website submissions and native order updates into one queue.
 * Only assignment/read state is kept in the website conversation channel.
 */
class WebsiteInbox
{
    public function __construct(
        private readonly WebsiteShippingAccessService $orders,
        private readonly WebsiteOrderNotificationService $delivery,
    ) {}

    public function enabled(Tenant $tenant): bool
    {
        return ! app(StoreReadiness::class)->isStore($tenant)
            || (app(ManagedWebsiteSelfServicePolicy::class)->eligible($tenant)
                && app(TenantModuleAccessResolver::class)->canAccess($tenant->id, 'messaging'));
    }

    public function staff(TenantSite $site, bool $orders)
    {
        $roles = ['owner', 'tenant_owner', 'admin', 'manager'];
        if (! $orders) {
            $roles[] = 'marketing_manager';
        }

        return $site->tenant->users()->where('users.is_active', true)
            ->wherePivot('membership_active', true)->wherePivotIn('role', $roles)->orderBy('users.name');
    }

    private function state(TenantSite $site)
    {
        return MessagingConversation::query()->forTenantId($site->tenant_id)
            ->where('store_key', 'native-website-'.$site->id)->where('channel', 'website_inbox');
    }

    private function forms(TenantSite $site)
    {
        return FormSubmission::query()->forTenantId($site->tenant_id)
            ->whereIn('source', ['managed_website', 'managed_website_quote'])
            ->where(fn ($q) => $q->whereNull('normalized_payload->tenant_site_id')->orWhere('normalized_payload->tenant_site_id', $site->id))
            ->where(fn ($q) => $q->whereNull('metadata->site_id')->orWhere('metadata->site_id', $site->id))
            ->where(fn ($q) => $q->whereNull('normalized_payload->page_id')->orWhereIn('normalized_payload->page_id', $site->pages()->select('id')));
    }

    private function notices(TenantSite $site, ?MarketingProfile $contact = null)
    {
        $orders = $contact
            ? app(CustomerCommerceSnapshotService::class)->websiteOrdersForProfile($contact, $site)
            : WebsiteOrder::query()->withoutPosSimulation()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id);

        return WebsiteOrderNotification::query()->forTenantId($site->tenant_id)
            ->whereIn('website_order_id', $orders->select('id'));
    }

    public function items(TenantSite $site, User $actor, array $filters, ?MarketingProfile $contact = null)
    {
        abort_if($contact && (int) $contact->tenant_id !== (int) $site->tenant_id, 404);
        $kind = $filters['kind'] ?? 'all';
        $view = $filters['view'] ?? 'all';
        $search = trim($filters['q'] ?? '');
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
        $forms = $this->forms($site)->selectRaw("id as item_id, 'form' as item_source, submitted_at as received")
            // Match the sender for display only. A submitted email cannot link accounts or orders.
            ->when($contact, fn ($q) => filled($contact->email)
                ? $q->whereRaw('LOWER(TRIM(submitter_email)) = ?', [strtolower(trim($contact->email))])
                : $q->whereRaw('1 = 0'))
            ->when($kind === 'order', fn ($q) => $q->whereRaw('1 = 0'))
            ->when($kind === 'quote', fn ($q) => $q->where('source', 'managed_website_quote'))
            ->when($kind === 'quote' && isset($filters['submission']), fn ($q) => $q->whereKey($filters['submission']))
            ->when($kind === 'inquiry', fn ($q) => $q->where('source', 'managed_website'))
            ->when($search !== '', fn ($q) => $q->where(fn ($items) => $items
                ->whereRaw("submitter_name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("submitter_email LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("submitter_phone LIKE ? ESCAPE '!'", [$like])->orWhereRaw("payload LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("json_extract(metadata, '$.reply_history') LIKE ? ESCAPE '!'", [$like])
                ->orWhereIn(DB::raw('CAST(form_submissions.id AS CHAR)'), $this->state($site)->where('source_type', 'form')
                    ->whereHas('messages', fn ($messages) => $messages->where('tenant_id', $site->tenant_id)->where('direction', 'inbound')
                        ->where(fn ($reply) => $reply->whereRaw("body LIKE ? ESCAPE '!'", [$like])->orWhereRaw("subject LIKE ? ESCAPE '!'", [$like])))
                    ->select('source_id'))));
        $feed = $forms->toBase();
        $visibleNotices = null;
        if (in_array($kind, ['all', 'order'], true) && $this->orders->canManage($site->tenant, $actor)) {
            $orders = WebsiteOrder::query()->withoutPosSimulation()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where(fn ($q) => $q->whereRaw("number LIKE ? ESCAPE '!'", [$like])->orWhereIn('website_customer_id',
                    WebsiteCustomer::query()->forTenantId($site->tenant_id)->where(fn ($c) => $c->whereRaw("email LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("first_name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$like]))->select('id')));
            $visibleNotices = $this->notices($site, $contact);
            $notices = (clone $visibleNotices)->selectRaw("id as item_id, 'order' as item_source, created_at as received")
                ->when($search !== '', fn ($q) => $q->where(fn ($items) => $items
                    ->whereRaw("kind LIKE ? ESCAPE '!'", [$like])->orWhereIn('website_order_id', $orders->select('id'))));
            $feed->unionAll($notices->toBase());
        }
        // Preserve read state, but surface work as unassigned when the previous
        // assignee can no longer handle this kind of item in this business.
        $staff = $this->staff($site, false)->reorder()->select(['users.id as member_id', 'tenant_user.role as member_role']);
        $triage = $this->state($site)
            ->leftJoinSub($staff->toBase(), 'staff', fn ($join) => $join
                ->on('staff.member_id', '=', 'assigned_to')
                ->where(fn ($q) => $q->where('source_type', 'form')->orWhere('staff.member_role', '!=', 'marketing_manager')))
            ->select('source_type', 'source_id', 'staff.member_id as assigned_to', 'unread_count', 'last_inbound_at');
        $records = DB::query()->fromSub($feed, 'feed')
            ->leftJoinSub($triage, 'triage', fn ($join) => $join
                ->on('triage.source_type', '=', 'feed.item_source')->on('triage.source_id', '=', DB::raw('CAST(feed.item_id AS CHAR)')))
            ->when($view === 'unread', fn ($q) => $q->whereRaw('coalesce(unread_count,1) > 0'))
            ->when($view === 'mine', fn ($q) => $q->where('assigned_to', $actor->id))
            ->when($view === 'unassigned', fn ($q) => $q->whereNull('assigned_to'))
            ->orderByRaw('COALESCE(last_inbound_at, received) DESC')->orderBy('item_source')->orderByDesc('item_id')->paginate(20)->withQueryString();

        $rows = $records->getCollection();
        $formIds = $rows->where('item_source', 'form')->pluck('item_id');
        $submissions = $this->forms($site)->whereIn('id', $formIds)->get()->keyBy('id');
        $messages = $visibleNotices?->whereIn('id', $rows->where('item_source', 'order')->pluck('item_id'))->get()->keyBy('id') ?? collect();
        $customerReplies = $this->state($site)->where('source_type', 'form')->whereIn('source_id', $formIds->map(fn ($id) => (string) $id))
            ->whereNotNull('last_inbound_at')->with(['messages' => fn ($messages) => $messages->where('tenant_id', $site->tenant_id)
            ->where('direction', 'inbound')->orderByDesc('id')->limit(20)])->get()->keyBy('source_id');
        $records->setCollection($rows->map(function ($row) use ($submissions, $messages, $customerReplies) {
            $row->record = ($row->item_source === 'form' ? $submissions : $messages)->get($row->item_id);
            $row->customerReplies = $row->item_source === 'form' ? $customerReplies->get($row->item_id)?->messages : null;

            return $row;
        })->filter(fn ($row) => $row->record !== null));

        return $records;
    }

    public function update(TenantSite $site, User $actor, string $source, int $id, array $data): void
    {
        DB::transaction(function () use ($site, $actor, $source, $id, $data) {
            if ($source === 'order') {
                $this->orders->assertCanManage($site->tenant, $actor);
                $this->notices($site)->lockForUpdate()->findOrFail($id);
            } else {
                $this->forms($site)->lockForUpdate()->findOrFail($id);
            }
            $state = $this->lockedConversation($site, $source, $id);
            if (array_key_exists('assigned_to', $data)) {
                abort_if($data['assigned_to'] && ! $this->staff($site, $source === 'order')->whereKey($data['assigned_to'])->exists(), 422, 'Choose a current team member.');
                $state->assigned_to = $data['assigned_to'];
            }
            if (isset($data['read'])) {
                $state->unread_count = $data['read'] ? 0 : 1;
            }
            $state->source_context = ['updated_by' => $actor->id, 'updated_at' => now()->toIso8601String()];
            $state->save();
        });
    }

    private function lockedConversation(TenantSite $site, string $source, int $id): MessagingConversation
    {
        return $this->state($site)->where('source_type', $source)->where('source_id', (string) $id)->lockForUpdate()->first()
            ?? new MessagingConversation(['tenant_id' => $site->tenant_id, 'store_key' => 'native-website-'.$site->id,
                'channel' => 'website_inbox', 'source_type' => $source, 'source_id' => (string) $id, 'unread_count' => 1]);
    }

    /** Called within the already authenticated inbound webhook transaction. */
    public function recordCustomerReply(TenantSite $site, int $id, array $input): bool
    {
        $submission = $this->forms($site)->lockForUpdate()->find($id);
        if (! $submission || strtolower(trim((string) $submission->submitter_email)) !== $input['sender']) {
            return false;
        }
        $metadata = $submission->metadata ?? [];
        $messageIds = array_column((array) ($metadata['reply_history'] ?? []), 'message_id');
        $messageIds[] = data_get($metadata, 'reply_pending.message_id');
        if (! in_array($input['in_reply_to'], $messageIds, true)) {
            return false;
        }
        $dedupe = hash('sha256', implode(':', ['website-inbox-email', $site->tenant_id, $site->id, $id, $input['message_id']]));
        if (MessagingConversationMessage::query()->forTenantId($site->tenant_id)->where('dedupe_hash', $dedupe)->exists()) {
            return true;
        }
        $state = $this->lockedConversation($site, 'form', $id);
        $state->fill(['unread_count' => 1, 'last_inbound_at' => now(), 'last_message_at' => now()])->save();
        $state->messages()->create([
            'tenant_id' => $site->tenant_id, 'store_key' => $state->store_key, 'channel' => 'website_inbox',
            'direction' => 'inbound', 'provider' => 'sendgrid_website_inbox', 'dedupe_hash' => $dedupe,
            'body' => $input['body'], 'subject' => $input['subject'], 'from_identity' => $input['sender'],
            'metadata' => ['message_id' => $input['message_id']], 'received_at' => now(),
        ]);

        return true;
    }

    public function ready(TenantSite $site): bool
    {
        $readiness = $this->delivery->readiness($site->tenant);

        // Platform SES needs its own approved outbox contract, not direct Mail.
        return $this->enabled($site->tenant) && $readiness['ready'] && $readiness['transport'] !== 'ses_platform_confirmed'
            && ! app(ConnectedWebsiteService::class)->connected($site);
    }

    public function reply(TenantSite $site, User $actor, int $id, array $data): void
    {
        $data['attempt'] = strtolower($data['attempt']);
        [$to, $mailer, $mail] = DB::transaction(function () use ($site, $actor, $id, $data) {
            $submission = $this->forms($site)->lockForUpdate()->findOrFail($id);
            abort_unless($this->ready($site), 423, 'Review transactional email setup before replying.');
            $to = $submission->submitter_email;
            abort_unless(filter_var($to, FILTER_VALIDATE_EMAIL) && ! preg_match('/[\r\n]/', $to), 422);
            $meta = $submission->metadata ?? [];
            $history = array_change_key_case((array) ($meta['reply_history'] ?? []));
            if (! empty($meta['reply_pending']) || isset($history[$data['attempt']]) || isset($meta['reply_reviews'][$data['attempt']])) {
                throw ValidationException::withMessages(['reply' => 'This reply has already been submitted. Review the conversation before sending again.']);
            }
            $from = trim((string) config('managed_website.order_notifications_from_address'));
            $messageId = 'store-reply-'.hash('sha256', implode(':', [$site->tenant_id, $site->id, $id, $data['attempt']])).strrchr($from, '@');
            try {
                $replyAddress = app(WebsiteInboxReplyAddress::class)->forSubmission($site, $submission);
                $latestInbound = $replyAddress ? $this->lockedConversation($site, 'form', $id)->messages()
                    ->where('direction', 'inbound')->where('tenant_id', $site->tenant_id)->latest('id')->first() : null;
                $mail = (new WebsiteQuoteReplyMail($data['subject'], $data['reply'], $messageId, data_get($latestInbound?->metadata, 'message_id')))
                    ->from($from, config('managed_website.order_notifications_from_name'));
                if ($replyAddress) {
                    $mail->replyTo($replyAddress);
                }
                $mailer = Mail::mailer(trim((string) config('managed_website.order_notifications_mailer')));
                // A local template failure cannot have reached the provider. Leave the reply editable.
                $content = $mail->content();
                foreach ([$content->view, $content->text] as $view) {
                    view($view, ['reply' => $data['reply']])->render();
                }
            } catch (\Throwable) {
                throw ValidationException::withMessages(['reply' => 'The reply could not be prepared. Nothing was sent. Review and try again.']);
            }
            $meta['reply_pending'] = ['attempt' => $data['attempt'], 'user' => $actor->id,
                'subject' => $data['subject'], 'reply' => $data['reply'],
                'message_id' => $messageId, 'answered_message_id' => $latestInbound?->id, 'started' => now()->toIso8601String()];
            $submission->update(['metadata' => $meta]);

            return [$to, $mailer, $mail];
        });
        try {
            $result = $mailer->to($to)->send($mail);
            if (! $result && ! (app()->environment('testing') && Mail::getFacadeRoot() instanceof \Illuminate\Support\Testing\Fakes\MailFake)) {
                throw new \RuntimeException('Unconfirmed mail transport.');
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages(['reply' => 'Email acceptance is unconfirmed. Review delivery with support before retrying.']);
        }
        DB::transaction(function () use ($site, $actor, $id, $data) {
            $current = $this->forms($site)->lockForUpdate()->findOrFail($id);
            $meta = $current->metadata;
            abort_unless(data_get($meta, 'reply_pending.attempt') === $data['attempt'], 409);
            $this->recordAcceptance($site, $actor, $current, $meta);
        });
    }

    public function canReview(TenantSite $site, User $actor): bool
    {
        return $actor->is_active && $actor->tenants()->whereKey($site->tenant_id)
            ->wherePivot('membership_active', true)->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])->exists();
    }

    /** Resolve a lost acknowledgment from provider evidence. Never dispatch mail during review. */
    public function review(TenantSite $site, User $actor, int $id, array $data): void
    {
        abort_unless($this->enabled($site->tenant) && $this->canReview($site, $actor), 403);
        DB::transaction(function () use ($site, $actor, $id, $data): void {
            $current = $this->forms($site)->lockForUpdate()->findOrFail($id);
            $meta = $current->metadata;
            $pending = $meta['reply_pending'] ?? [];
            $attempt = strtolower($data['attempt']);
            abort_unless($attempt === strtolower($pending['attempt'] ?? '') && ! empty($pending['message_id'])
                && ! empty($pending['started']) && now()->subMinutes(5)->gte($pending['started']), 409,
                'Refresh the conversation. Only unresolved replies over five minutes old can be reviewed.');
            $meta['reply_reviews'][$attempt] = [
                'message_id' => $pending['message_id'], 'outcome' => $data['outcome'],
                'reviewed_by' => $actor->id, 'reviewed_at' => now()->toIso8601String(), 'evidence' => $data['evidence'],
            ];
            if ($data['outcome'] === 'accepted') {
                $this->recordAcceptance($site, $actor, $current, $meta);

                return;
            }
            unset($meta['reply_pending']);
            $current->update(['metadata' => $meta]);
        });
    }

    private function recordAcceptance(TenantSite $site, User $actor, FormSubmission $current, array $meta): void
    {
        $pending = $meta['reply_pending'];
        unset($meta['reply_pending']);
        // Legacy pending records lack a copy of the body. Never infer one from review input.
        if (isset($pending['subject'], $pending['reply'])) {
            $response = ['subject' => $pending['subject'], 'reply' => $pending['reply'], 'message_id' => $pending['message_id'],
                'responded_at' => $pending['started'], 'responded_by_user_id' => $pending['user']];
            $meta['reply_history'][strtolower($pending['attempt'])] = $response;
            if ($current->source === 'managed_website_quote') {
                $meta['quote_response'] = $response;
            }
        }
        $current->update(['status' => 'responded', 'metadata' => $meta]);
        $state = $this->lockedConversation($site, 'form', $current->id);
        // A customer can answer while the outbound SMTP acceptance is pending.
        // Preserve that unread reply when this worker records the send.
        $answered = (int) ($pending['answered_message_id'] ?? 0);
        if (! $state->last_inbound_at || ! $state->messages()->where('tenant_id', $site->tenant_id)
            ->where('direction', 'inbound')->where('id', '>', $answered)->exists()) {
            $this->update($site, $actor, 'form', $current->id, ['read' => true]);
        }
    }
}
