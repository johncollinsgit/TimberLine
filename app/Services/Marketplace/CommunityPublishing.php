<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CommunityPublishing
{
    public function __construct(
        private CommunityAuthors $authors,
        private StudioStories $stories,
        private MakerCircles $circles,
        private MakerCommunity $community,
        private MarketplaceNotifications $notifications,
    ) {}

    /** MemberSession sets this proof only after primary sign-in and any required challenge. */
    public static function verified(Request $request, Identity $viewer): bool
    {
        if (! $request->hasSession() || $request->attributes->has('studio_maker')
            || $request->session()->hasAny(['marketplace_challenge', 'marketplace_preview', 'marketplace_impersonator'])) {
            return false;
        }
        $signedIn = $request->session()->get('marketplace_authenticated_at');

        return is_int($signedIn) && $signedIn > 0 && $signedIn <= now()->timestamp
            && $viewer->active && app(MarketplaceAccess::class)->identity($request)?->is($viewer);
    }

    /** Match specific solicitations, link floods and direct threats. Opinions and ratings are immaterial. */
    public static function reason(CommunityEntry $item, ?string $alt, ?array $options): ?string
    {
        $fields = [$item->body, $item->public_name, $item->story_context['title'] ?? null, $alt, ...($options ?? [])];
        $text = preg_replace('/\p{Cf}/u', '', implode("\n", $fields));
        if ($text === null) {
            return 'Unreadable text';
        }
        if (preg_match_all('~\b(?:https?://|www\.)\S+~iu', $text) >= 3) {
            return 'Multiple links';
        }
        $patterns = [
            '/\b(?:send|wire|transfer|pay|venmo)\s+(?:(?:me|us|a|the|your|booth|vendor|stall|space|reservation|refundable|personal|\$\d+)\s+){0,6}(?:deposit|fee|payment|balance)\s+(?:by|using|via|through|on|to|with|into)\s+(?:(?:my|our|a|the|personal)\s+){0,3}(?:zelle|venmo|cash\s*app|bitcoin|crypto|gift\s*cards?|paypal\s+friends|personal\s+account)\b/iu' => 'Possible payment scam',
            '/\b(?:send|wire|transfer|pay)\s+(?:me\s+|us\s+)?(?:a\s+|the\s+|your\s+)?(?:money|payments?|deposit|funds|cash|\$\d+)\s+(?:by|using|via|through|on|to|with)\s+(?:zelle|venmo|cash\s*app|bitcoin|crypto|gift\s*cards?|paypal\s+friends)\b/iu' => 'Possible payment scam',
            '/\bpay\s+(?:me|us)\s+(?:directly\s+)?(?:by|using|via|through|on|with|in)\s+(?:zelle|venmo|cash\s*app|bitcoin|crypto|gift\s*cards?|paypal\s+friends)\b/iu' => 'Possible payment scam',
            '/\b(?:send|wire|transfer)\s+(?:me\s+|us\s+)?(?:bitcoin|crypto|gift\s*card\s+(?:codes?|numbers?))\b/iu' => 'Possible payment scam',
            '/\b(?:pay|send\s+(?:money|payment))\s+(?:me\s+|us\s+)?(?:off[- ]?platform|outside\s+(?:the\s+|this\s+)?(?:marketplace|app|site))\b/iu' => 'Possible payment scam',
            '/\b(?:send|share|text|dm)\s+(?:me\s+|us\s+)?(?:your|the)\s+(?:password|(?:login|verification|security|one[- ]time)\s+code)\b/iu' => 'Request for a password or verification code',
            '/\b(?:guaranteed\s+(?:daily\s+)?(?:profits?|returns?)|double\s+your\s+money|claim\s+your\s+(?:cash\s+)?prize)\b/iu' => 'Possible prize or investment scam',
            '/\b(?:i|we)(?:[’\x27]ll| will| am going to| are going to)\s+(?:kill|shoot|hurt)\s+you\b/iu' => 'Possible direct threat',
        ];
        foreach ($patterns as $pattern => $reason) {
            if (preg_match($pattern, $text) !== 0) {
                return $reason;
            }
        }

        return null;
    }

    /** Never promote a replay, an edited queued story or an already moderated submission. */
    public function consider(Request $request, Identity $viewer, CommunityEntry $item, ?string $alt = null, ?array $options = null): void
    {
        if (! $item->wasRecentlyCreated) {
            return;
        }
        if ($reason = self::reason($item, $alt, $options)) {
            // Persist only the safety category. A member report is separate and sets reported_at.
            $item->update(['report_reason' => $reason]);

            return;
        }
        if (! self::verified($request, $viewer)) {
            return;
        }

        $this->publish($item);
    }

    /** Called inside the submission or moderation transaction with the new or locked entry. */
    public function publish(CommunityEntry $item, ?int $reviewer = null): void
    {
        abort_unless($item->status === 'pending', 409);
        $owner = $item->identity()->where('active', true)->firstOrFail();
        $key = match ($item->actor_kind) {
            'customer' => 'customer', 'maker' => 'maker:'.$item->maker_id, 'market' => 'market:'.$item->market_id,
        };
        abort_unless($this->authors->choices($owner)->has($key), 409, 'The author no longer represents this page.');
        $this->stories->check($item);
        if ($item->video_id) {
            $video = $item->video()->published()->where('revision', $item->video_revision)->lockForUpdate()->first();
            abort_unless($video && $video->commentsEnabled() && $video->isPlayable(), 409, 'This discussion is unavailable.');
            if ($item->parent_id) {
                abort_unless(CommunityEntry::published($item->video_id)->forParticipant($owner)
                    ->whereNull('parent_id')->lockForUpdate()->find($item->parent_id), 409);
            }
        } elseif ($item->parent_id) {
            abort_unless(CommunityEntry::visible($owner)->forParticipant($owner)->whereNull('parent_id')
                ->lockForUpdate()->find($item->parent_id), 409, 'The original post is unavailable.');
            if ($item->reply_to_id) {
                abort_unless(CommunityEntry::visible($owner)->forParticipant($owner)
                    ->where('parent_id', $item->parent_id)->whereNull('reply_to_id')
                    ->lockForUpdate()->find($item->reply_to_id), 409, 'The comment is unavailable.');
            }
        }
        $circleId = $item->video_id ? null : $this->circles->circleForEntry($item);
        if ($circleId) {
            $circle = $this->circles->circles()->where('id', $circleId)->lockForUpdate()->first();
            abort_unless($circle && $item->actor_kind !== 'market' && $this->canPostIn($circle, $owner, $item->maker_id, ! $item->parent_id), 409,
                'The author can no longer post in this circle.');
        }

        $item->update(['status' => 'published', 'published_at' => now(), 'reviewed_by' => $reviewer, 'report_reason' => null]);
        $this->notifications->communityReviewed($item);
        if ($circleId && ! $item->parent_id && $circle->visibility === 'public') {
            $shop = DB::table('marketplace_circle_posts')->where('entry_id', $item->id)->value('recommended_maker_id');
            if ($shop) {
                $this->community->notify('maker', $shop, 'recommendation', (string) $item->id, $item->id, 'A circle member recommended your shop.');
            }
        }
    }

    /** Existing shop-founded circles retain their shop seats for original posts only. */
    public function canPostIn(object $circle, Identity $viewer, ?int $makerId, bool $startThread): bool
    {
        if ($makerId) {
            return $startThread && $circle->founder_maker_id && $circle->visibility === 'public'
                && $this->circles->seat($circle->id, 'maker', $makerId)->where('status', 'member')->exists();
        }

        return $this->circles->canContribute($circle->id, $viewer, $startThread);
    }
}
