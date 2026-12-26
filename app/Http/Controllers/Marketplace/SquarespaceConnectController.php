<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\SquarespaceStore;
use App\Models\Marketplace\SquarespaceVariant;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\SquarespaceConnection;
use App\Services\Marketplace\SquarespaceStock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SquarespaceConnectController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private SquarespaceConnection $connection) {}

    private function owner(Request $request, int $id, bool $lock = false): int
    {
        $identity = $this->access->identity($request);
        abort_unless($identity && ! $request->attributes->has('studio_maker'), 403);
        $maker = Maker::whereIn('status', ['pending', 'approved'])->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
        abort_unless($maker && $maker->memberships()->where('identity_id', $identity->id)->where('role', 'owner')
            ->where('active', true)->when($lock, fn ($query) => $query->lockForUpdate())->first(), 403);

        return $identity->id;
    }

    public function connect(Request $request, int $id): RedirectResponse
    {
        return $this->connection->start($request, $id, $this->owner($request, $id));
    }

    public function callback(Request $request): RedirectResponse
    {
        $attempt = $request->session()->get(SquarespaceConnection::SESSION);
        $state = $request->query('state');
        $code = $request->query('code');
        $error = $request->query('error');
        // Never retain an authorization code in the session's previous URL.
        $request->query->replace([]);
        $request->server->set('QUERY_STRING', '');
        abort_unless($attempt && $attempt['until'] > now()->timestamp
            && hash_equals($attempt['session'], hash('sha256', $request->session()->getId())), 403);
        // Squarespace omits state when a maker declines access. A denial can only cancel this attempt.
        $denied = $error === 'access_denied' && $code === null;
        abort_unless(($denied || (is_string($state) && hash_equals($attempt['state'], hash('sha256', $state))))
            && Cache::add('mm-squarespace-used:'.$attempt['state'], true, now()->addMinutes(10)), 403);
        $request->session()->forget(SquarespaceConnection::SESSION);
        $id = $attempt['maker'];
        abort_unless($this->connection->ready() && $attempt['owner'] === $this->owner($request, $id), 403);
        $back = redirect()->route('marketplace.public.bring', $id)->header('Referrer-Policy', 'no-referrer');
        if ($denied) {
            return $back->with('status', 'Squarespace connection canceled.');
        }
        if ($error !== null || ! is_string($code) || blank($code) || strlen($code) > 2048) {
            return $back->withErrors(['squarespace' => 'Start the Squarespace connection again.']);
        }
        try {
            $grant = $this->connection->exchange($code);
        } catch (HttpExceptionInterface) {
            return $back->withErrors(['squarespace' => 'We couldn’t verify your Squarespace site. Please reconnect it.']);
        }

        try {
            $saved = DB::transaction(function () use ($request, $id, $attempt, $grant) {
                abort_unless($attempt['owner'] === $this->owner($request, $id, true), 403);
                $store = SquarespaceStore::where('maker_id', $id)->lockForUpdate()->first();
                if (($store?->revision ?? 0) !== $attempt['revision'] || ($store && $store->website_id !== $grant['website_id'])) {
                    return false;
                }
                $store ??= new SquarespaceStore(['maker_id' => $id]);
                $store->fill([...$grant, 'status' => 'connected', 'revision' => $attempt['revision'] + 1])->save();
                SquarespaceVariant::where('store_id', $store->id)->update(['confirmed_at' => null]);
                Audit::create(['identity_id' => $attempt['owner'], 'subject_id' => $id, 'action' => 'squarespace.connected',
                    'details' => ['store' => $store->id, 'revision' => $store->revision]]);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            // Another maker may have claimed this same website, even in a concurrent callback.
            $saved = false;
        }
        if (! $saved) {
            return $back->withErrors(['squarespace' => 'This site can’t be linked here. Reconnect the original site for this shop.']);
        }

        return redirect()->route('marketplace.public.maker.squarespace.catalog', $id)
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function disconnect(Request $request, int $id): RedirectResponse
    {
        $disconnected = DB::transaction(function () use ($request, $id) {
            $owner = $this->owner($request, $id, true);
            $store = SquarespaceStore::where('maker_id', $id)->lockForUpdate()->firstOrFail();
            abort_unless($store->revision === filter_var($request->input('revision'), FILTER_VALIDATE_INT), 409, 'Refresh this shop and try again.');
            if (app(SquarespaceStock::class)->hasPending($store)) {
                return false;
            }
            $store->clearGrant('disconnected');
            SquarespaceVariant::where('store_id', $store->id)->update(['confirmed_at' => null]);
            Audit::create(['identity_id' => $owner, 'subject_id' => $id, 'action' => 'squarespace.disconnected',
                'details' => ['store' => $store->id, 'revision' => $store->revision]]);

            return true;
        });
        $back = redirect()->route('marketplace.public.bring', $id);
        if (! $disconnected) {
            return $back->withErrors(['squarespace' => 'Wait for open stock holds and inventory updates to finish before disconnecting.']);
        }
        $request->session()->forget(SquarespaceConnection::SESSION);

        return $back->with('status', 'Squarespace disconnected. You can also revoke access in Squarespace.');
    }
}
