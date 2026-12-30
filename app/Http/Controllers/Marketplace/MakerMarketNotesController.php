<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Market;
use App\Services\Marketplace\MakerMarketNotes;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class MakerMarketNotesController
{
    public function __construct(
        private MarketplaceAccess $access,
        private MakerPlus $plus,
        private MakerMarketNotes $notes,
        private MarketNotices $notices,
    ) {}

    private function owner(Request $request, int $id, bool $writing = false, bool $library = false): array
    {
        $member = $this->access->identity($request);
        abort_unless($member && ! $request->attributes->has('studio_maker'), 403);
        $shops = $library ? $this->plus->workspaceShops($member) : $this->plus->ownedShops($member);
        $shop = $shops->when($writing, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        if ($writing) {
            abort_unless($shop->memberships()->where('identity_id', $member->id)
                ->where('role', 'owner')->where('active', true)->lockForUpdate()->first(), 403);
        }

        return [$shop, $member];
    }

    private function page(string $template, array $data): Response
    {
        return response()->view('marketplace.plus.'.$template, $data)
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function index(Request $request, int $id, MakerPlusAccess $access): Response|RedirectResponse
    {
        [$maker, $member] = $this->owner($request, $id, library: true);
        if (! $access->planningActive($maker)) {
            return to_route('marketplace.public.plus.workspace', $id)->header('Cache-Control', 'private, no-store');
        }

        $event = null;
        $entries = $this->notes->library($member);
        if ($request->has('event')) {
            abort_unless(is_string($request->query('event')) && ctype_digit($request->query('event')), 404);
            $event = Market::where('status', 'published')->whereNull('superseded_by_market_id')
                ->where('ends_at', '>', now())->findOrFail($request->integer('event'));
            abort_if($this->notices->cancelled($event), 404);
            $group = $this->notes->links($member, collect([$event]), true)[$event->id] ?? null;
            abort_unless($group, 404);
            $entries = $entries->whereStrict('group', $group)->values();
        }

        return $this->page($event && $request->ajax() ? 'notes-detail' : 'notes',
            compact('maker', 'event', 'entries') + ['hasPast' => $maker->status === 'approved' && $this->notes->past($maker, $member)->exists()]);
    }

    public function mine(Request $request, int $id): Response
    {
        [$maker, $member] = $this->owner($request, $id);

        return $this->page('notes-mine', [
            'maker' => $maker, 'dates' => $this->notes->contributions($maker, $member),
            'options' => MakerMarketNotes::OPTIONS,
        ]);
    }

    public function save(Request $request, int $id, int $market): RedirectResponse
    {
        $removed = $request->isMethod('delete');
        DB::transaction(function () use ($request, $id, $market, $removed) {
            $date = Market::lockForUpdate()->findOrFail($market);
            [$maker, $member] = $this->owner($request, $id, true);
            $key = ['market_id' => $market, 'maker_id' => $id];
            $current = DB::table('maker_market_notes')->where($key)->lockForUpdate()->first();
            if ($removed) {
                DB::table('maker_market_notes')->where($key)->delete();

                return;
            }
            abort_unless($this->notes->past($maker, $member)->whereKey($market)->exists() && ! $this->notices->cancelled($date), 403);
            $choices = MakerMarketNotes::OPTIONS;
            $data = $request->validate([
                'attended' => ['accepted'],
                'edition' => ['required', 'string', 'size:64'],
                'tips' => ['required', 'array', 'min:1', 'max:3'],
                'tips.*' => ['string', 'distinct:strict', Rule::in(array_keys(array_merge(...array_values($choices))))],
            ], ['attended.accepted' => 'Confirm you sold at this market.', 'tips.required' => 'Pick at least one detail.']);
            abort_unless(hash_equals($this->notes->edition($date), $data['edition']), 409, 'The event changed. Please refresh.');
            $tips = array_values($data['tips']);
            foreach ($choices as $group) {
                abort_if(count(array_intersect($tips, array_keys($group))) > 1, 422, 'Select one detail per topic.');
            }
            DB::table('maker_market_notes')->updateOrInsert($key, [
                'identity_id' => $member->id, 'edition' => $data['edition'], 'choices' => json_encode($tips, JSON_THROW_ON_ERROR),
                'created_at' => $current?->created_at ?? now(), 'updated_at' => now(),
            ]);
        }, 3);

        return to_route('marketplace.public.plus.notes.mine', $id)->withFragment('date-'.$market)
            ->with('status', $removed ? 'Note removed.' : 'Note shared with Maker Plus.');
    }
}
