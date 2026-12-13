<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\MarketCall;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

final class MarketDemoController extends Controller
{
    public function __invoke(): Response
    {
        $date = Carbon::today('America/New_York')->next('Saturday');
        $modes = MarketCall::MODES;
        $vendors = [
            ['name' => 'Far Bank Bakery', 'craft' => 'Bread', 'goods' => 'Rye loaves and brown butter rolls', 'booth' => 'A1', 'paid' => true, 'papers' => true],
            ['name' => 'Spindle & Moss', 'craft' => 'Textiles', 'goods' => 'Handwoven kitchen towels', 'booth' => 'A2', 'paid' => false, 'papers' => true],
            ['name' => 'Tin Roof Apiary', 'craft' => 'Honey', 'goods' => 'Wildflower honey and beeswax tapers', 'booth' => 'A3', 'paid' => true, 'papers' => true],
            ['name' => 'Lake Loom', 'craft' => 'Baskets', 'goods' => 'Willow picnic baskets', 'booth' => 'B10', 'paid' => true, 'papers' => true],
            ['name' => 'Little Rise Bakery', 'craft' => 'Pastries', 'goods' => 'Hand pies and cornbread', 'booth' => 'B11', 'paid' => true, 'papers' => false],
            ['name' => 'Rill & Fern Soap Co.', 'craft' => 'Soap', 'goods' => 'Small-batch bars including Creekside Fir and Morning Oat', 'booth' => 'B12', 'paid' => false, 'papers' => false, 'soap' => true],
        ];
        $applicants = [
            ['name' => 'Hearthline Clay', 'craft' => 'Ceramics', 'goods' => 'Hand-thrown tableware', 'proposal' => 'I’ll bring stoneware mugs and bowls, priced from $24 to $58. I trim each foot ring by hand and can show visitors my carving tools.', 'photo' => 'ceramics'],
            ['name' => 'Rowan Paper Studio', 'craft' => 'Prints', 'goods' => 'Botanical prints and greeting cards', 'proposal' => 'I carve my own linocuts from field sketches. My $6 to $35 prints fit one table. I’d love a shady spot out of direct sun.', 'photo' => 'art-prints'],
        ];

        return response()->view('marketplace.demo.market', compact('date', 'modes', 'vendors', 'applicants'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
