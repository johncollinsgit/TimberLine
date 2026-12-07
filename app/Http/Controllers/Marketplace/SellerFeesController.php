<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceShopify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SellerFeesController extends Controller
{
    public function index(Request $request)
    {
        $input = array_replace(['price' => '30.00', 'quantity' => '1', 'plan' => 'standard'], $request->only(['price', 'quantity', 'plan']));
        $validation = Validator::make($input, [
            'price' => ['bail', 'required', 'string', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'quantity' => ['required', 'integer', 'between:1,99'],
            'plan' => ['required', 'in:standard,retail'],
        ], [
            'price.regex' => 'Enter a dollar amount with up to two decimal places, such as 30.00.',
            'quantity.between' => 'Choose between 1 and 99 items.',
        ]);
        $issues = $validation->errors();
        $estimate = null;
        $subtotal = null;
        if ($issues->isEmpty()) {
            $unitCents = MarketplaceShopify::cents($input['price']);
            $quantity = (int) $input['quantity'];
            $subtotal = $unitCents * $quantity;
            try {
                $estimate = MarketplaceRates::saleFees($unitCents, $quantity, $input['plan'] === 'retail');
            } catch (ValidationException) {
                $issues->add('price', 'The sale amount must cover the fees. Try a higher item price.');
            }
        }

        $examples = [];
        foreach ([1, 2] as $units) {
            $examples[$units] = [
                'standard' => MarketplaceRates::saleFees(3000, $units, false)['maker_cents'],
                'retail' => MarketplaceRates::saleFees(3000, $units, true)['maker_cents'],
            ];
        }

        return response()->view('marketplace.seller-fees', compact('input', 'issues', 'estimate', 'subtotal', 'examples'), $issues->isEmpty() ? 200 : 422);
    }
}
