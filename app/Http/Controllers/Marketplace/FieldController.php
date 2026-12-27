<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MakerPromise;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberHome;
use App\Services\Marketplace\OrganizerInvites;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;

class FieldController extends Controller
{
    public function invite(Request $request)
    {
        $market = $request->filled('market') ? $this->events()->findOrFail($request->integer('market')) : null;
        $url = route('marketplace.public.join.path', array_filter(['path' => 'maker', 'via' => 'invite', 'event' => $market?->id]));

        return $this->card($url, $market?->name, false);
    }

    public function organizerCard()
    {
        return $this->card(route('marketplace.public.join.path', ['path' => 'organizer', 'via' => OrganizerInvites::LINK['via']]), null, false, true);
    }

    public function organizerApp(Request $request, MarketplaceAccess $access)
    {
        if (! $access->canUseOrganizerApp($request)) {
            return $request->session()->has('marketplace_identity')
                ? redirect()->route('marketplace.public.organizer.setup')
                : redirect()->route('marketplace.public.account', ['role' => 'market']);
        }

        return view('marketplace.get-app', ['organizerApp' => true]);
    }

    public function organizerManifest(Request $request, MarketplaceAccess $access)
    {
        abort_unless($access->canUseOrganizerApp($request), 403);

        return response()->file(resource_path('data/marketplace-organizer.webmanifest'), [
            'Content-Type' => 'application/manifest+json',
        ]);
    }

    public function markets()
    {
        return response()->json($this->events()->orderBy('starts_at')->limit(150)->get()->map(fn (Market $event) => [
            'id' => $event->id, 'label' => $event->name.' · '.$event->dateLabel(),
        ]));
    }

    private function events()
    {
        return Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>=', now());
    }

    public function booth(int $id)
    {
        $maker = Maker::where('status', 'approved')->findOrFail($id);

        return $this->card(route('marketplace.public.maker', $maker->slug), $maker->name, true);
    }

    private function card(string $url, ?string $label, bool $booth, bool $organizer = false)
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(880, 4), new SvgImageBackEnd));
        $image = 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($url));
        $memberHome = MemberHome::current();

        return response()->view('marketplace.invite', compact('image', 'label', 'url', 'booth', 'organizer', 'memberHome'))
            ->header('X-Marketplace-Card', $booth || $label || $memberHome ? 'personalized' : 'public');
    }

    public function worker()
    {
        $brand = \App\Services\Marketplace\MarketplaceBrand::basket() ? 'true' : 'false';
        $tent = \App\Services\Marketplace\MarketplaceBrand::tent() ? 'true' : 'false';

        return response("self.basketBrand = {$brand};\nself.tentBrand = {$tent};\n".file_get_contents(resource_path('js/marketplace-worker.js')), 200, [
            'Content-Type' => 'application/javascript',
            'Cache-Control' => 'no-cache',
        ]);
    }

    public function promise(Request $request, int $id, MarketplaceAccess $access, MakerPromise $promise)
    {
        $maker = $access->maker($request, $id);
        $request->validate(['maker_promise' => 'required|accepted']);
        $promise->sign($access->identity($request), $maker);

        return back()->with('status', 'Thank you for supporting this community.');
    }
}
