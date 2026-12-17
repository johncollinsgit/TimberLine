<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantSite;
use App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\StoreReadiness;
use App\Services\ManagedWebsite\WebsitePurchaseRewards;
use App\Services\ManagedWebsite\WebsiteRewardRedemption;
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
            'action' => 'required|in:method,review,place,fulfill,reset,open,pause,rewards,redemption',
            'reward_choice' => 'required_if:action,rewards,redemption|in:on,off',
            'reward_revision' => 'required_if:action,rewards,redemption|string|size:64',
            'reward_rate' => ['nullable', 'regex:/^(?:100(?:\.0{1,2})?|(?:0|[1-9]\d?)(?:\.\d{1,2})?)$/D'],
            'confirm_rewards' => 'accepted_if:reward_choice,on',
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
            if (isset($settings['opened_at']) && ! in_array($action, ['pause', 'rewards', 'redemption'], true)) {
                throw ValidationException::withMessages(['action' => 'Pause orders before modifying checkout.']);
            }
            if (in_array($action, ['place', 'fulfill', 'reset', 'open'], true)
                && ($test['id'] ?? null) !== $data['test_id']) {
                throw ValidationException::withMessages(['test_id' => 'Your test order changed. Reload and try again.']);
            }
            if ($action === 'rewards') {
                $settings['native_rewards'] = app(WebsitePurchaseRewards::class)
                    ->choice($site, $user, $data['reward_choice'] === 'on', $data['reward_revision'], $data['reward_rate'] ?? null);
            } elseif ($action === 'redemption') {
                $settings['store_redemption'] = app(WebsiteRewardRedemption::class)
                    ->choice($site, $user, $data['reward_choice'] === 'on', $data['reward_revision']);
            } elseif ($action === 'method' && $settings['method'] !== $data['method']) {
                $settings['method'] = $data['method'];
                unset($settings['test']);
            } elseif (in_array($action, ['review', 'place', 'fulfill'], true)) {
                $review = $action === 'review';
                if ($action === 'place' && ($test['stage'] ?? '') !== 'review') {
                    throw ValidationException::withMessages(['action' => 'Review your test order first.']);
                }
                if ($action === 'fulfill' && ($test['stage'] ?? '') !== 'placed') {
                    throw ValidationException::withMessages(['action' => 'Place your test order first.']);
                }
                $order = $review ? $data : $test;
                abort_unless(in_array($order['fulfillment'], $launch->methods($site), true), 422);
                $item = $launch->practiceItem($site, $order, true);
                abort_if($review && ! $item, 404);
                if (! $launch->practiceMatches($item, $review ? $item : $test)) {
                    throw ValidationException::withMessages(['variant_id' => 'Check the current price and available stock, then review your test order again.']);
                }
                // A private simulation never enters the real cart, payment, order or notification queues.
                $settings['test'] = $item + [
                    'id' => $review ? (string) Str::uuid() : $test['id'],
                    'stage' => match ($action) {
                        'review' => 'review', 'place' => 'placed', 'fulfill' => 'fulfilled',
                    },
                    'method' => $settings['method'], 'fulfillment' => $order['fulfillment'],
                ];
                if ($action === 'fulfill') {
                    $settings['test']['fulfilled_at'] = now()->toIso8601String();
                }
            } elseif ($action === 'reset') {
                unset($settings['test']);
            } elseif ($action === 'open') {
                $state = $launch->forTenant($tenant);
                abort_unless($state['ready'] && $state['pilot'] && $state['rehearsed'], 403);
                $item = $launch->practiceItem($site, $test, true);
                abort_unless($launch->practiceMatches($item, $test) && $item['active'], 403);
                $settings['opened_at'] = now()->toIso8601String();
            } elseif ($action === 'pause') {
                unset($settings['opened_at']);
            }
            $profile->forceFill(['metadata' => array_merge((array) $profile->metadata, ['store_launch' => $settings])])->save();
            $event = match ($action) {
                'rewards' => ['enabled' => $settings['native_rewards']['enabled']],
                'redemption' => ['enabled' => $settings['store_redemption']['enabled']],
                default => ['method' => $settings['method']],
            };
            app(ManagedWebsiteService::class)->recordEvent($site, null, $user, 'store_launch.'.$action, $event);
        });

        return redirect()->route('managed-website.index', ['tenant' => $tenant->slug])->withFragment('store-launch');
    }
}
