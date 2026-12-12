<fieldset class="co-vendor" data-vendor>
    @if($id)
        <legend>{{ $vendors[$id] ?? 'Previous vendor' }} · #{{ $id }}</legend>
        @unless(isset($vendors[$id]))<p>Only payments on the recorded balance can change for a former vendor.</p>@endunless
        <input type="hidden" name="vendors[{{ $index }}][maker_id]" value="{{ $id }}">
    @else
        <legend>Vendor</legend>
        <label>Confirmed maker
            <select name="vendors[{{ $index }}][maker_id]">
                <option value="">Choose a maker</option>
                @foreach($vendors as $vendorId => $name)
                    <option value="{{ $vendorId }}" @selected($restore && old("vendors.$index.maker_id") === (string)$vendorId)>{{ $name }} · #{{ $vendorId }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <div class="co-amounts">
        @foreach(\App\Services\Marketplace\MarketCloseout::PAYMENTS as $key => $label)
            @if($key === 'opening' && $previous)
                <div class="co-opening" data-carried="{{ $row['opening'] ?? 0 }}">Carried due <b>{{ $money($row['opening'] ?? 0) }}</b></div>
            @else
                @include('marketplace.closeout.amount', [
                    'label' => $maker ? (['cash' => 'Received in drawer', 'other' => 'Received another way'][$key] ?? $label) : $label,
                    'inputKey' => "vendors.$index.$key", 'inputName' => "vendors[$index][$key]",
                    'amount' => isset($row[$key]) ? $decimal($row[$key]) : '',
                ])
            @endif
        @endforeach
    </div>
    <div class="co-balance"><span>{{ $maker ? 'Received' : 'Paid' }} <strong data-paid>{{ $money($row['paid'] ?? 0) }}</strong></span><span>Still owed <strong data-due>{{ $money($row['due'] ?? $row['opening'] ?? 0) }}</strong></span></div>
    @if(!$id)<button type="button" class="text-link" data-clear hidden>Clear this row</button>@endif
</fieldset>
