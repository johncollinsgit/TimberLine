<?php

namespace App\Services\Marketplace;

use Illuminate\Http\Client\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Retain request identifiers for support without keeping Stripe response bodies. */
final class MakerPayoutProviderFailure extends HttpException
{
    public function __construct(string $step, Response $response)
    {
        parent::__construct(502);

        $this->diagnostic = array_filter([
            'step' => $step,
            'stripe_status' => $response->status(),
            'stripe_error_code' => $this->identifier($response->json('error.code'), '/\A[a-z][a-z0-9_]{0,79}\z/'),
            'stripe_request_id' => $this->identifier($response->header('Request-Id'), '/\Areq_[a-zA-Z0-9]{1,64}\z/'),
        ]);
    }

    public readonly array $diagnostic;

    private function identifier(mixed $value, string $pattern): ?string
    {
        return is_string($value) && preg_match($pattern, $value) ? $value : null;
    }
}
