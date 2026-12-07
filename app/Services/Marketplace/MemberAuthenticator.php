<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;

class MemberAuthenticator
{
    public function __construct(private TwoFactorAuthenticationProvider $provider, private Google2FA $totp) {}

    public function newSecret(): string
    {
        return $this->provider->generateSecretKey(32);
    }

    public function qr(Identity $identity, #[\SensitiveParameter] string $secret): string
    {
        $uri = $this->provider->qrCodeUrl('Markets & Makers', $identity->email, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(224, 4), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($uri));
    }

    // Lock the identity first, including first enrollment when its factor row does not yet exist.
    public function locked(int $id, int $version, Closure $action): mixed
    {
        return DB::transaction(function () use ($id, $version, $action) {
            $identity = Identity::query()->whereKey($id)->where('active', true)->lockForUpdate()->firstOrFail();
            $factor = IdentityFactor::query()->whereKey($id)->lockForUpdate()->first()
                ?? new IdentityFactor(['identity_id' => $id, 'version' => 0, 'last_counter' => 0]);
            abort_unless($factor->version === $version, 403, 'Sign in again to continue.');

            return $action($identity, $factor);
        }, 3);
    }

    public function attempt(int $id): void
    {
        if (RateLimiter::increment('marketplace-authenticator:'.$id, 60) > 8) {
            abort(429, 'Wait a minute before entering another code.');
        }
    }

    public function counter(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, int $previous): int
    {
        $counter = preg_match('/^\d{6}$/D', $code)
            ? $this->totp->verifyKeyNewer($secret, $code, $previous, 1, intdiv(now()->timestamp, 30)) : false;
        if (! is_int($counter)) {
            $this->invalid();
        }

        return $counter;
    }

    public function consume(IdentityFactor $factor, #[\SensitiveParameter] string $code): void
    {
        abort_if($factor->getRawOriginal('secret') === null, 403);
        if (preg_match('/^\d{6}$/D', $code)) {
            $factor->last_counter = $this->counter($factor->secret, $code, $factor->last_counter);
        } else {
            $codes = $factor->recovery_hashes ?? [];
            $index = array_search(hash('sha256', strtolower($code)), $codes, true);
            if ($index === false) {
                $this->invalid();
            }
            unset($codes[$index]);
            $factor->recovery_hashes = array_values($codes);
        }
        $factor->save();
    }

    public function replaceCodes(IdentityFactor $factor): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = implode('-', str_split(bin2hex(random_bytes(16)), 8));
        }
        $factor->recovery_hashes = array_map(fn (string $code) => hash('sha256', $code), $codes);
        $factor->version++;
        $factor->save();

        return $codes;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['authenticator_code' => 'That code is invalid or has already been used.']);
    }
}
