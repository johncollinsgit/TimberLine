<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

final class SoapDemoController extends Controller
{
    public function __invoke(): Response
    {
        // This sample never creates a public maker, catalog, event or order.
        $bars = [
            'fir' => [
                'name' => 'Creekside Fir', 'price' => 10, 'notes' => 'Fir needle & cedar',
                'story' => 'The bar that started it all. I wanted to bring home the smell of wet cedar on the footbridge behind my studio.',
                'finish' => 'Pine green with a ribbon of white clay', 'extras' => 'French green clay, kaolin, fir and cedar oils',
                'colors' => ['#dce2d4', '#738574', '#3c6254', '#20483a', '#e9e8d9'], 'angle' => -11,
            ],
            'rose' => [
                'name' => 'Wild Rose', 'price' => 12, 'notes' => 'Rose geranium & pink clay',
                'story' => 'I pour two shades of pink clay side by side and draw a single loop through the mold. Cut the loaf and each slice has its own little rose.',
                'finish' => 'Rose clay swirl with a hand-cut edge', 'extras' => 'Pink clay, kaolin and rose geranium oil',
                'colors' => ['#f3dcd0', '#e7a693', '#c66c57', '#903e34', '#fbe1d1'], 'angle' => 10,
            ],
            'oat' => [
                'name' => 'Morning Oat', 'price' => 9, 'notes' => 'Oats & honey · Unscented',
                'story' => 'This one gets the first pour of the day, before I open the scent oils. Finely ground oats give the bar its golden flecks.',
                'finish' => 'Warm cream with finely milled oats', 'extras' => 'Ground oats and honey. No added fragrance',
                'colors' => ['#f3e4c6', '#eec888', '#d3984a', '#805328', '#fff2d2'], 'angle' => -7,
            ],
            'dusk' => [
                'name' => 'Lavender Dusk', 'price' => 11, 'notes' => 'Lavender & bergamot',
                'story' => 'On late summer evenings the ridges turn blue one by one. I tip the mold between pours to get the same broken lines in this bar.',
                'finish' => 'Indigo and lavender layers', 'extras' => 'Indigo, purple clay, lavender and bergamot oils',
                'colors' => ['#e1dfe8', '#a5a2c1', '#6f7397', '#3e436b', '#f3edf0'], 'angle' => 13,
            ],
        ];
        $saturday = Carbon::today('America/New_York')->next('Saturday');
        $markets = [
            ['name' => 'Fern Hollow Market', 'date' => $saturday, 'hours' => '9 am – 1 pm', 'booth' => 'B12', 'spot' => 'Under the sycamore, beside the bread stand'],
            ['name' => 'Millpond Makers Fair', 'date' => $saturday->copy()->addWeek(), 'hours' => '10 am – 3 pm', 'booth' => 'A4', 'spot' => 'First green tent inside the east gate'],
        ];

        return response()->view('marketplace.demo.soap', compact('bars', 'markets'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
