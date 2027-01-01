<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\ApplicationTracker;
use App\Services\Marketplace\MakerDirectoryRatings;
use App\Services\Marketplace\MakerEventDirectory;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class MakerEventDirectoryController
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow, noarchive',
    ];

    public function __construct(
        private MarketplaceAccess $access,
        private MakerPlus $plus,
        private MakerPlusAccess $entitlement,
        private MakerEventDirectory $directory,
        private MakerDirectoryRatings $ratings,
    ) {}

    private function owner(Request $request, int $id, bool $write = false): array
    {
        $member = $this->access->identity($request);
        abort_unless($member && ! $request->attributes->has('studio_maker'), 403);
        $maker = $this->plus->workspaceShops($member)->when($write, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        abort_unless(MakerEventDirectory::inBeta($maker), 404);
        if ($write) {
            abort_unless($maker->memberships()->where('identity_id', $member->id)->where('active', true)
                ->where('role', 'owner')->lockForUpdate()->first() && $this->entitlement->planningActive($maker), 403);
        }

        return [$maker, $member];
    }

    public function index(Request $request, int $id, ApplicationTracker $tracker): Response|RedirectResponse
    {
        [$maker, $member] = $this->owner($request, $id);
        if (! $this->entitlement->planningActive($maker)) {
            return to_route('marketplace.public.plus.workspace', $id)->withHeaders(self::HEADERS);
        }
        $applications = config('marketplace.applications') ? $tracker->dates($maker, $member->id) : [];
        $shows = $this->directory->entries($maker, $member, $applications);
        $datesFor = function (string $key) use ($maker, $member, $shows): array {
            $saved = $maker->private_details[$key][$member->id] ?? [];

            return $shows->map(fn ($show, $id) => array_values(array_intersect(
                array_column($show['dates'], 'start'), $saved[$id] ?? []
            )))->filter()->all();
        };

        return response()->view('marketplace.plus.directory', [
            'maker' => $maker, 'shows' => $shows, 'favorites' => $datesFor('event_directory'),
            'going' => $datesFor('event_directory_going'),
            'ratings' => $this->ratings->summaries($member, $maker, $shows),
            'bands' => MakerDirectoryRatings::GROSS,
            'today' => now(MakerEventDirectory::ZONE)->toDateString(),
        ], 200, self::HEADERS);
    }

    public function rate(Request $request, int $id, string $show): JsonResponse|RedirectResponse
    {
        $result = DB::transaction(function () use ($request, $id, $show) {
            [$maker, $member] = $this->owner($request, $id, true);
            abort_unless($maker->status === 'approved', 403);
            $shows = $this->directory->entries($maker, $member, [], false)->only($show);
            abort_if($shows->isEmpty(), 404);
            $remove = $request->input('intent') === 'remove';
            if (! $remove) {
                $request->validate([
                    'attended' => 'accepted',
                    'rating' => ['nullable', 'required_without:gross', 'integer', 'between:0,5'],
                    'gross' => ['nullable', 'required_without:rating', 'string', Rule::in(array_keys(MakerDirectoryRatings::GROSS))],
                ]);
            }
            $this->ratings->save($maker, $member, $show,
                ! $remove && $request->filled('rating') ? $request->integer('rating') : null,
                $remove ? null : $request->input('gross'));

            return $this->ratings->summaries($member, $maker, $shows)[$show] ?? [];
        }, 3);

        return $request->expectsJson()
            ? response()->json(['rating' => $result], 200, self::HEADERS)
            : to_route('marketplace.public.plus.directory', $id)->withHeaders(self::HEADERS);
    }

    public function favorite(Request $request, int $id, string $show): JsonResponse|RedirectResponse
    {
        $saved = DB::transaction(function () use ($request, $id, $show) {
            [$maker, $member] = $this->owner($request, $id, true);
            $request->validate([
                'saved' => 'required|boolean', 'day' => 'required|date_format:Y-m-d',
                'list' => 'sometimes|in:saved,going',
            ]);
            $going = $request->input('list') === 'going';
            $key = $going ? 'event_directory_going' : 'event_directory';
            $day = $request->input('day');
            if ($going && $request->boolean('saved')) {
                $entry = $this->directory->entries($maker, $member, [], false)->get($show);
                $date = collect($entry['dates'] ?? [])->firstWhere('start', $day);
                abort_unless($date && ! $date['estimate'] && $date['end'] >= now(MakerEventDirectory::ZONE)->toDateString(), 404);
            } else {
                abort_unless($this->directory->contains($maker, $show, $day), 404);
            }
            $details = $maker->private_details ?? [];
            $days = $details[$key][$member->id][$show] ?? [];
            $days = array_values(array_diff($days, [$day]));
            if ($request->boolean('saved')) {
                $days[] = $day;
            }
            if ($days) {
                $details[$key][$member->id][$show] = $days;
            } else {
                unset($details[$key][$member->id][$show]);
            }
            $maker->update(['private_details' => $details]);

            return $request->boolean('saved');
        }, 3);

        return $request->expectsJson()
            ? response()->json(compact('saved'), 200, self::HEADERS)
            : to_route('marketplace.public.plus.directory', $id)->withHeaders(self::HEADERS);
    }
}
