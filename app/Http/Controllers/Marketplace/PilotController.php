<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\PilotPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PilotController extends Controller
{
    public function index(Request $request, MarketplaceAccess $access)
    {
        abort_unless($access->canConfirmOrganizer($request->user()), 403);
        $current = PilotPolicy::current();
        $values = $request->has('restore') ? PilotPolicy::at($request->integer('restore')) : $current;

        return response()->view('marketplace.pilot', [
            'current' => $current, 'values' => $values, 'groups' => PilotPolicy::GROUPS,
            'history' => PilotPolicy::history()->limit(20)->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, MarketplaceAccess $access)
    {
        abort_unless($access->canConfirmOrganizer($request->user()), 403);
        $rules = ['version' => 'required|integer|min:1', 'confirm' => 'accepted'];
        foreach (PilotPolicy::GROUPS as $fields) {
            foreach ($fields as $key => $field) {
                $rules[$key] = match (true) {
                    is_bool($field[1]) => ['required', 'boolean'],
                    is_string($field[1]) => ['required', Rule::in($field[2])],
                    str_ends_with($key, '_days') => ['required', 'integer', 'between:1,365'],
                    default => ['required', 'numeric', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
                };
            }
        }
        $data = Validator::make($request->all(), $rules)->validate();
        $values = [];
        foreach (PilotPolicy::GROUPS as $fields) {
            foreach ($fields as $key => $field) {
                $values[$key] = match (true) {
                    is_bool($field[1]) => $request->boolean($key),
                    is_string($field[1]) => $data[$key],
                    str_ends_with($key, '_days') => (int) $data[$key],
                    default => (int) round((float) $data[$key] * 100),
                };
            }
        }
        $record = PilotPolicy::publish($values, (int) $data['version'], $request->user());

        return redirect()->route('marketplace.operator.pilot')->with('status', 'Terms version '.$record['version'].' is current. Payment activation is unchanged.');
    }
}
