<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MakerLiveStream;
use App\Services\Marketplace\MakerYouTubeLive;
use Illuminate\Http\Request;

class MakerLiveController extends Controller
{
    public function start(Request $request, int $id, string $session, MakerLiveStream $stream)
    {
        $data = $request->validate(['title' => 'required|string|max:160', 'grants' => 'required|array|min:1|max:20',
            'grants.*' => ['required', 'regex:/^[a-f0-9]{64}$/D']]);

        return response()->json($stream->start($request->attributes->get('studio_maker'), $session, $data['title'], $data['grants']));
    }

    public function youtube(Request $request, int $id, string $session, MakerYouTubeLive $youtube)
    {
        $data = $request->validate(['video' => ['required', 'regex:/^[a-zA-Z0-9_-]{11}$/D']]);

        return response()->json(['live' => $youtube->sync($request->attributes->get('studio_maker'), $session, $data['video'])]);
    }

    public function pulse(int $id, string $session, MakerLiveStream $stream)
    {
        return response()->json(['live' => $stream->pulse($id, $session)]);
    }

    public function stop(int $id, string $session, MakerLiveStream $stream)
    {
        $stream->stop($id, $session);

        return response()->json(['ended' => true]);
    }

    public function player(string $session, MakerLiveStream $stream)
    {
        return redirect()->away($stream->player($session))->header('Cache-Control', 'no-store');
    }
}
