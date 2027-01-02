<?php

namespace App\Services\Team\Operations;

use App\Models\TeamProviderConnection;
use App\Models\TeamSourceSnapshot;
use Illuminate\Support\Str;

/**
 * One encrypted manifest per connection. All mutations run under the provider
 * row lock in the same transaction as the scan checkpoint or final approval.
 * Only pages in the new namespace are eligible for automatic removal.
 */
final class AsanaPageHistory
{
    public const PAGES = 'asana:records:pages:v2';

    public const MANIFEST = 'asana:records:manifest:v2';

    public function canResume(TeamProviderConnection $connection, array $scan): bool
    {
        $pending = $this->manifest($connection)->payload['pending'] ?? [];

        return $pending && $pending['generation'] === $connection->generation && $pending['run_id'] === $scan['run_id'];
    }

    public function checkpoint(TeamProviderConnection $connection, string $run, string $page, bool $first): void
    {
        $manifest = $this->manifest($connection);
        $state = $manifest->payload ?? ['complete' => []];
        $abandoned = $first ? ($state['pending']['pages'] ?? []) : [];
        if ($first) {
            $state['pending'] = ['run_id' => $run, 'generation' => $connection->generation, 'pages' => []];
        }
        abort_unless(($state['pending']['run_id'] ?? null) === $run
            && $state['pending']['generation'] === $connection->generation, 409);
        $state['pending']['pages'][] = $page;
        $this->save($manifest, $state);

        // An expired cursor can force repeated restarts without a successful finish.
        // Only discard pages exclusive to the checkpoint that this transaction replaces.
        if ($abandoned) {
            $retained = collect($state['complete'])->pluck('pages')->flatten()->push($page);
            $this->discard($connection, collect($abandoned)->diff($retained));
        }
    }

    public function complete(TeamProviderConnection $connection, string $run): void
    {
        $manifest = $this->manifest($connection);
        $state = $manifest->payload;
        $pending = $state['pending'] ?? null;
        abort_unless($pending && $pending['run_id'] === $run && $pending['generation'] === $connection->generation
            && ! empty($pending['pages']), 409);

        $pending['finished_at'] = now()->toIso8601String();
        $complete = array_slice([$pending, ...$state['complete']], 0, 2);
        $keep = collect($complete)->pluck('pages')->flatten()->unique();
        $pages = TeamSourceSnapshot::where(['tenant_id' => $connection->tenant_id, 'connection_id' => $connection->id,
            'resource_key' => hash('sha256', self::PAGES)]);
        $stored = (clone $pages)->pluck('id');
        abort_unless($keep->diff($stored)->isEmpty(), 409, 'A required Asana page is missing.');
        $this->save($manifest, ['complete' => $complete]);

        // Never delete by age, provider, tenant or connection alone. A page can
        // belong to both complete scans even if it was first saved months ago.
        $this->discard($connection, $stored->diff($keep));
    }

    private function discard(TeamProviderConnection $connection, \Illuminate\Support\Collection $obsolete): void
    {
        foreach ($obsolete->chunk(200) as $ids) {
            TeamSourceSnapshot::where(['tenant_id' => $connection->tenant_id, 'connection_id' => $connection->id,
                'resource_key' => hash('sha256', self::PAGES)])->whereIn('id', $ids)->delete();
        }
    }

    private function manifest(TeamProviderConnection $connection): TeamSourceSnapshot
    {
        abort_unless($connection->provider === 'asana', 409);
        $scope = ['tenant_id' => $connection->tenant_id, 'connection_id' => $connection->id,
            'resource_key' => hash('sha256', self::MANIFEST)];
        $manifest = TeamSourceSnapshot::firstOrNew($scope, ['id' => (string) Str::uuid()]);
        if ($manifest->exists) {
            abort_unless(hash_equals($manifest->checksum, hash('sha256', json_encode($manifest->payload, JSON_THROW_ON_ERROR))), 409);
        }

        return $manifest;
    }

    private function save(TeamSourceSnapshot $manifest, array $state): void
    {
        $manifest->fill(['payload' => $state, 'checksum' => hash('sha256', json_encode($state, JSON_THROW_ON_ERROR)),
            'observed_at' => now()])->saveOrFail();
    }
}
