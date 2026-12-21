<?php

namespace App\Models\Marketplace;

use App\Services\ManagedWebsite\WebsiteShippingPolicyService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PickupLocation extends Model
{
    protected $table = 'marketplace_pickup_locations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tax_address' => 'array', 'active' => 'boolean'];
    }

    public function hasValidTaxAddress(): bool
    {
        return self::validTaxAddress($this->tax_address);
    }

    /** Validate both saved locations and frozen checkout addresses without changing either. */
    public static function validTaxAddress(mixed $address): bool
    {
        return is_array($address) && Validator::make(['tax_address' => $address], self::taxAddressRules(true))->passes();
    }

    public static function taxAddressRules(bool $active): array
    {
        $presence = $active ? 'required' : 'nullable';

        return [
            'tax_address' => [$presence, 'array'],
            'tax_address.line1' => [$presence, 'string', 'max:200'],
            'tax_address.line2' => ['nullable', 'string', 'max:200'],
            'tax_address.city' => [$presence, 'string', 'max:100'],
            'tax_address.state' => [$presence, 'string', Rule::in([...WebsiteShippingPolicyService::STATES, 'AS', 'GU', 'MP', 'PR', 'VI', 'AA', 'AE', 'AP'])],
            'tax_address.postal_code' => [$presence, 'regex:/^[0-9]{5}(-[0-9]{4})?$/D'],
            'tax_address.country' => [$presence, 'string', 'in:US'],
        ];
    }
}
