<?php

namespace App\Http\Controllers\Dance;

use App\Http\Controllers\Controller;
use App\Models\DanceFamily;
use App\Models\Tenant;
use App\Notifications\Dance\DanceStudioRegistrationUpdate;
use App\Services\Dance\DanceRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $family = $request->attributes->get('dance_family');

        return response()->json([
            'user' => ['email' => $family->email, 'name' => $request->user()?->name ?? '', 'isAdmin' => $request->attributes->get('dance_staff')],
            'registrations' => $this->studio->registrations($this->tenant($request), $family),
            'cart' => $family->saved_cart, 'revision' => $family->cartRevision(),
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

        $registration = $this->studio->create($this->tenant($request), $request->attributes->get('dance_family'), $data);
        DanceStudioRegistrationUpdate::notifyStudio(1);

        return response()->json(['registration' => $registration], 201);
    }

    private function lockedFamily(Request $request): DanceFamily
    {
        return DanceFamily::query()->where('tenant_id', $this->tenant($request)->id)
            ->lockForUpdate()->findOrFail($request->attributes->get('dance_family')->id);
    }

    public function saveCart(Request $request): JsonResponse
    {
        $name = ['required', 'string', 'max:100', 'not_regex:/[[:cntrl:]]/u'];
        $data = $request->validate([
            'revision' => 'required|string|size:64', 'parentName' => $name,
            'phone' => ['required', 'string', 'max:40', 'regex:/^[+().\s\d\-]+$/D', 'regex:/^(?:\D*\d){7,15}\D*$/D'],
            'dancers' => 'required|array|list|min:1|max:20', 'dancers.*' => 'array:key,name,age',
            'dancers.*.key' => 'required|integer|distinct|min:0', 'dancers.*.name' => $name, 'dancers.*.age' => 'required|integer|min:0|max:120',
            'items' => 'present|array|list|max:30', 'items.*' => 'array:programId,sessionId,campStartDate,dancerKeys',
            'items.*.programId' => 'required|string|max:64', 'items.*.sessionId' => 'nullable|string|max:40',
            'items.*.campStartDate' => 'nullable|date_format:Y-m-d', 'items.*.dancerKeys' => 'present|array|list|max:20',
            'items.*.dancerKeys.*' => 'integer|min:0',
        ]);
        $revision = $data['revision'];
        unset($data['revision']);
        foreach ($data['items'] as $i => $item) {
            $data['items'][$i]['sessionId'] = $item['sessionId'] ?? '';
        }

        return DB::transaction(function () use ($request, $data, $revision) {
            $family = $this->lockedFamily($request);
            abort_if($revision !== $family->cartRevision(), 409, 'Your cart changed in another window. Reload to see the latest selections.');
            $family->saved_cart = $data;
            $family->save();

            return response()->json(['revision' => $family->cartRevision()]);
        });
    }

    public function checkout(Request $request): JsonResponse
    {
        $revision = $request->validate(['revision' => 'required|string|size:64'])['revision'];

        return DB::transaction(function () use ($request, $revision) {
            $family = $this->lockedFamily($request);
            abort_if($revision !== $family->cartRevision(), 409, 'Your cart changed. Reload the portal before submitting.');
            $cart = $family->saved_cart;
            abort_if(empty($cart['items']), 422, 'Select a class before submitting.');
            $registrations = [];
            foreach (collect($cart['items'])->sortBy('programId') as $item) {
                $dancers = collect($cart['dancers'])->whereIn('key', $item['dancerKeys'])->values()->all();
                abort_if(! $dancers || count($dancers) !== count($item['dancerKeys']), 422, 'Choose the dancers attending each class.');
                $registrations[] = $this->studio->create($this->tenant($request), $family, $item + [
                    'parentName' => $cart['parentName'], 'phone' => $cart['phone'], 'dancers' => $dancers,
                ]);
            }
            $family->saved_cart = null;
            $family->save();

            DanceStudioRegistrationUpdate::notifyStudio(count($registrations));

            return response()->json(['registrations' => $registrations, 'revision' => $family->cartRevision()], 201);
        }, 3);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $request->validate(['action' => ['required', Rule::in(['cancel'])]]);

        return response()->json(['registration' => $this->studio->change($this->tenant($request), $id, 'cancel', $request->attributes->get('dance_family'))]);
    }

    public function roster(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);

        return response()->json([
            'registrations' => $this->studio->registrations($tenant), 'camps' => $this->studio->availability($tenant)['camps'],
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
}
