<form action="{{ route('marketing.customers.update', [$profile, 'tenant' => $profile->tenant->slug]) }}" method="POST" class="grid min-w-0 gap-3 md:grid-cols-2">
    @csrf @method('PATCH')
    @foreach(['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone',
        'address_line_1' => 'Street address', 'address_line_2' => 'Address line 2', 'city' => 'City', 'state' => 'State',
        'postal_code' => 'ZIP code', 'country' => 'Country'] as $key => $label)
        <label class="grid min-w-0 gap-1 text-sm font-semibold">{{ $label }}
            <input name="{{ $key }}" type="{{ ['email' => 'email', 'phone' => 'tel'][$key] ?? 'text' }}"
                value="{{ old($key, $profile->$key) }}" class="min-h-11 min-w-0 rounded-lg border border-zinc-300 bg-white px-3 text-base font-normal">
            @error($key)<span role="alert">{{ $message }}</span>@enderror
        </label>
    @endforeach
    <label class="grid min-w-0 gap-1 text-sm font-semibold md:col-span-2">Private notes
        <textarea rows="3" name="notes" maxlength="4000" class="min-w-0 rounded-lg border border-zinc-300 px-3 py-2 text-base font-normal">{{ old('notes', $profile->notes) }}</textarea>
    </label>
    <button class="fb-btn fb-btn-primary min-h-12 md:col-span-2">Save customer</button>
</form>
