<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TravelersRestDemoController extends Controller
{
    // A shared demo code can only reveal the sample. It never authenticates an organizer.
    private const DEMO_HASH = '$2y$12$D7Iz/XbxYHeIn5su4TyTf.cRsgeNcjNTO9hKjr2MccGXPKjyGRfqy';

    private const SESSION = 'trfm_preview';

    public function show(Request $request)
    {
        $session = $request->session()->get(self::SESSION);
        $unlocked = ($session['until'] ?? 0) > now()->timestamp;
        $data = [];
        if ($unlocked) {
            $data = json_decode(file_get_contents(resource_path('data/marketplace/trfm.json')), true, 512, JSON_THROW_ON_ERROR);
            $data['sampleKey'] = $session['key'];
            $data['applications'] = [
                ['name' => 'Little Birch Press', 'category' => 'Letterpress', 'story' => 'Hand-printed holiday cards and wrapping paper. One table under the pavilion.'],
                ['name' => 'Sparrow Ridge Bakery', 'category' => 'Baked goods', 'story' => 'Sourdough loaves and ginger snaps. We bring our own white tent and weights.'],
                ['name' => 'Juniper Creek Wool', 'category' => 'Fiber arts', 'story' => 'Hand-dyed wool, knit hats and a spinning wheel demonstration. No power needed.'],
            ];
            foreach ($data['applications'] as $applicant) {
                $data['vendors'][] = ['name' => $applicant['name'], 'category' => $applicant['category'], 'booth' => ''];
            }
        }

        return response()->view('marketplace.trfm.index', ['unlocked' => $unlocked, ...$data])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function unlock(Request $request)
    {
        $password = $request->input('password');
        if (! is_string($password) || strlen($password) > 72 || ! password_verify($password, self::DEMO_HASH)) {
            return to_route('marketplace.public.trfm.show')->withErrors(['password' => 'That password didn’t match. Try again.']);
        }

        $request->session()->regenerate();
        $request->session()->put(self::SESSION, ['until' => now()->addHours(8)->timestamp, 'key' => Str::random(20)]);

        return to_route('marketplace.public.trfm.show');
    }

    public function lock(Request $request)
    {
        $request->session()->forget(self::SESSION);

        return to_route('marketplace.public.trfm.show');
    }
}
