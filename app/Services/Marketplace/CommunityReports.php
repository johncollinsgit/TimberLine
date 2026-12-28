<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CommunityReports
{
    public const TOPICS = [
        'spam' => 'Spam or advertising',
        'fraud' => 'Misleading sale or impersonation',
        'abuse' => 'Harassment or abusive language',
        'off_topic' => 'Political or off-topic content',
        'rights' => 'Copied work or privacy concern',
        'safety' => 'Safety concern',
    ];

    public function reason(Request $request): string
    {
        $data = $request->validate([
            'topic' => ['nullable', 'string', Rule::in(array_keys(self::TOPICS))],
            'reason' => ['required', 'string', $request->filled('topic') ? 'max:250' : 'max:320'],
        ]);

        return isset($data['topic']) ? self::TOPICS[$data['topic']].' · '.$data['reason'] : $data['reason'];
    }

    public function submit(Identity $viewer, string $kind, int $target, string $reason): void
    {
        DB::transaction(function () use ($viewer, $kind, $target, $reason): void {
            // Serialize retries for the same reporter without suppressing another person's concern.
            Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $revision = null;
            if ($kind === 'video') {
                $revision = MakerVideo::published()->lockForUpdate()->findOrFail($target)->revision;
            } elseif ($kind === 'person') {
                $revision = app(MakerCommunity::class)->people()->where('p.identity_id', $target)
                    ->where('p.discoverable', true)->lockForUpdate()->firstOrFail(['p.profile_revision'])->profile_revision;
            } elseif ($kind === 'circle') {
                app(MakerCircles::class)->circles()->where('id', $target)->firstOrFail();
            } else {
                abort_unless(app(MakerCommunity::class)->names($kind, [$target])->has($target), 404);
            }
            $key = ['reporter_id' => $viewer->id, 'target_kind' => $kind, 'target_id' => $target, 'target_revision' => $revision];
            if (! DB::table('marketplace_social_reports')->where($key)->whereNull('reviewed_at')->exists()) {
                DB::table('marketplace_social_reports')->insert([...$key, 'reason' => $reason, 'created_at' => now()]);
            }
        }, 3);
    }

    /** Whole-Circle reports can also contain private details in their reason. */
    public static function reviewable(bool $owner): Builder
    {
        return DB::table('marketplace_social_reports')->unless($owner, fn ($rows) => $rows
            ->where(fn ($report) => $report->where('target_kind', '!=', 'circle')
                ->orWhereIn('target_id', app(MakerCircles::class)->readable(null)->select('id'))));
    }

    public function resolve(int $id, int $operator, string $action, ?string $note, bool $owner = false): void
    {
        DB::transaction(function () use ($id, $operator, $action, $note, $owner): void {
            $report = self::reviewable($owner)->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($report->reviewed_at) {
                return;
            }
            if ($action === 'hide_profile') {
                abort_unless($report->target_kind === 'person' && filled($note), 422);
                $profile = DB::table('marketplace_social_people')->where('identity_id', $report->target_id)
                    ->where('discoverable', true)->lockForUpdate()->first();
                abort_unless($profile && $report->target_revision !== null && (int) $profile->profile_revision === (int) $report->target_revision,
                    409, 'This public profile has changed. Review the current version before taking action.');
                DB::table('marketplace_social_people')->where('identity_id', $report->target_id)->update([
                    'discoverable' => false, 'share_passport' => false, 'recognition' => false,
                    'profile_revision' => $profile->profile_revision + 1,
                ]);
                MarketReminders::hideName($report->target_id);
            }
            if ($action === 'hide_video') {
                abort_unless($report->target_kind === 'video' && filled($note), 422);
                $video = MakerVideo::published()->lockForUpdate()->find($report->target_id);
                abort_unless($video && $report->target_revision !== null && $video->revision === (int) $report->target_revision, 409,
                    'The video is no longer public or the maker has published a new edit. Reload the report.');
                $video->update(['status' => 'changes', 'publish_at' => null, 'review_note' => $note, 'reviewer_user_id' => $operator]);
            }
            DB::table('marketplace_social_reports')->where('id', $id)->update(['reviewed_at' => now()]);
            Audit::create([
                'actor_user_id' => $operator,
                'action' => match ($action) {
                    'hide_video' => 'community.video_hidden',
                    'hide_profile' => 'community.profile_hidden',
                    'dismiss' => 'community.report_dismissed',
                    default => 'community.profile_report_reviewed',
                },
                'subject_id' => $id,
                'details' => ['target_kind' => $report->target_kind, 'target_id' => (int) $report->target_id, 'revision' => $report->target_revision,
                    ...($action === 'hide_profile' ? ['note' => $note] : [])],
            ]);
        }, 3);
    }
}
