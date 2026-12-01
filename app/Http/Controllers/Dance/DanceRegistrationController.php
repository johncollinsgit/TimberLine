<?php

namespace App\Http\Controllers\Dance;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Dance\DanceRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DanceRegistrationController extends Controller
{
    public function __construct(private DanceRegistrationService $studio) {}

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('host_tenant');
    }

    public function availability(Request $request): JsonResponse
    {
        return response()->json($this->studio->availability($this->tenant($request)));
    }

    public function family(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => ['email' => $user->email, 'name' => $user->name, 'isAdmin' => $request->attributes->get('dance_staff')],
            'registrations' => $this->studio->registrations($this->tenant($request), $user),
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $name = ['required', 'string', 'max:100', 'not_regex:/[[:cntrl:]]/u'];
        $data = $request->validate([
            'programId' => 'required|string|max:64', 'sessionId' => 'nullable|string|max:40', 'campStartDate' => 'nullable|date_format:Y-m-d',
            'parentName' => $name, 'phone' => ['required', 'string', 'max:40', 'regex:/^[+().\s\d\-]+$/D', 'regex:/^(?:\D*\d){7,15}\D*$/D'],
            'dancers' => 'required|array|list|min:1|max:20', 'dancers.*' => 'required|array:name,age', 'dancers.*.name' => $name, 'dancers.*.age' => 'required|integer|min:0|max:120',
        ]);

        return response()->json(['registration' => $this->studio->create($this->tenant($request), $request->user(), $data)], 201);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $request->validate(['action' => ['required', Rule::in(['cancel'])]]);

        return response()->json(['registration' => $this->studio->change($this->tenant($request), $id, 'cancel', $request->user())]);
    }

    public function roster(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);

        return response()->json([
            'registrations' => $this->studio->registrations($tenant), 'camps' => $this->studio->availability($tenant)['camps'],
            'familyAccess' => $this->studio->familyAccess($tenant),
        ]);
    }

    public function change(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['confirm', 'contact', 'decline', 'cancel'])]]);

        return response()->json(['registration' => $this->studio->change($this->tenant($request), $id, $data['action'])]);
    }

    public function schedule(Request $request): JsonResponse
    {
        $data = $request->validate(['programId' => 'required|string|max:64', 'startDate' => 'present|nullable|date_format:Y-m-d', 'deadline' => 'sometimes|nullable|date_format:Y-m-d']);

        return response()->json(['camp' => $this->studio->setCamp($this->tenant($request), $data)]);
    }

    public function access(Request $request): JsonResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['grant', 'revoke'])], 'email' => 'required|email:rfc|max:254']);
        $tenant = $this->tenant($request);
        $this->studio->setFamilyAccess($tenant, $data['email'], $data['action']);

        return response()->json(['familyAccess' => $this->studio->familyAccess($tenant)]);
    }
}
