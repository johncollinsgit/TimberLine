<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\TravelersRest;
use App\Services\Marketplace\TravelersRestManagers;
use App\Services\Marketplace\TravelersRestRoster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TravelersRestRosterController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private TravelersRestManagers $managers) {}

    public function access(Request $request)
    {
        abort_unless($this->access->canConfirmOrganizer($request->user()), 403);
        $data = $request->validate(['assignment' => 'required|integer|min:1', 'enabled' => 'required|boolean']);
        $this->managers->grant($data['assignment'], $request->boolean('enabled'), $request->user()->id);

        return redirect()->route('marketplace.operator.tr.roster')->with('status', 'Directory access updated.');
    }

    public function index(Request $request, TravelersRestRoster $roster)
    {
        $operator = $request->routeIs('marketplace.operator.tr.roster');
        $member = $operator ? null : $this->access->identity($request);
        $userId = $operator ? $request->user()?->id : null;
        abort_unless($operator ? $this->access->canConfirmOrganizer($request->user()) : $this->managers->allowed($member), 403);
        if ($request->isMethod('post')) {
            DB::transaction(function () use ($request, $member, $userId, $roster) {
                abort_unless($userId || $this->managers->allowed($member, true), 403);
                $roster->save($request->all(), $member?->id, $userId);
            }, 3);

            return redirect()->to($request->url())->with('status', match ($request->input('action')) {
                'remove' => 'Removed from TR. You can restore this listing under Removed.',
                'restore' => 'Maker restored to TR.',
                'edit' => 'Directory listing updated.',
                'add' => 'Maker added to the TR directory.',
            });
        }
        $entries = Operation::where('kind', TravelersRest::ENTRY)->whereIn('status', ['listed', 'removed'])->get();
        $all = Maker::whereIn('id', $entries->pluck('subject_id'))->whereIn('status', ['approved', 'unclaimed', 'pending'])
            ->withExists('memberships')->get()->keyBy('id');
        $pending = Operation::where('kind', TravelersRest::CLAIM)->where('status', 'requested')->pluck('subject_id');
        $rows = $entries->map(function ($entry) use ($all, $pending) {
            $maker = $all->get($entry->subject_id);
            if (! $maker) {
                return null;
            }

            return [...$entry->payload, 'name' => $maker->name, 'id' => $maker->id, 'removed' => $entry->status === 'removed',
                'contactSaved' => filled($maker->private_details['directory_invitation_email'] ?? null),
                'canContact' => $maker->status === 'unclaimed' && ! $maker->tenant_id && ! $maker->connected_by && ! $maker->memberships_exists && ! $pending->contains($maker->id),
                'canRename' => $maker->status === 'unclaimed' && ! $maker->tenant_id && ! $maker->connected_by
                    && ! $maker->memberships_exists && str_starts_with($maker->slug, 'tr-') && ! $pending->contains($maker->id)];
        })->filter()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $available = Maker::where('status', 'approved')->whereNotIn('id', $entries->pluck('subject_id'))->orderBy('name')->get(['id', 'name']);
        $managers = $operator ? $this->managers->choices() : collect();

        return response()->view('marketplace.tr.roster', compact('operator', 'rows', 'available', 'managers'))
            ->header('Cache-Control', 'private, no-store');
    }
}
