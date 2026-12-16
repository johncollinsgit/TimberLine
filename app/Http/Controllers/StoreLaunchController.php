<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantSite;
use App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\StoreReadiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StoreLaunchController extends Controller
{
    public function __invoke(Request $request, StoreReadiness $launch): RedirectResponse
    {
        $tenant = $request->attributes->get('current_tenant');
        $user = $request->user();
        abort_unless($tenant instanceof Tenant && $user?->is_active && $user->hasVerifiedEmail(), 403);
        abort_unless($user->tenants()->where('tenants.id', $tenant->id)->wherePivot('role', 'owner')
            ->wherePivot('membership_active', true)->exists(), 403);
        $data = $request->validate([
            'action' => 'required|in:method,review,place,fulfill,reset,open,pause',
            'method' => 'required_if:action,method|in:pickup,ship,both',
            'variant_id' => 'required_if:action,review|integer|min:1',
            'quantity' => 'required_if:action,review|integer|min:1|max:20',
            'fulfillment' => 'required_if:action,review|in:pickup,ship',
            'test_id' => 'required_if:action,place,fulfill,reset,open|uuid',
            'confirm_open' => 'required_if:action,open|accepted_if:action,open',
        ]);
        $action = $data['action'];
        DB::transaction(function () use ($action, $tenant, $user, $data, $launch) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $site = TenantSite::query()->forTenant($tenant)->lockForUpdate()->firstOrFail();
            $profile = TenantAccessProfile::query()->where('tenant_id', $tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($launch->isStore($tenant) && app(ManagedWebsiteSelfServicePolicy::class)->draftEditable($tenant), 403);
            $settings = $launch->settings($site) + ['site_id' => $site->id, 'method' => 'pickup'];
            $test = $settings['test'] ?? [];
            if (isset($settings['opened_at']) && $action !== 'pause') {
                throw ValidationException::withMessages(['action' => 'Pause orders before modifying checkout.']);
            }
            if (in_array($action, ['place', 'fulfill', 'reset', 'open'], true)
                && ($test['id'] ?? null) !== $data['test_id']) {
                throw ValidationException::withMessages(['test_id' => 'Your test order changed. Reload and try again.']);
            }
            if ($action === 'method' && $settings['method'] !== $data['method']) {
                $settings['method'] = $data['method'];
                unset($settings['test']);
            } elseif ($action === 'review' || $action === 'place') {
                $review = $action === 'review';
                if (! $review && ($test['stage'] ?? '') !== 'review') {
                    throw ValidationException::withMessages(['action' => 'Review your test order first.']);
                }
                $order = $review ? $data : $test;
                abort_unless(in_array($order['fulfillment'], $launch->methods($site), true), 422);
                $variant = $launch->variants($site, true)->lockForUpdate()->findOrFail($order['variant_id']);
                $quantity = (int) $order['quantity'];
                $subtotal = $quantity * $variant->price_cents;
                if (! $launch->hasStock($variant, $quantity) || (! $review && $subtotal !== $test['subtotal_cents'])) {
                    throw ValidationException::withMessages(['variant_id' => 'Check the current price and available stock, then review your test order again.']);
                }
                // A private simulation never enters the real cart, payment, order or notification queues.
                $settings['test'] = [
                    'id' => $review ? (string) Str::uuid() : $test['id'],
                    'stage' => $review ? 'review' : 'placed', 'method' => $settings['method'],
                    'fulfillment' => $order['fulfillment'], 'variant_id' => $variant->id,
                    'item' => $variant->product->title.' · '.$variant->title,
                    'quantity' => $quantity, 'subtotal_cents' => $subtotal,
                ];
            } elseif ($action === 'fulfill') {
                if ($test['stage'] !== 'placed') {
                    throw ValidationException::withMessages(['action' => 'Place your test order first.']);
                }
                $settings['test']['stage'] = 'fulfilled';
                $settings['test']['fulfilled_at'] = now()->toIso8601String();
            } elseif ($action === 'reset') {
                unset($settings['test']);
            } elseif ($action === 'open') {
                $state = $launch->forTenant($tenant);
                abort_unless($state['ready'] && $state['pilot'] && $state['rehearsed'], 403);
                $settings['opened_at'] = now()->toIso8601String();
            } elseif ($action === 'pause') {
                unset($settings['opened_at']);
            }
            $profile->forceFill(['metadata' => array_merge((array) $profile->metadata, ['store_launch' => $settings])])->save();
            app(ManagedWebsiteService::class)->recordEvent($site, null, $user, 'store_launch.'.$action, ['method' => $settings['method']]);
        });

        return redirect()->route('managed-website.index', ['tenant' => $tenant->slug])->withFragment('store-launch');
    }
}
