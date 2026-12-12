<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MarketplaceAccess;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MakerBoothKitController
{
    public function __invoke(Request $request, int $id, int $market, MarketplaceAccess $access, MakerPlus $plus): Response
    {
        $member = $access->identity($request);
        abort_unless($member, 403);
        $maker = $plus->ownedShops($member)->findOrFail($id);
        abort_unless(DB::table('maker_plus_trials')->where('maker_id', $maker->id)
            ->where('started_at', '<=', now())->where('ends_at', '>', now())->exists(), 403);
        $event = $plus->appearances()->where('maker.id', $maker->id)->where('event.id', $market)->first();
        abort_unless($event, 404);

        // The print stays useful after market day. No private links, membership or tracking in the code.
        $shopUrl = 'https://'.config('marketplace.host').route('marketplace.public.maker', $maker->slug, false);
        $writer = new Writer(new ImageRenderer(new RendererStyle(720, 4), new SvgImageBackEnd));
        $qr = 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($shopUrl, ecLevel: ErrorCorrectionLevel::M()));

        $start = Carbon::parse($event->starts_at)->timezone($event->timezone);
        $end = Carbon::parse($event->ends_at)->timezone($event->timezone);
        $date = $start->format('D, M j, Y');
        $time = $start->format('g:i a').' – '.$end->format('g:i a T');
        if (! $start->isSameDay($end)) {
            $date .= ' – '.$end->format('D, M j, Y');
            $time = 'Starts at '.$start->format('g:i a T');
        }
        $booth = trim((string) $event->booth);
        if ($booth !== '' && ! preg_match('/^booth\b/i', $booth)) {
            $booth = 'Booth '.$booth;
        }
        $caption = implode("\n", array_filter([
            "Come see {$maker->name} at {$event->name}!", "$date · $time", $event->address, $booth, $shopUrl,
        ]));

        return response()->view('marketplace.plus.booth-kit', compact('maker', 'event', 'shopUrl', 'qr', 'date', 'time', 'booth', 'caption'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
