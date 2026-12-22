<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Operation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class VideoAlertPreferences
{
    public const KIND = 'marketplace_video_mute';

    private function marker(int $member, int $video): array
    {
        return ['kind' => self::KIND, 'subject_id' => $member,
            'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/video-mute/'.$member.'/'.$video)->toString()];
    }

    public function isMuted(int $member, int $video): bool
    {
        return Operation::where($this->marker($member, $video))->exists();
    }

    private function available(Identity $member, array $ids): Collection
    {
        return MakerVideo::published()->with('maker')->whereKey($ids)
            ->whereNotIn('maker_id', app(MakerCommunity::class)->blockedShops($member))->get()
            ->filter(fn ($video) => $video->releaseStatus() === 'approved' && $video->commentsEnabled() && $video->isPlayable())->keyBy('id');
    }

    public function video(Identity $member, int $id): ?MakerVideo
    {
        return $this->available($member, [$id])->get($id);
    }

    public function mutedVideos(Identity $member): LengthAwarePaginator
    {
        $rows = Operation::where('kind', self::KIND)->where('subject_id', $member->id)->latest('id')->paginate(12);
        $ids = $rows->getCollection()->map(fn ($row) => (int) ($row->payload['video'] ?? 0))->filter();
        $videos = $this->available($member, $ids->values()->all());

        return $rows->through(function (Operation $row) use ($videos) {
            $id = (int) $row->payload['video'];

            return ['id' => $id, 'video' => $videos->get($id)];
        });
    }

    public function set(Identity $member, int $video, bool $enabled): void
    {
        DB::transaction(function () use ($member, $video, $enabled): void {
            Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            $marker = $this->marker($member->id, $video);
            if ($enabled) {
                Operation::where($marker)->delete();

                return;
            }
            abort_unless($this->video($member, $video), 404);
            Operation::firstOrCreate($marker, ['status' => 'muted', 'payload' => ['video' => $video]]);
        }, 3);
    }
}
