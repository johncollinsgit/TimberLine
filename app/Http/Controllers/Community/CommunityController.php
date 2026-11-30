<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Community\CommunityAccess;
use App\Services\Community\CommunityWebPush;
use App\Services\Soccer\WrenOrganizerConsent;
use Illuminate\Http\Request;

class CommunityController extends Controller
{
    public function __construct(private CommunityAccess $access, private CommunityWebPush $push) {}

    public function index(Request $request)
    {
        $tenant = $this->tenant($request);
        $scope = ['tenant' => $tenant->slug];
        $programs = [];
        foreach ($this->access->programs($tenant, $request->user()) as $program) {
            $programs[] = $program === 'soccer'
                ? ['key' => 'soccer', 'name' => 'Wren Family Soccer', 'rosterUrl' => route('soccer.workspace', ['section' => 'players', ...$scope])]
                : ['key' => 'watershed', 'name' => 'The Watershed', 'rosterUrl' => route('watershed.workspace', $scope).'#class-rosters'];
        }
        $pushConfig = [
            'publicKey' => $this->push->publicKey(),
            'statusUrl' => route('community.push.status', $scope),
            'subscribeUrl' => route('community.push.subscribe', $scope),
            'unsubscribeUrl' => route('community.push.unsubscribe', $scope),
        ];

        $organizerTextUrl = app(WrenOrganizerConsent::class)->eligible($tenant, $request->user()) ? route('community.organizer-texts.show', $scope) : null;

        return response()->view('community.home', compact('programs', 'pushConfig', 'organizerTextUrl'))->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:4096']]);

        return response()->json(['subscribed' => $this->push->registered($tenant, $request->user(), $data['endpoint'])])->header('Cache-Control', 'private, no-store');
    }

    public function subscribe(Request $request)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:4096'],
            'keys.p256dh' => ['required', 'string', 'max:128'],
            'keys.auth' => ['required', 'string', 'max:64'],
            'contentEncoding' => ['sometimes', 'string', 'in:aes128gcm,aesgcm'],
        ]);
        $this->push->register($tenant, $request->user(), $data);

        return response()->json(['subscribed' => true]);
    }

    public function unsubscribe(Request $request)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:4096']]);
        $this->push->deactivate($tenant, $request->user(), $data['endpoint']);

        return response()->json(['subscribed' => false]);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant && $tenant->slug === config('soccer.tenant_slug'), 404);
        abort_unless($this->access->allows($tenant, $request->user(), 'soccer'), 403);

        return $tenant;
    }
}
