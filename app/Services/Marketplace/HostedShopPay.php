<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** The maker's own Shopify checkout. Never configures the marketplace Wallet. */
final class HostedShopPay
{
    public static function binding(Operation $install): string
    {
        $data = $install->payload;

        return hash('sha256', json_encode([
            $install->id, $install->kind, $install->subject_id, config('evergrove_channel.app_id'),
            ...array_map(fn ($key) => $data[$key] ?? null, [
                'domain', 'shop_gid', 'mode', 'installed_at', 'channel_gid', 'publication_gid',
                'maker_id', 'tenant_id', 'owner_id', 'agreement_receipt',
            ]),
        ], JSON_THROW_ON_ERROR));
    }

    public static function preference(Operation $install): ?bool
    {
        $choice = $install->payload['hosted_shop_pay'] ?? null;
        if ($choice === null) {
            return null;
        }

        return ($choice['enabled'] ?? false) === true && ($choice['binding'] ?? null) === self::binding($install)
            && \App\Models\Marketplace\Membership::where('maker_id', StoreOrderChannels::makerId($install))
                ->where('identity_id', $install->payload['owner_id'])->where('role', 'owner')->where('active', true)
                ->whereHas('identity', fn ($identity) => $identity->where('active', true))->exists();
    }

    private function option(Operation $install, Maker $maker, int $owner): ?array
    {
        $data = $install->payload;
        if ($install->status !== 'connected' || $maker->status !== 'approved'
            || ($data['owner_id'] ?? null) !== $owner || ($data['maker_id'] ?? null) !== $maker->id
            || ! filled($data['shop_gid'] ?? null) || ! filled($data['installed_at'] ?? null)
            || ! ChannelAgreement::current($data)) {
            return null;
        }
        $domain = $data['domain'];
        $revision = hash('sha256', self::binding($install).':'.($data['hosted_shop_pay']['revision'] ?? ''));

        return [
            'id' => $install->id, 'domain' => $domain, 'revision' => $revision,
            'enabled' => self::preference($install) ?? (MarketplaceHostedShopify::shopPayDomain($maker->slug) === $domain),
        ];
    }

    public function options(Maker $maker, int $owner): array
    {
        if (! $maker->memberships()->where('identity_id', $owner)->where('active', true)->where('role', 'owner')->exists()) {
            return [];
        }

        return StoreOrderChannels::connections($maker)
            ->map(fn (Operation $install) => $this->option($install, $maker, $owner))->filter()->values()->all();
    }

    public function save(Maker $maker, int $owner, int $id, string $revision, bool $enable): void
    {
        $option = collect($this->options($maker, $owner))->firstWhere('id', $id);
        abort_unless($option, 403);
        $this->checkRevision($option, $revision);
        $api = app(MarketplaceHostedShopify::class);
        $domain = $option['domain'];
        // Always allow an owner to turn it off locally, including during a provider outage.
        if ($enable) {
            try {
                $settings = $api->settings($domain);
                $supported = ($settings['installation_id'] ?? null) === $id
                    && ($settings['maker_id'] ?? null) === $maker->id
                    && $api->supportsShopPay($domain, $settings);
            } catch (ConnectionException|HttpExceptionInterface) {
                $supported = false;
            }
            if (! $supported) {
                throw ValidationException::withMessages(['shop_pay' => 'Shop Pay could not be confirmed. Check Payments in Shopify and try again.']);
            }
        }

        DB::transaction(function () use ($maker, $owner, $id, $revision, $enable): void {
            $install = Operation::whereKey($id)->whereIn('kind', StoreOrderChannels::INSTALLS)->lockForUpdate()->firstOrFail();
            $option = collect($this->options($maker->fresh(), $owner))->firstWhere('id', $id);
            abort_unless($option, 403);
            $this->checkRevision($option, $revision);
            $install->update(['payload' => [...$install->payload, 'hosted_shop_pay' => [
                'enabled' => $enable, 'binding' => self::binding($install), 'revision' => (string) Str::uuid(),
            ]]]);
        });
    }

    private function checkRevision(array $option, string $revision): void
    {
        if (! hash_equals($option['revision'], $revision)) {
            throw ValidationException::withMessages(['shop_pay' => 'Your store settings changed. Refresh before saving.']);
        }
    }
}
