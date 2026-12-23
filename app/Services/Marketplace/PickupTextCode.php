<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** One requested code only. Sending or receiving it never subscribes a number. */
final class PickupTextCode
{
    private const SESSION = 'pickup_text_code';

    private static function key(string $fingerprint): string
    {
        return 'mm-pickup-number:'.$fingerprint;
    }

    public static function stop(string $fingerprint): void
    {
        Cache::forget(self::key($fingerprint));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['pickup_phone' => $message]);
    }

    public function send(Request $request, Identity $member, string $input): void
    {
        $digits = preg_replace('/[\s().-]+/', '', $input);
        if (! preg_match('/^(?:\+?1)?([2-9]\d{2}[2-9]\d{6})$/D', $digits, $matches)) {
            $this->fail('Enter a 10-digit US mobile number.');
        }
        $number = '+1'.$matches[1];
        $fingerprint = hash_hmac('sha256', $number, config('app.key'));
        $memberKey = 'mm-pickup-member:'.$member->id;
        if (! Cache::add($memberKey.':cooldown', true, 45)) {
            $this->fail('Wait 45 seconds before requesting another code.');
        }
        foreach ([$memberKey => 5, self::key($fingerprint).':limit' => 5, 'mm-pickup-hour' => 100] as $key => $limit) {
            if (RateLimiter::increment($key, 3600) > $limit) {
                $this->fail('Code requests are paused. Try again in an hour.');
            }
        }
        if ($number === config('marketplace.support_phone') || DB::table('marketplace_alert_phones')
            ->whereNotNull('phone')->where(fn ($q) => $q->where('identity_id', $member->id)->orWhere('phone_hash', $fingerprint))->exists()) {
            $this->fail('This number can’t be connected here. Check your text settings or use another number.');
        }
        if (! Cache::add(self::key($fingerprint).':cooldown', true, 45)) {
            $this->fail('Wait 45 seconds before requesting another code.');
        }

        $id = (string) Str::uuid();
        $code = (string) random_int(100000, 999999);
        $expires = now()->addMinutes(10);
        $hash = hash_hmac('sha256', $id.':'.$code, config('app.key'));
        Cache::put(self::key($fingerprint), $id, $expires);
        Cache::put($memberKey, $id, $expires);
        $challenge = ['member' => $member->id, 'fingerprint' => $fingerprint, 'ending' => substr($number, -4),
            'number' => Crypt::encryptString($number), 'id' => $id, 'hash' => $hash, 'expires' => $expires->timestamp];
        $request->session()->put(self::SESSION, $challenge);

        $body = MarketplaceMailBrand::name()." pickup texts: Your code is $code. Expires in 10 minutes. Don't share it. Reply STOP to opt out.\n\n@".config('marketplace.host')." #$code";
        app(MarketplaceEventAlerts::class)->memberText($member->id, 'pickup-code:'.$id, $number, $body, pickup: true);
        if (! $this->pending($request, $member)) {
            $request->session()->forget(self::SESSION);
            $this->fail('We couldn’t send your code. Check your phone number or try later.');
        }
    }

    public function pending(Request $request, Identity $member): ?string
    {
        $data = $request->session()->get(self::SESSION);
        if (! $data || $data['member'] !== $member->id || $data['expires'] <= now()->timestamp
            || Cache::get(self::key($data['fingerprint'])) !== $data['id']
            || Cache::get('mm-pickup-member:'.$member->id) !== $data['id']
            || ! DB::table('marketplace_alert_deliveries')->where('identity_id', $member->id)
                ->where('delivery_key', 'pickup-code:'.$data['id'])->whereIn('state', ['accepted', 'delivered', 'unknown'])->exists()) {
            return null;
        }

        return $data['ending'];
    }

    public function confirm(Request $request, Identity $member, string $code): void
    {
        $data = $request->session()->get(self::SESSION);
        if (! $this->pending($request, $member)) {
            $this->fail('That code is no longer active. Request a new code.');
        }
        $tries = RateLimiter::increment('mm-pickup-tries:'.$data['id'], 600);
        $matches = hash_equals($data['hash'], hash_hmac('sha256', $data['id'].':'.$code, config('app.key')));
        if ($tries > 5 || (! $matches && $tries === 5)) {
            $request->session()->forget(self::SESSION);
            $this->fail('Too many attempts. Request a new code.');
        }
        if (! $matches) {
            $this->fail('Check the six digits in your latest text.');
        }

        DB::transaction(function () use ($member, $request, $data) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            $phones = DB::table('marketplace_alert_phones');
            $connected = (clone $phones)->where('identity_id', $member->id)->lockForUpdate()->first();
            if ($connected?->phone || (clone $phones)->where('phone_hash', $data['fingerprint'])->exists() || ! $this->pending($request, $member)) {
                $this->fail('Your phone settings changed. Review them and try again.');
            }
            $phones->updateOrInsert(['identity_id' => $member->id], [
                'phone' => $data['number'], 'phone_hash' => $data['fingerprint'], 'consented_at' => now(),
                'challenge_hash' => null, 'challenge_expires_at' => null,
                'events_at' => null, 'pickups_at' => null, 'deliveries_at' => null, 'cancellations_at' => null,
            ]);
            $plus = app(MakerPlus::class);
            $plus->updateTexts($member->id, $plus->textSettings($member->id)['revision'], ['pickups'], verifiedPickup: true);
            Cache::forget('mm-pickup-member:'.$member->id);
        });
        $request->session()->forget(self::SESSION);
    }
}
