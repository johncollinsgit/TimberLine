<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\OpeningAnnouncement;
use Illuminate\Http\Request;

final class OpeningController extends Controller
{
    public function show(OpeningAnnouncement $opening)
    {
        return $opening->visible() && ! session('marketplace_identity') && ! auth()->check()
            ? view('marketplace.opening')
            : redirect()->route('marketplace.public.home');
    }

    public function signup(Request $request, OpeningAnnouncement $opening)
    {
        abort_if($request->session()->has('marketplace_identity') || auth()->check(), 403);
        $data = $request->validate(['email' => ['required', 'string', 'max:254', 'email:rfc']]);
        $saved = $opening->subscribe($data['email']);
        $message = $saved ? 'You’re on the list. We’ll email you when the market opens.' : 'The January signup has closed.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $saved ? 200 : 410);
        }

        return redirect()->route('marketplace.public.home')->with('status', $message);
    }

    public function update(Request $request, OpeningAnnouncement $opening)
    {
        $data = $request->validate([
            'mode' => 'required|in:early,live', 'opening_revision' => 'required|integer|min:0',
        ]);
        $opening->change($data['mode'], (int) $data['opening_revision'], $request->user()->id);

        return redirect()->route('marketplace.operator.launch')->withFragment('announcement')
            ->with('status', $data['mode'] === 'live' ? 'Announcement removed. Checkout is unchanged.' : 'Early access restored.');
    }
}
