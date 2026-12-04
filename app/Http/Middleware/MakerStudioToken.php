<?php

namespace App\Http\Middleware;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use Closure;
use Illuminate\Http\Request;

class MakerStudioToken
{
    public function handle(Request $request, Closure $next)
    {
        $id = (int) $request->route('id');
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token), 401);

        $maker = Maker::where('status', 'approved')->findOrFail($id);
        $grant = $maker->private_details['studio_grant'] ?? [];
        abort_unless(hash_equals($grant['hash'] ?? '', hash('sha256', $token)), 401);
        $identity = Identity::where('active', true)->find($grant['owner'] ?? 0);
        abort_unless($identity && $maker->memberships()->where('identity_id', $identity->id)
            ->where('active', true)->where('role', 'owner')->exists() && MakerVideo::invited($id), 403);
        $request->attributes->set('studio_maker', $maker);

        return $next($request);
    }
}
