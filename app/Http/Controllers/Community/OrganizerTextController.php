<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Soccer\WrenOrganizerConsent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrganizerTextController extends Controller
{
    public function __construct(private WrenOrganizerConsent $consent) {}

    public function example()
    {
        return view('community.organizer-texts', ['preview' => true, 'active' => false, 'blocked' => false]);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant && $tenant->slug === config('soccer.tenant_slug'), 404);
        abort_unless($this->consent->eligible($tenant, $request->user()), 403);

        return $tenant;
    }

    public function show(Request $request)
    {
        $tenant = $this->tenant($request);
        $phone = $this->consent->configuredPhone($tenant->id);

        return response()->view('community.organizer-texts', [
            'preview' => false, 'active' => $this->consent->activeRevision($tenant->id, $phone) !== null,
            'blocked' => $this->consent->blocked($tenant->id, $phone), 'scope' => ['tenant' => $tenant->slug],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function subscribe(Request $request)
    {
        $tenant = $this->tenant($request);
        $validator = Validator::make($request->only('mobile', 'consent', 'version'), [
            'mobile' => ['required', 'string', 'max:32', 'regex:/^[+()0-9 .-]+$/D'],
            'consent' => ['required', 'accepted'], 'version' => ['required', Rule::in([WrenOrganizerConsent::VERSION])],
        ], [
            'consent.*' => 'Check the consent box to opt in.',
            'version.*' => 'Review the current consent statement and try again.',
            'mobile.*' => 'Enter your organizer mobile number, including the area code.',
        ]);
        $redirect = redirect()->route('community.organizer-texts.show', ['tenant' => $tenant->slug]);
        if ($validator->fails()) {
            return $redirect->withErrors($validator);
        }
        try {
            $this->consent->grant($tenant, $request->user(), $validator->validated()['mobile']);
        } catch (ValidationException $error) {
            return $redirect->withErrors($error->errors());
        }

        return $redirect->with('consent_notice', 'Your opt-in was saved. Texts can begin once the sender is approved and available.');
    }

    public function unsubscribe(Request $request)
    {
        $tenant = $this->tenant($request);
        $this->consent->revoke($tenant->id, $this->consent->configuredPhone($tenant->id), $request->user());

        return redirect()->route('community.organizer-texts.show', ['tenant' => $tenant->slug])
            ->with('consent_notice', 'You have opted out of organizer signup texts.');
    }
}
