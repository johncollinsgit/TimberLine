<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class MakerLiveStream
{
    public function configured(): bool
    {
        return preg_match('/^[a-f0-9]{32}$/D', (string) config('marketplace.stream_account')) && filled(config('marketplace.stream_token'));
    }

    private function provider(string $method, string $path, array $body = [], array $headers = []): array
    {
        abort_unless($this->configured(), 503, 'Markets & Makers live hosting is not configured.');
        $response = Http::withToken(config('marketplace.stream_token'))->acceptJson()->withHeaders($headers)->timeout(8)->send($method,
            'https://api.cloudflare.com/client/v4/accounts/'.config('marketplace.stream_account').'/stream/'.$path,
            $body ? ['json' => $body] : []);
        if ($method === 'DELETE' && $response->status() === 404) {
            return [];
        }
        abort_unless($response->successful() && $response->json('success'), 503, 'The live provider could not confirm this request.');

        return $response->json('result') ?? [];
    }

    public function start(Maker $owner, string $session, string $title, array $grants): array
    {
        $ids = array_map('intval', array_keys($grants));
        sort($ids);
        abort_unless(in_array((int) $owner->id, $ids, true), 403);
        foreach ($ids as $id) {
            $maker = Maker::where('status', 'approved')->findOrFail($id);
            $grant = $maker->private_details['studio_grant'] ?? [];
            abort_unless(MakerVideo::invited($id) && hash_equals($grant['hash'] ?? '', hash('sha256', $grants[$id]))
                && $maker->memberships()->where('identity_id', $grant['owner'])->where('role', 'owner')->where('active', true)
                    ->whereHas('identity', fn ($q) => $q->where('active', true))->exists(), 403);
        }

        return Cache::lock('maker-live:'.$session, 30)->block(12, function () use ($owner, $session, $title, $ids) {
            $table = DB::table('marketplace_studio_live_shows');
            $row = $table->where('id', $session)->first();
            if ($row) {
                abort_unless($row->player_host !== MakerYouTubeLive::HOST && $row->maker_id == $owner->id
                    && json_decode($row->maker_ids, true) === $ids && in_array($row->state, ['ready', 'live']), 409);
                $input = $this->provider('GET', 'live_inputs/'.$row->input_uid);
            } else {
                $input = $this->provider('POST', 'live_inputs', ['meta' => ['name' => $title, 'studioSession' => $session],
                    'recording' => ['mode' => 'automatic', 'requireSignedURLs' => true, 'allowedOrigins' => [config('marketplace.host')]],
                    'deleteRecordingAfterDays' => 30], ['Idempotency-Key' => 'studio-'.$owner->id.'-'.$session]);
                $uid = $input['uid'] ?? '';
                abort_unless(preg_match('/^[a-f0-9]{32}$/D', $uid), 503);
                try {
                    $host = parse_url($input['playback']['hls'] ?? $input['webRTCPlayback']['url'] ?? '', PHP_URL_HOST);
                    abort_unless(is_string($host) && preg_match('/^customer-[a-z0-9]+\.cloudflarestream\.com$/D', $host) && ($input['recording']['requireSignedURLs'] ?? false), 503);
                    $table->insert(['id' => $session, 'maker_id' => $owner->id, 'maker_ids' => json_encode($ids), 'title' => $title,
                        'input_uid' => $uid, 'player_host' => $host, 'state' => 'ready', 'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                } catch (\Throwable $error) {
                    $this->provider('DELETE', 'live_inputs/'.$uid);
                    throw $error;
                }
            }
            abort_unless(isset($input['rtmps']['url'], $input['rtmps']['streamKey']), 503);

            return ['url' => $input['rtmps']['url'], 'key' => $input['rtmps']['streamKey']];
        });
    }

    public function pulse(int $maker, string $session): bool
    {
        $query = DB::table('marketplace_studio_live_shows')->where('id', $session)->where('maker_id', $maker)->whereIn('state', ['ready', 'live']);
        $row = (clone $query)->firstOrFail();
        abort_if($row->player_host === MakerYouTubeLive::HOST, 409);
        $input = $this->provider('GET', 'live_inputs/'.$row->input_uid);
        $status = $input['status'] ?? null;
        $live = in_array(is_array($status) ? data_get($status, 'current.state') : $status, ['connected', 'reconnected'], true);
        $query->update(['last_seen_at' => now(), 'updated_at' => now(), 'state' => $live ? 'live' : 'ready']);

        return $live;
    }

    public function stop(int $maker, string $session, bool $staleOnly = false): void
    {
        Cache::lock('maker-live:'.$session, 30)->block(10, function () use ($maker, $session, $staleOnly) {
            $query = DB::table('marketplace_studio_live_shows')->where('id', $session)->where('maker_id', $maker);
            $row = (clone $query)->firstOrFail();
            if ($row->state === 'ended' || ($staleOnly && $row->last_seen_at >= now()->subMinutes(5)->toDateTimeString())) {
                return;
            }
            $query->update(['state' => 'closing', 'updated_at' => now()]);
            if ($row->player_host !== MakerYouTubeLive::HOST) {
                $this->provider('DELETE', 'live_inputs/'.$row->input_uid);
            }
            $query->update(['state' => 'ended', 'updated_at' => now()]);
        });
    }

    public function visible(?int $makerId = null)
    {
        return DB::table('marketplace_studio_live_shows')->where('state', 'live')->where('last_seen_at', '>', now()->subSeconds(45))
            ->when($makerId, fn ($q) => $q->whereJsonContains('maker_ids', $makerId))
            ->orderByDesc('created_at')->limit(12)->get(['id', 'maker_ids', 'title', 'input_uid', 'player_host']);
    }

    public function player(string $session): string
    {
        $row = DB::table('marketplace_studio_live_shows')->where('id', $session)->where('state', 'live')
            ->where('last_seen_at', '>', now()->subSeconds(45))->firstOrFail();
        abort_unless(Maker::whereIn('id', json_decode($row->maker_ids, true))->where('status', 'approved')->exists(), 404);
        if ($row->player_host === MakerYouTubeLive::HOST) {
            abort_unless(preg_match('/^[a-zA-Z0-9_-]{11}$/D', $row->input_uid), 404);

            return 'https://'.MakerYouTubeLive::HOST.'/embed/'.$row->input_uid;
        }
        $token = Cache::remember('maker-live-player:'.$session, 45, fn () => $this->provider('POST', $row->input_uid.'/token', ['exp' => now()->addMinutes(15)->timestamp])['token'] ?? '');
        abort_unless($token && preg_match('/^[A-Za-z0-9_.-]+$/D', $token), 503);

        return 'https://'.$row->player_host.'/'.$token.'/iframe';
    }
}
