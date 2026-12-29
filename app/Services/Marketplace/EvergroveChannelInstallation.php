<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Setting;
use App\Models\ShopifyStore;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class EvergroveChannelInstallation
{
    public const IDENTITY = 'query MMChannelIdentity { shop { id myshopifyDomain plan { partnerDevelopment } } currentAppInstallation { app { id apiKey } accessScopes { handle } } }';

    public const CHANNELS = 'query MMChannelConnections($after:String) { channels(first:50, after:$after) { nodes { id accountId specificationHandle activeRegions } pageInfo { hasNextPage endCursor } } }';

    public const CREATE = 'mutation MMChannelCreate($input:ChannelCreateInput!) { channelCreate(input:$input) { channel { id accountId specificationHandle activeRegions } userErrors { code } } }';

    public const CONNECTION = 'query MMChannelConnection($id:ID!) { shop { id myshopifyDomain } currentAppInstallation { app { id apiKey } } channel(id:$id) { id accountId specificationHandle } }';

    public const DELETE = 'mutation MMChannelDelete($id:ID!) { channelDelete(id:$id) { deletedId userErrors { code } } }';

    public const PUBLICATIONS = 'query MMChannelPublications($after:String) { publications(first:15, after:$after, catalogType:APP) { nodes { id channels(first:20) { nodes { id } pageInfo { hasNextPage endCursor } } } pageInfo { hasNextPage endCursor } } }';

    public const PUBLICATION_CHANNELS = 'query MMPublicationChannels($id:ID!, $after:String!) { publication(id:$id) { channels(first:50, after:$after) { nodes { id } pageInfo { hasNextPage endCursor } } } }';

    public const TOKENS = 'query MMChannelTokens { shop { storefrontAccessTokens(first:100) { nodes { title accessToken } } } }';

    public const TOKEN = 'mutation MMChannelToken($input:StorefrontAccessTokenInput!) { storefrontAccessTokenCreate(input:$input) { storefrontAccessToken { accessToken } userErrors { field } } }';

    private const SCOPES = ['read_orders', 'read_product_listings', 'read_publications', 'unauthenticated_read_product_listings', 'unauthenticated_write_checkouts'];

    private const TITLE = 'Markets & Makers hosted checkout';

    public function enabled(): bool
    {
        return filled(config('evergrove_channel.client_id')) && filled(config('evergrove_channel.client_secret'));
    }

    public function canStartInstall(): bool
    {
        return $this->enabled() && config('evergrove_channel.public_install', false);
    }

    public function signedShop(string $token): string
    {
        return $this->sessionClaims($token)->shop;
    }

    private function sessionClaims(string $token): object
    {
        abort_unless($this->enabled() && $token !== '' && strlen($token) <= 12000, 401);
        try {
            $claims = JWT::decode($token, new Key(config('evergrove_channel.client_secret'), 'HS256'));
        } catch (\UnexpectedValueException|\DomainException|\InvalidArgumentException $e) {
            abort(401);
        }
        abort_unless(is_string($claims->dest ?? null) && preg_match('~^https://([a-z0-9][a-z0-9-]{0,62}\.myshopify\.com)$~D', $claims->dest, $match)
            && ($claims->aud ?? null) === config('evergrove_channel.client_id') && ($claims->iss ?? null) === $claims->dest.'/admin'
            && ctype_digit((string) ($claims->sub ?? '')) && isset($claims->nbf, $claims->iat, $claims->exp)
            && (int) $claims->iat <= now()->timestamp + 5 && (int) $claims->iat >= now()->timestamp - 120
            && (int) $claims->exp > now()->timestamp && (int) $claims->exp <= (int) $claims->iat + 120, 401);

        return (object) ['shop' => $match[1], 'staff' => (string) $claims->sub];
    }

    private function key(string $domain): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'markets-and-makers-hosted-channel:'.config('evergrove_channel.client_id').':'.$domain)->toString();
    }

    private function installation(string $domain)
    {
        return Operation::whereIn('kind', ['mm_hosted_store_install', 'mm_direct_store_install'])->where('uuid', $this->key($domain));
    }

    public function state(string $domain): ?string
    {
        $row = $this->installation($domain)->first();
        if ($row?->status === 'prepared' && ($row->payload['confirm_by'] ?? 0) < now()->timestamp) {
            return 'expired';
        }

        if ($row && in_array($row->status, ['prepared', 'preview', 'connected'], true) && ! ChannelAgreement::current($row->payload)) {
            return 'agreement_required';
        }

        return $row?->status;
    }

    public const PUBLISHED = 'query MarketPublished($id:ID!, $after:String) {
        shop { id myshopifyDomain }
        publishedProductsCount(publicationId:$id) { count precision }
        publication(id:$id) { id products(first:50,after:$after) {
            nodes { legacyResourceId title } pageInfo { hasNextPage endCursor }
        } }
    }';

    /** Only public maker details are exposed in the signed admin frame. */
    public function panel(string $domain): array
    {
        $row = $this->installation($domain)->first();
        $state = $this->state($domain);
        $panel = ['shop' => $domain, 'state' => $state, 'direct' => $row?->kind === 'mm_direct_store_install', 'profile' => null,
            'visible' => 0, 'checkoutSelected' => false, 'sandbox' => false, 'reviewCheckout' => false];
        if (in_array($state, ['agreement_required', 'preview'], true) && in_array($row->status, ['connected', 'preview'], true) && config('marketplace.host') && \Illuminate\Support\Facades\Route::has('marketplace.public.channel.disconnect')) {
            $handle = Str::random(56);
            cache()->put('mm-shopify-disconnect:'.hash('sha256', $handle), $this->connectionIdentity($row), now()->addMinutes(20));
            $panel['disconnectUrl'] = route('marketplace.public.channel.disconnect', $handle);
        }
        if (! in_array($state, ['connected', 'prepared', 'preview', 'renewal_required'], true) || ($row?->payload['domain'] ?? null) !== $domain) {
            return $panel;
        }
        $maker = Maker::find($row->payload['maker_id'] ?? 0);
        if (! $maker || ($panel['direct'] ? (int) $row->subject_id !== $maker->id : (int) ($row->payload['tenant_id'] ?? 0) !== (int) $maker->tenant_id)) {
            $panel['state'] = 'review';

            return $panel;
        }
        if ($panel['direct'] && ($row->payload['private_preview'] ?? false) && in_array($state, ['preview', 'prepared'], true)) {
            if (! self::hasPreviewOwner($row)) {
                $panel['state'] = 'review';

                return $panel;
            }

            return $panel + ['privatePreview' => true, 'makerId' => $maker->id, 'storeId' => $row->id];
        }
        if ($maker->status !== 'approved') {
            $panel['state'] = $maker->status === 'pending' ? 'pending' : 'review';

            return $panel;
        }
        $panel['profile'] = ['id' => $maker->id, 'name' => $maker->name, 'slug' => $maker->slug, 'retail' => $maker->hasRetailFeeBenefit()];
        if ($state === 'connected') {
            if (config('marketplace.host') && \Illuminate\Support\Facades\Route::has('marketplace.public.channel.disconnect')) {
                $handle = Str::random(56);
                cache()->put('mm-shopify-disconnect:'.hash('sha256', $handle), $this->connectionIdentity($row), now()->addMinutes(20));
                $panel['disconnectUrl'] = route('marketplace.public.channel.disconnect', $handle);
            }
            if ($panel['direct']) {
                $panel['storeId'] = $row->id;
                $panel += ShopifyProductFeedback::panel($row);
            }
            $items = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->where('shop_domain', $domain);
            $panel['visible'] = ($panel['direct'] ? $items->where('channel_installation_id', $row->id) : $items->where('shopify_store_id', $row->subject_id))->distinct()->count('product_id');
            $panel['sandbox'] = ($row->payload['mode'] ?? null) === 'test';
            $panel['reviewCheckout'] = MarketplaceHostedShopify::allowsReviewCheckout([
                'direct' => $panel['direct'], 'mode' => $row->payload['mode'] ?? null, 'shop_gid' => $row->payload['shop_gid'] ?? null,
            ]);
            $panel['checkoutSelected'] = config('evergrove_channel.paid_enabled') && in_array($row->id, \App\Models\Marketplace\Setting::find(1)?->readiness['live_shopify_installations'] ?? [], true);
        }

        return $panel;
    }

    public function publicationCount(string $token, ?string $after = null): array
    {
        $domain = $this->signedShop($token);
        $settings = $this->settings($domain);
        abort_unless(($settings['enabled'] ?? false) && filled($settings['publication_gid'] ?? null), 423);
        $result = app(MarketplaceHostedShopify::class)->graph($domain, $settings, self::PUBLISHED, ['id' => $settings['publication_gid'], 'after' => $after]);
        abort_unless(data_get($result, 'shop.myshopifyDomain') === $domain
            && data_get($result, 'shop.id') === $settings['shop_gid'], 503);
        // A late response must not populate a disconnected or replaced installation.
        $current = $this->installation($domain)->whereKey($settings['installation_id'])->where('status', 'connected')->first();
        abort_unless($current && HostedShopPay::binding($current) === $settings['channel_binding']
            && ChannelAgreement::current($current->payload), 423);
        $count = $result['publishedProductsCount'] ?? [];
        abort_unless(is_int($count['count'] ?? null) && $count['count'] >= 0 && in_array($count['precision'] ?? null, ['EXACT', 'AT_LEAST'], true), 503);

        // Build Shopify's bulk editor link from this installation's publication only.
        $publication = $result['publication'] ?? [];
        $products = $publication['products'] ?? [];
        abort_unless(($publication['id'] ?? null) === $settings['publication_gid'] && is_array($products['nodes'] ?? null), 503);
        $ids = [];
        $titles = [];
        foreach ($products['nodes'] as $node) {
            $id = (string) ($node['legacyResourceId'] ?? '');
            abort_unless(preg_match('/^[1-9][0-9]{0,19}$/D', $id) && ! isset($titles[$id])
                && is_string($node['title'] ?? null) && filled($node['title']), 503);
            $ids[] = $id;
            $titles[$id] = $node['title'];
        }
        $next = null;
        if ($products['pageInfo']['hasNextPage'] ?? false) {
            $next = $products['pageInfo']['endCursor'] ?? null;
            abort_unless(is_string($next) && filled($next) && $next !== $after && $ids, 503);
        }
        $store = '/store/'.Str::before($domain, '.');
        $editor = $ids ? 'https://admin.shopify.com'.$store.'/bulk/product?'.http_build_query([
            'resource_name' => 'Product', 'edit' => 'status,sales_channels,variants.price',
            'return_to' => $store.'/products', 'ids' => implode(',', $ids),
        ]) : null;

        return ['count' => $count['count'], 'exact' => $count['precision'] === 'EXACT',
            'editor' => $editor, 'size' => count($ids), 'next' => $next,
            ...$this->publicationRows($settings, $domain, $titles, $after === null && $next === null)];
    }

    private function publicationRows(array $settings, string $domain, array $titles, bool $complete): array
    {
        // Shopify supplies every displayed name. Local records can only report the
        // status of that same product within this exact store and maker.
        $ids = array_keys($titles);
        $query = ChannelVariant::where('maker_id', $settings['maker_id'])->where('shop_domain', $domain)
            ->where('channel_installation_id', $settings['direct'] ? $settings['installation_id'] : null)
            ->where('shopify_store_id', $settings['store_id']);
        $public = (clone $query)->publiclyVisible();
        $shared = (clone $public)->whereIn('product_id', $ids)->groupBy('product_id')
            ->selectRaw('product_id, min(id) as selection')->pluck('selection', 'product_id');
        $visible = $complete ? $shared->count() : $public->distinct()->count('product_id');
        $fresh = $settings['direct'] ? (clone $query)->whereNotNull('snapshot')->where('checked_at', '>=', now()->subHour()) : null;
        $saved = $fresh ? (clone $fresh)->whereIn('product_id', $ids)->distinct()->pluck('title', 'product_id') : null;
        $items = [];
        $behind = $fresh && $complete && $fresh->distinct()->count('product_id') !== count($ids);
        foreach ($titles as $id => $title) {
            $waiting = $saved && $saved->get($id) !== $title;
            $behind = $behind || $waiting;
            $item = ['id' => (string) $id, 'title' => $title, 'state' => $waiting ? 'syncing' : 'private'];
            if (! $waiting && $shared->has($id)) {
                $item['state'] = 'shared';
                $item['selection'] = (string) $shared->get($id);
            }
            $items[] = $item;
        }
        // Recover from a delayed webhook. The normal worker rechecks the grant
        // and honors exact variant selections. Never change sharing from here.
        if ($behind && cache()->add('mm-channel-catch-up:'.$settings['channel_binding'], true, 60)) {
            \App\Jobs\SyncDirectShopifyCatalog::dispatch($settings['installation_id']);
        }

        return ['products' => $items, 'visible' => $visible];
    }

    public function makerStatus(Maker $maker, ShopifyStore $store): string
    {
        $row = $this->installation($store->shop_domain)->first();
        if (! $row || $row->status === 'revoked') {
            return 'unlinked';
        }
        $data = $row->payload;
        if ($row->status === 'prepared' && ($data['confirm_by'] ?? 0) < now()->timestamp) {
            return 'expired';
        }
        if ($row->kind !== 'mm_hosted_store_install' || (int) $row->subject_id !== (int) $store->id
            || (int) ($data['maker_id'] ?? 0) !== (int) $maker->id || (int) ($data['tenant_id'] ?? 0) !== (int) $maker->tenant_id) {
            return 'unavailable';
        }

        return in_array($row->status, ['connected', 'prepared'], true) && ! ChannelAgreement::current($data) ? 'agreement_required' : $row->status;
    }

    public function renewAgreement(Maker $maker, int $owner, int $installation, array $consent): void
    {
        DB::transaction(function () use ($maker, $owner, $installation, $consent): void {
            $domain = $consent['agreement_store'] ?? null;
            abort_unless(is_string($domain) && strlen($domain) <= 128, 422);
            $row = $this->installation($domain)->whereKey($installation)->where('status', 'connected')
                ->where('kind', 'mm_direct_store_install')->where('subject_id', $maker->id)->lockForUpdate()->firstOrFail();
            $data = $row->payload;
            abort_unless($data['maker_id'] === $maker->id && $data['domain'] === $domain
                && ($data['owner_id'] ?? null) === $owner && filled($data['shop_gid'] ?? null), 403);
            $agreement = ChannelAgreement::accept($maker, $owner, $domain, $consent, $data);
            $row->update(['payload' => [...$data, ...$agreement]]);
        });
    }

    public function catalogChanged(string $domain): void
    {
        $id = $this->installation($domain)->where('kind', 'mm_direct_store_install')->whereIn('status', ['preview', 'connected'])->value('id');
        if ($id) {
            \App\Jobs\SyncDirectShopifyCatalog::dispatch($id);
        }
    }

    /** Only an explicit owner sign-in can mint a login proof. Catalog links never authenticate anyone. */
    public function ownerLogin(string $sessionToken): array
    {
        $claims = $this->sessionClaims($sessionToken);
        $response = Http::withoutRedirecting()->acceptJson()->asForm()->connectTimeout(4)->timeout(10)
            ->post('https://'.$claims->shop.'/admin/oauth/access_token', [
                'client_id' => config('evergrove_channel.client_id'),
                'client_secret' => config('evergrove_channel.client_secret'),
                'grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange',
                'subject_token' => $sessionToken,
                'subject_token_type' => 'urn:ietf:params:oauth:token-type:id_token',
                'requested_token_type' => 'urn:shopify:params:oauth:token-type:online-access-token',
            ]);
        $user = $response->json('associated_user');
        $email = is_string($user['email'] ?? null) ? strtolower(trim($user['email'])) : '';
        abort_unless($response->successful() && filled($response->json('access_token')) && $response->json('expires_in') > 0
            && ($user['account_owner'] ?? false) === true && ($user['email_verified'] ?? false) === true
            && ($user['collaborator'] ?? false) === false && (string) ($user['id'] ?? '') === $claims->staff
            && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL), 403);

        // Never persist an admin token. A change of store, staff ID or verified address requires a new confirmation.
        $handle = $this->startFromShopify($sessionToken);
        $proof = Str::random(64);
        $subject = hash('sha256', implode('|', [config('evergrove_channel.client_id'), $claims->shop, $claims->staff, $email]));
        $key = 'mm-shopify-login:'.hash('sha256', $handle.$proof);
        abort_unless(cache()->put($key, Crypt::encrypt(compact('subject', 'email')), now()->addMinutes(2)), 503);

        return compact('handle', 'proof');
    }

    public function consumeLogin(string $handle, string $proof): ?array
    {
        if (! $this->enabled() || ! preg_match('/^[a-zA-Z0-9]{64}$/D', $proof)) {
            return null;
        }
        $key = 'mm-shopify-login:'.hash('sha256', $handle.$proof);
        if (! cache()->has('mm-shopify-handoff:'.hash('sha256', $handle)) || ! cache()->has($key)
            || ! cache()->add($key.':used', true, now()->addMinutes(3))) {
            return null;
        }
        $sealed = cache()->pull($key);

        return $sealed ? Crypt::decrypt($sealed) : null;
    }

    /** An existing usable connection goes straight to its own catalog, never to another owned shop. */
    public function picker(string $domain, int $owner): ?string
    {
        $row = $this->installation($domain)->first();
        if (! $row || ! in_array($this->state($domain), ['preview', 'connected'], true)
            || ($row->payload['domain'] ?? null) !== $domain || ($row->payload['owner_id'] ?? null) !== $owner) {
            return null;
        }
        $maker = Maker::whereIn('status', ['approved', 'pending'])->find($row->payload['maker_id'] ?? 0);
        if (! $maker || ! $maker->memberships()->where('identity_id', $owner)->where('active', true)->where('role', 'owner')->exists()) {
            return null;
        }
        if ($row->kind === 'mm_direct_store_install'
            && app(DirectShopifyCatalog::class)->connections($maker, $owner)->whereKey($row->id)->exists()) {
            return route('marketplace.public.bring', ['id' => $maker->id, 'store' => $row->id]);
        }
        if ($row->kind === 'mm_hosted_store_install' && $maker->status === 'approved'
            && $maker->tenant_id && ($row->payload['tenant_id'] ?? null) === $maker->tenant_id) {
            return route('marketplace.public.selected-catalog', $maker->id);
        }

        return null;
    }

    public function startFromShopify(string $sessionToken): string
    {
        $claims = $this->sessionClaims($sessionToken);
        $handle = Str::random(56);
        $prior = $this->installation($claims->shop)->first()?->payload;
        cache()->put('mm-shopify-handoff:'.hash('sha256', $handle), ['domain' => $claims->shop, 'staff' => $claims->staff,
            'prior' => [$prior['installed_at'] ?? null, $prior['channel_gid'] ?? null]], now()->addMinutes(30));

        return $handle;
    }

    public function handoff(string $handle): array
    {
        $intent = cache()->get('mm-shopify-handoff:'.hash('sha256', $handle));
        abort_unless(is_array($intent), 410, 'This connection link expired. Open Markets & Makers in Shopify to start again.');

        return $intent;
    }

    public function prepareDirect(string $handle, Maker $maker, int $owner, array $consent): string
    {
        $intent = $this->handoff($handle);
        $domain = $intent['domain'];
        DB::transaction(function () use ($domain, $intent, $maker, $owner, $consent): void {
            $maker = Maker::lockForUpdate()->findOrFail($maker->id);
            abort_unless(in_array($maker->status, ['pending', 'approved'], true) && $maker->memberships()->where('identity_id', $owner)
                ->where('active', true)->where('role', 'owner')->whereHas('identity', fn ($query) => $query->where('active', true))->exists(), 403);
            Operation::firstOrCreate(['uuid' => $this->key($domain)], ['subject_id' => $maker->id, 'kind' => 'mm_direct_store_install', 'status' => 'prepared', 'payload' => []]);
            $row = $this->installation($domain)->lockForUpdate()->firstOrFail();
            // An earlier grant or link page must not undo a later disconnect.
            abort_unless(($intent['prior'] ?? null) === [$row->payload['installed_at'] ?? null, $row->payload['channel_gid'] ?? null], 410);
            // An owner returning from Shopify can resume an expired workspace
            // request only for the same maker, tenant and permanent retail shop.
            if ($row->kind === 'mm_hosted_store_install') {
                abort_unless($maker->status === 'approved', 403);
                $store = app(ShopifySelectedCatalog::class)->store($maker);
                abort_unless($store->shop_domain === $domain && (int) $row->subject_id === (int) $store->id
                    && (int) ($row->payload['maker_id'] ?? 0) === (int) $maker->id
                    && (int) ($row->payload['tenant_id'] ?? 0) === (int) $maker->tenant_id
                    && (($row->status === 'prepared' && ($row->payload['confirm_by'] ?? 0) < now()->timestamp) || $row->status === 'renewal_required'
                        || (in_array($row->status, ['connected', 'prepared'], true) && ! ChannelAgreement::current($row->payload))), 409);
                $agreement = ChannelAgreement::accept($maker, $owner, $domain, $consent, $row->payload);
                $row->update(['status' => $row->status === 'connected' ? 'connected' : 'prepared', 'payload' => [...$row->payload, ...$agreement, 'owner_id' => $owner, 'staff' => $intent['staff'], 'confirm_by' => now()->addMinutes(30)->timestamp]]);

                return;
            }
            abort_unless($row->kind === 'mm_direct_store_install', 409, 'This Shopify store already uses a workspace connection.');
            $data = $row->payload ?? [];
            if ($row->status === 'revoked' || ($row->status === 'prepared' && ($data['confirm_by'] ?? 0) < now()->timestamp)) {
                $data = [];
            }
            abort_if(isset($data['maker_id']) && (int) $data['maker_id'] !== (int) $maker->id, 409, 'This store is already connected to a different maker.');
            $private = $maker->status === 'pending' || ($data['private_preview'] ?? false);
            abort_if($private && ($row->status === 'connected' || (isset($data['owner_id']) && $data['owner_id'] !== $owner)), 409);
            $agreement = ChannelAgreement::accept($maker, $owner, $domain, $consent, $data, $private);
            $row->update(['subject_id' => $maker->id, 'status' => in_array($row->status, ['connected', 'preview'], true) ? $row->status : 'prepared',
                'payload' => [...$data, ...$agreement, 'private_preview' => $private, 'maker_id' => $maker->id, 'owner_id' => $owner,
                    'domain' => $domain, 'staff' => $intent['staff'], 'confirm_by' => now()->addMinutes(30)->timestamp]]);
        });
        cache()->forget('mm-shopify-handoff:'.hash('sha256', $handle));

        return 'https://admin.shopify.com/store/'.strstr($domain, '.', true).'/apps/'.rawurlencode(config('evergrove_channel.client_id'));
    }

    public function prepare(Maker $maker, int $identityId, array $consent): string
    {
        abort_unless($this->enabled(), 503, 'Shopify channel setup is unavailable.');
        $store = app(ShopifySelectedCatalog::class)->store($maker);
        $domain = app(MakerVideoShopify::class)->shopDomain($store->shop_domain);
        if (MarketplaceHostedShopify::shopPayDomain($maker->slug) === $domain) {
            abort_unless($maker->memberships()->where('identity_id', $identityId)->where('active', true)->where('role', 'owner')->exists(), 403);
        }
        DB::transaction(function () use ($maker, $identityId, $store, $domain, $consent): void {
            Operation::firstOrCreate(['uuid' => $this->key($domain)], ['subject_id' => $store->id, 'kind' => 'mm_hosted_store_install', 'status' => 'prepared', 'payload' => []]);
            $row = $this->installation($domain)->lockForUpdate()->firstOrFail();
            abort_unless($row->kind === 'mm_hosted_store_install', 409, 'Manage this connection from Shopify.');
            $data = $row->payload ?? [];
            $expiredIntent = $row->status === 'prepared' && ($data['confirm_by'] ?? 0) < now()->timestamp;
            if ($row->status === 'revoked' || $expiredIntent) {
                $data = [];
            }
            abort_if(isset($data['maker_id']) && ((int) $data['maker_id'] !== (int) $maker->id
                || (int) $row->subject_id !== (int) $store->id || (int) $data['tenant_id'] !== (int) $store->tenant_id), 409, 'This store is already linked to another maker.');
            $agreement = ChannelAgreement::accept($maker, $identityId, $domain, $consent, $data);
            $row->update(['subject_id' => $store->id, 'status' => $row->status === 'connected' ? 'connected' : 'prepared',
                'payload' => [...$data, ...$agreement, 'maker_id' => $maker->id, 'tenant_id' => $maker->tenant_id, 'owner_id' => $identityId,
                    'domain' => $domain, 'confirm_by' => now()->addMinutes(30)->timestamp]]);
        });

        return 'https://admin.shopify.com/store/'.strstr($domain, '.', true).'/oauth/install?client_id='.rawurlencode(config('evergrove_channel.client_id'));
    }

    private function exchange(string $domain, array $input, bool $checkRevoked = false): ?array
    {
        $response = Http::withoutRedirecting()->acceptJson()->asForm()->connectTimeout(4)->timeout(12)
            ->post('https://'.$domain.'/admin/oauth/access_token', ['client_id' => config('evergrove_channel.client_id'),
                'client_secret' => config('evergrove_channel.client_secret'), ...$input]);
        $data = $response->json() ?? [];
        if ($checkRevoked && (in_array($response->status(), [401, 403], true) || ($response->status() === 400 && ($data['error'] ?? '') === 'invalid_grant'))) {
            return null;
        }
        abort_unless($response->successful() && filled($data['access_token'] ?? null) && filled($data['refresh_token'] ?? null)
            && ($data['expires_in'] ?? 0) > 0 && ($data['refresh_token_expires_in'] ?? 0) > 0, 423, 'Reconnect the sales channel in Shopify.');

        return ['access_token' => $data['access_token'], 'refresh_token' => $data['refresh_token'],
            'expires_at' => now()->timestamp + (int) $data['expires_in'], 'refresh_expires_at' => now()->timestamp + (int) $data['refresh_token_expires_in']];
    }

    private function graph(string $domain, string $token, string $query, array $variables = [], bool $checkRevoked = false): ?array
    {
        $response = Http::withoutRedirecting()->acceptJson()->connectTimeout(4)->timeout(12)->withHeaders(['X-Shopify-Access-Token' => $token])
            ->post('https://'.$domain.'/admin/api/'.config('marketplace.api_version').'/graphql.json', ['query' => $query, 'variables' => $variables ?: (object) []]);
        if ($checkRevoked && in_array($response->status(), [401, 403], true)) {
            return null;
        }
        abort_unless($response->successful() && ! $response->json('errors') && is_array($response->json('data')), 502, 'Shopify could not verify this channel. Check its app permissions and try again.');

        return $response->json('data');
    }

    public function connect(string $sessionToken): void
    {
        $domain = $this->signedShop($sessionToken);
        DB::transaction(function () use ($domain, $sessionToken): void {
            $row = $this->installation($domain)->lockForUpdate()->first();
            if ($row?->status === 'preview') {
                abort_unless(self::previewAllowed($row) && hash_equals($row->payload['staff'], $this->sessionClaims($sessionToken)->staff), 403);

                return;
            }
            abort_unless($row && ($row->status === 'connected' || ($row->status === 'prepared' && ($row->payload['confirm_by'] ?? 0) >= now()->timestamp)),
                403, 'Start the connection from your Markets & Makers workspace.');
            $private = $row->kind === 'mm_direct_store_install' && ($row->payload['private_preview'] ?? false);
            if ($row->kind === 'mm_direct_store_install') {
                abort_if($private && ! self::hasPreviewOwner($row), 403);
                $maker = Maker::whereIn('status', $private ? ['pending', 'approved'] : ['approved'])->findOrFail($row->subject_id);
                abort_unless($maker->id === (int) $row->payload['maker_id'] && $maker->memberships()->where('identity_id', $row->payload['owner_id'])->where('active', true)->where('role', 'owner')->exists()
                    && ($row->status === 'connected' || hash_equals($row->payload['staff'], $this->sessionClaims($sessionToken)->staff)), 403);
            } else {
                $maker = Maker::where('status', 'approved')->where('tenant_id', $row->payload['tenant_id'])->findOrFail($row->payload['maker_id']);
                $store = app(ShopifySelectedCatalog::class)->store($maker);
                abort_if(isset($row->payload['staff']) && ! $maker->memberships()->where('identity_id', $row->payload['owner_id'])->where('active', true)->where('role', 'owner')->exists(), 403);
                abort_if($row->status === 'prepared' && isset($row->payload['staff']) && ! hash_equals($row->payload['staff'], $this->sessionClaims($sessionToken)->staff), 403);
                abort_unless($store->shop_domain === $domain && (int) $row->subject_id === (int) $store->id, 403);
            }
            abort_unless(ChannelAgreement::current($row->payload) && $maker->memberships()->where('identity_id', $row->payload['owner_id'])
                ->where('active', true)->where('role', 'owner')->exists(), 403, 'An owner must accept the current data agreement for this store.');
            $tokens = $this->exchange($domain, ['grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange', 'subject_token' => $sessionToken,
                'subject_token_type' => 'urn:ietf:params:oauth:token-type:id_token', 'requested_token_type' => 'urn:shopify:params:oauth:token-type:offline-access-token', 'expiring' => 1]);
            $token = $tokens['access_token'];
            $identity = $this->graph($domain, $token, self::IDENTITY);
            $shop = $identity['shop'];
            abort_unless($shop['myshopifyDomain'] === $domain && preg_match('~^gid://shopify/Shop/[1-9][0-9]*$~D', $shop['id'])
                && data_get($identity, 'currentAppInstallation.app.apiKey') === config('evergrove_channel.client_id')
                && data_get($identity, 'currentAppInstallation.app.id') === 'gid://shopify/App/'.config('evergrove_channel.app_id')
                && ! array_diff(self::SCOPES, array_column($identity['currentAppInstallation']['accessScopes'], 'handle')), 423, 'Approve the requested sales channel permissions in Shopify.');

            ChannelAgreement::bind($row->payload, $shop['id']);
            $channel = $this->channel($domain, $token, $maker);
            $publication = $this->publication($domain, $token, $channel['id']);
            $storefront = $private ? null : $this->storefront($domain, $token);
            $row->update(['status' => $private ? 'preview' : 'connected', 'payload' => [...$row->payload, ...$tokens, 'installed_at' => $row->status === 'connected' ? $row->payload['installed_at'] : now()->timestamp,
                'catalog_pending' => $private, 'storefront_token' => $storefront, 'shop_gid' => $shop['id'], 'publication_gid' => $publication, 'channel_gid' => $channel['id'],
                'mode' => $shop['plan']['partnerDevelopment'] ? 'test' : 'live']]);
            if ($row->kind === 'mm_direct_store_install') {
                \App\Jobs\SyncDirectShopifyCatalog::dispatch($row->id)->afterCommit();
            }
        });
    }

    private function storefront(string $domain, string $token): string
    {
        $resources = $this->graph($domain, $token, self::TOKENS);
        $storefront = collect($resources['shop']['storefrontAccessTokens']['nodes'])->firstWhere('title', self::TITLE)['accessToken'] ?? null;
        if (! $storefront) {
            $result = $this->graph($domain, $token, self::TOKEN, ['input' => ['title' => self::TITLE]])['storefrontAccessTokenCreate'];
            abort_if(! empty($result['userErrors']) || blank(data_get($result, 'storefrontAccessToken.accessToken')), 423, 'Shopify could not issue channel storefront access.');
            $storefront = $result['storefrontAccessToken']['accessToken'];
        }

        return $storefront;
    }

    private function channel(string $domain, string $token, Maker $maker): array
    {
        $account = 'maker-'.$maker->id;
        $spec = config('evergrove_channel.specification');
        $cursor = null;
        $us = [];
        do {
            $page = $this->graph($domain, $token, self::CHANNELS, ['after' => $cursor])['channels'];
            foreach ($page['nodes'] as $channel) {
                if ($channel['specificationHandle'] === $spec) {
                    $us[] = $channel;
                }
            }
            $cursor = $page['pageInfo']['hasNextPage'] ? $page['pageInfo']['endCursor'] : null;
        } while ($cursor !== null);
        $matches = collect($us)->where('accountId', $account)->values();
        abort_if($matches->count() > 1 || ($us && $matches->isEmpty()), 409, 'Resolve the existing US channel connection with your maker account.');
        $channel = $matches->first();
        if (! $channel) {
            $result = $this->graph($domain, $token, self::CREATE, ['input' => ['specificationHandle' => $spec,
                'handle' => 'markets-and-makers-'.$account, 'accountId' => $account, 'accountName' => $maker->name]])['channelCreate'];
            abort_if(! empty($result['userErrors']), 423, 'Shopify could not connect the store. Check that it has an active US market.');
            $channel = $result['channel'];
        }
        abort_unless(($channel['accountId'] ?? null) === $account && ($channel['specificationHandle'] ?? null) === $spec
            && (empty($channel['activeRegions']) || in_array('US', $channel['activeRegions'], true)), 423, 'Shopify did not confirm the US maker channel.');

        return $channel;
    }

    private function publication(string $domain, string $token, string $channelId): string
    {
        $cursor = null;
        $matches = [];
        do {
            $page = $this->graph($domain, $token, self::PUBLICATIONS, ['after' => $cursor])['publications'];
            foreach ($page['nodes'] as $publication) {
                $channels = $publication['channels'];
                while (true) {
                    if (in_array($channelId, array_column($channels['nodes'], 'id'), true)) {
                        $matches[] = $publication['id'];
                        break;
                    }
                    if (! $channels['pageInfo']['hasNextPage']) {
                        break;
                    }
                    $channels = $this->graph($domain, $token, self::PUBLICATION_CHANNELS,
                        ['id' => $publication['id'], 'after' => $channels['pageInfo']['endCursor']])['publication']['channels'];
                }
            }
            $cursor = $page['pageInfo']['hasNextPage'] ? $page['pageInfo']['endCursor'] : null;
        } while ($cursor !== null);
        abort_unless(count($matches) === 1 && str_starts_with($matches[0], 'gid://shopify/Publication/'), 423, 'Shopify must confirm a single publication for this maker channel.');

        return $matches[0];
    }

    public function settings(string $domain): ?array
    {
        return $this->credentials($domain, false);
    }

    private static function hasPreviewOwner(Operation $row): bool
    {
        $data = $row->payload;

        return $row->kind === 'mm_direct_store_install' && ($data['private_preview'] ?? false)
            && (int) $row->subject_id === ($data['maker_id'] ?? null)
            && Maker::whereKey($row->subject_id)->whereIn('status', ['pending', 'approved'])
                ->whereHas('memberships', fn ($query) => $query->where('identity_id', $data['owner_id'])
                    ->where('role', 'owner')->where('active', true)->whereHas('identity', fn ($identity) => $identity->where('active', true)))->exists();
    }

    public static function previewAllowed(Operation $row): bool
    {
        return $row->status === 'preview' && self::hasPreviewOwner($row) && ChannelAgreement::current($row->payload);
    }

    /** Only the direct catalog reader can use these credentials. No checkout, billing or feedback. */
    public function previewSettings(Operation $row): ?array
    {
        if (! self::previewAllowed($row)) {
            return null;
        }
        $settings = $this->credentials($row->payload['domain'], false, $row->id);

        return $settings && $settings['enabled'] ? array_intersect_key($settings, array_flip([
            'enabled', 'admin_token', 'installation_id', 'publication_gid',
        ])) : null;
    }

    /** Invoked under the same lock as the approved owner's explicit product selection. */
    public function publishPreview(Operation $row, int $owner): void
    {
        abort_unless($row->payload['owner_id'] === $owner && Maker::whereKey($row->subject_id)->where('status', 'approved')->exists(), 403);
        $domain = $row->payload['domain'];
        $settings = $this->previewSettings($row);
        abort_unless($settings, 409, 'Reconnect Shopify before sharing products.');
        $row->refresh();
        $data = $row->payload;
        $token = $settings['admin_token'];
        $identity = $this->graph($domain, $token, self::IDENTITY);
        abort_unless(data_get($identity, 'shop.id') === $data['shop_gid'] && data_get($identity, 'shop.myshopifyDomain') === $domain
            && data_get($identity, 'currentAppInstallation.app.apiKey') === config('evergrove_channel.client_id')
            && data_get($identity, 'currentAppInstallation.app.id') === 'gid://shopify/App/'.config('evergrove_channel.app_id')
            && ! array_diff(self::SCOPES, array_column($identity['currentAppInstallation']['accessScopes'], 'handle'))
            && $this->publication($domain, $token, $data['channel_gid']) === $data['publication_gid'], 409, 'Check the original Shopify store before sharing.');
        $row->update(['status' => 'connected', 'payload' => [...$data, 'private_preview' => false, 'storefront_token' => $this->storefront($domain, $token)]]);
    }

    // A merchant who declines new terms must still be able to remove the grant.
    private function credentials(string $domain, bool $disconnecting, ?int $previewId = null): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        return DB::transaction(function () use ($domain, $disconnecting, $previewId): ?array {
            $row = $this->installation($domain)->lockForUpdate()->first();
            $private = $row?->status === 'preview';
            if ($private && ! $disconnecting && ($previewId !== $row->id || ! self::hasPreviewOwner($row))) {
                return null;
            }
            if (! $private && ($previewId || $row?->status !== 'connected')) {
                return null;
            }
            $data = $row->payload;
            if ($data['domain'] !== $domain || (! $disconnecting && ! ChannelAgreement::current($data))) {
                return null;
            }
            $bound = $row->kind === 'mm_direct_store_install'
                ? (int) $row->subject_id === (int) $data['maker_id'] && ($private || Maker::whereKey($data['maker_id'])->where('status', 'approved')->exists())
                : ShopifyStore::forTenantId($data['tenant_id'])->whereKey($row->subject_id)->where('store_role', 'retail')
                    ->where('shop_domain', $domain)->whereNotNull('installed_at')->exists()
                    && Maker::where('tenant_id', $data['tenant_id'])->where('status', 'approved')->whereKey($data['maker_id'])->exists();
            if ($data['expires_at'] <= now()->timestamp + 60) {
                if ($data['refresh_expires_at'] <= now()->timestamp) {
                    $row->update(['status' => 'renewal_required', 'payload' => $this->withoutTokens($data)]);

                    return null;
                }
                $next = $this->exchange($domain, ['grant_type' => 'refresh_token', 'refresh_token' => $data['refresh_token']], true);
                if (! $next) {
                    $row->update(['status' => 'renewal_required', 'payload' => $this->withoutTokens($data)]);

                    return null;
                }
                $row->update(['payload' => $data = [...$data, ...$next]]);
            }

            return ['enabled' => $bound, 'direct' => $row->kind === 'mm_direct_store_install', 'installation_id' => $row->id, 'store_id' => $row->kind === 'mm_hosted_store_install' ? $row->subject_id : null, 'maker_id' => $data['maker_id'], 'app_id' => config('evergrove_channel.app_id'), 'mode' => $data['mode'],
                'admin_token' => $data['access_token'], 'storefront_token' => $data['storefront_token'], 'shop_gid' => $data['shop_gid'],
                'channel_binding' => HostedShopPay::binding($row), 'hosted_shop_pay' => HostedShopPay::preference($row),
                'publication_gid' => $data['publication_gid'], 'channel_gid' => $data['channel_gid'], 'webhook_secret' => config('evergrove_channel.client_secret')];
        });
    }

    private function withoutTokens(array $data): array
    {
        return array_diff_key($data, array_flip(['access_token', 'refresh_token', 'storefront_token', 'expires_at', 'refresh_expires_at']));
    }

    private function connectionIdentity(Operation $row): array
    {
        // Keep credentials out of the handoff. A replacement connection must have its own confirmation.
        return ['installation' => $row->id, 'kind' => $row->kind, 'subject' => $row->subject_id,
            ...array_intersect_key($row->payload, array_flip(['domain', 'maker_id', 'tenant_id', 'shop_gid', 'channel_gid', 'publication_gid', 'installed_at']))];
    }

    public function disconnectIntent(string $handle): array
    {
        $intent = cache()->get('mm-shopify-disconnect:'.hash('sha256', $handle));
        abort_unless(is_array($intent), 410, 'Open Markets & Makers in Shopify to get a new confirmation link.');
        $row = $this->installation($intent['domain'])->first();
        abort_unless(in_array($row?->status, ['preview', 'connected'], true) && $this->connectionIdentity($row) === $intent, 410);

        return $intent;
    }

    public function disconnect(string $handle, Maker $maker, int $owner): void
    {
        $intent = $this->disconnectIntent($handle);
        $domain = $intent['domain'];
        abort_unless($maker->id === (int) $intent['maker_id'] && $maker->memberships()->where('identity_id', $owner)->where('active', true)->where('role', 'owner')->exists(), 403);
        $settings = $this->credentials($domain, true);
        abort_unless(($settings['enabled'] ?? false) && $settings['installation_id'] === $intent['installation']
            && $settings['maker_id'] === $maker->id && preg_match('~^gid://shopify/Channel/[1-9][0-9]*$~D', $intent['channel_gid']), 409);
        $id = $intent['channel_gid'];
        $data = $this->graph($domain, $settings['admin_token'], self::CONNECTION, compact('id'));
        abort_unless(data_get($data, 'shop.id') === $intent['shop_gid'] && data_get($data, 'shop.myshopifyDomain') === $domain
            && data_get($data, 'currentAppInstallation.app.apiKey') === config('evergrove_channel.client_id')
            && data_get($data, 'currentAppInstallation.app.id') === 'gid://shopify/App/'.config('evergrove_channel.app_id')
            && array_key_exists('channel', $data), 409);
        // A lost deletion response can leave the channel already absent on an explicit retry.
        $channel = $data['channel'];
        abort_unless($channel === null || (($channel['id'] ?? null) === $id && ($channel['accountId'] ?? null) === 'maker-'.$maker->id
            && ($channel['specificationHandle'] ?? null) === config('evergrove_channel.specification')), 409);
        DB::transaction(function () use ($maker, $owner, $intent, $domain, $settings, $id, $channel): void {
            $launch = Setting::lockForUpdate()->find(1);
            $row = $this->installation($domain)->lockForUpdate()->first();
            abort_unless(in_array($row?->status, ['preview', 'connected'], true) && $this->connectionIdentity($row) === $intent
                && $row->payload['access_token'] === $settings['admin_token'], 409);
            abort_unless($maker->memberships()->where('identity_id', $owner)->where('active', true)->where('role', 'owner')->lockForUpdate()->first(), 403);
            if ($channel !== null) {
                $result = $this->graph($domain, $settings['admin_token'], self::DELETE, compact('id'))['channelDelete'] ?? [];
                abort_unless(($result['userErrors'] ?? null) === [] && ($result['deletedId'] ?? null) === $id, 502);
            }
            $this->clearConnection($row, $launch, false);
        });
        cache()->forget('mm-shopify-disconnect:'.hash('sha256', $handle));
    }

    public function revoke(string $domain, string $shopId, int $triggeredAt, bool $redact): void
    {
        DB::transaction(function () use ($domain, $shopId, $triggeredAt, $redact): void {
            $launch = Setting::lockForUpdate()->find(1);
            $row = $this->installation($domain)->lockForUpdate()->first();
            if (! $row || ($row->payload['shop_gid'] ?? null) !== 'gid://shopify/Shop/'.$shopId || $row->payload['installed_at'] > $triggeredAt) {
                return;
            }
            if (in_array($row->status, ['preview', 'connected'], true)) {
                // A replayed, signed uninstall body can refer to a prior installation of the same shop.
                $data = $row->payload;
                $token = $data['access_token'];
                if ($data['expires_at'] <= now()->timestamp && $data['refresh_expires_at'] > now()->timestamp) {
                    $next = $this->exchange($domain, ['grant_type' => 'refresh_token', 'refresh_token' => $data['refresh_token']], true);
                    if ($next) {
                        $row->update(['payload' => [...$data, ...$next]]);
                    }
                    $token = $next['access_token'] ?? null;
                }
                if ($token && $this->graph($domain, $token, self::IDENTITY, [], true) !== null) {
                    return;
                }
            }
            $this->clearConnection($row, $launch, $redact);
        });
    }

    private function clearConnection(Operation $row, ?Setting $launch, bool $redact): void
    {
        $enabled = $launch?->readiness['live_shopify_installations'] ?? [];
        if ($row->kind === 'mm_direct_store_install') {
            // Reinstalling a revoked shop must never reactivate the prior merchant's choices.
            $draft = Operation::where('kind', 'mm_bring_draft')->where('subject_id', $row->subject_id)->lockForUpdate()->first();
            if (($draft?->payload['type'] ?? null) === 'shopify' && ($draft->payload['install_id'] ?? null) === $row->id) {
                $draft->delete();
            }
            $selections = ChannelVariant::where('channel_installation_id', $row->id);
            if ($redact) {
                $selections->delete();
            } else {
                $selections->update(['visible' => false, 'snapshot' => null]);
            }
        }
        if (in_array((int) $row->id, $enabled, true)) {
            $launch->update(['readiness' => [...$launch->readiness,
                'live_shopify_installations' => array_values(array_diff($enabled, [$row->id])),
                'launch_version' => 1 + ($launch->readiness['launch_version'] ?? 0)]]);
        }
        if ($redact) {
            $row->delete();
        } else {
            $row->update(['status' => 'revoked', 'payload' => array_intersect_key($row->payload, array_flip(['shop_gid', 'installed_at']))]);
        }
    }
}
