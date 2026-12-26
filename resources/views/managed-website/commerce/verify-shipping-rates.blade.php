<details class="rounded-2xl border bg-white px-5 py-3">
    <summary class="cursor-pointer py-3 font-semibold text-emerald-900">Check {{ $policy['mode'] }} shipping rates</summary>
    <p class="text-sm text-zinc-600">Send one item’s package details and a US address to EasyPost. This won’t buy postage or open checkout.</p>
    @if($rateVariants->isEmpty())
        <p class="my-3 text-sm">Choose an active, in-stock physical product after adding it to your store.</p>
    @else
        <form method="POST" action="{{ route('managed-website.commerce.shipping.verify-rates', ['tenant' => $tenant->slug]) }}"
            class="my-4 grid gap-3 text-sm font-semibold sm:grid-cols-2">
            @csrf
            <input type="hidden" name="expected_mode" value="{{ $policy['mode'] }}">
            <label class="min-w-0 sm:col-span-2">Product
                <select required name="variant_id" class="mt-1 block min-h-11 w-full rounded-lg border-zinc-300">
                    @foreach($rateVariants as $variant)
                        <option value="{{ $variant->id }}">{{ $variant->product->title }} · {{ $variant->title }}</option>
                    @endforeach
                </select>
            </label>
            @foreach(['name' => 'Recipient', 'phone' => 'Phone for FedEx', 'street1' => 'Street address', 'street2' => 'Unit (optional)', 'city' => 'City', 'state' => 'State code', 'zip' => 'ZIP code'] as $key => $label)
                <label class="min-w-0">{{ $label }}
                    <input type="{{ $key === 'phone' ? 'tel' : 'text' }}" name="destination[{{ $key }}]"
                        maxlength="{{ ['phone' => 40, 'city' => 120, 'state' => 2, 'zip' => 10][$key] ?? 190 }}"
                        @required(!in_array($key, ['phone', 'street2'], true)) class="mt-1 block min-h-11 w-full rounded-lg border-zinc-300">
                </label>
            @endforeach
            <label class="min-w-0">Address type
                <select name="destination[residential]" class="mt-1 block min-h-11 w-full rounded-lg border-zinc-300">
                    <option value="1">Residential</option>
                    <option value="0">Business</option>
                </select>
            </label>
            <button type="submit" class="min-h-11 rounded-xl bg-emerald-900 px-4 py-2 text-white sm:col-span-2">Check {{ $policy['mode'] }} rates</button>
        </form>
    @endif
</details>
