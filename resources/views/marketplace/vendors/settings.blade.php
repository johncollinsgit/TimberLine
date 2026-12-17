<details id="reminders" class="paper" @if(request()->boolean('reminders')) open @endif>
    <summary>Offer defaults &amp; reminders · {{ $settings['schedule'] ? 'Scheduled' : 'Manual' }}</summary>
    <form class="form-grid" method="post" action="{{ route('marketplace.public.organizer.vendors.settings', $market->id) }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $settings['revision'] }}">
        <h3>For new offers</h3>
        <label>Default booth fee in USD
            <input name="fee" inputmode="decimal" placeholder="Unset" value="{{ $money($settings['fee_cents']) }}">
        </label>
        @include('marketplace.vendors.policy', ['policy' => $settings])
        <h3>Forms for this date</h3>
        <p class="vd-help">Check a form to request it on new offers. Link updates reach existing vendors too. Collect documents on your secure form site.</p>
        @foreach($forms as $code => $label)
            <div class="vd-fields">
                <label class="check"><input type="checkbox" name="forms[]" value="{{ $code }}" @checked(isset($settings['forms'][$code]))> {{ $label }}</label>
                <label><span class="vd-sr">{{ $label }} link</span><input type="url" name="links[{{ $code }}]" maxlength="1000" placeholder="https://…" value="{{ $settings['links'][$code] ?? '' }}"></label>
            </div>
        @endforeach
        <h3>Automatic reminders</h3>
        <p class="vd-help">Off until you choose times and delivery methods. Applies to all open items for this date, once per time. The payment hold takes priority over a due date, which uses 9 am market time.</p>
        <div class="inline-actions">
            @foreach(\App\Services\Marketplace\VendorNotices::TIMES as $key => $label)
                <label class="check"><input type="checkbox" name="schedule[]" value="{{ $key }}" @checked(in_array($key, $settings['schedule'], true))> {{ $label }}</label>
            @endforeach
        </div>
        <div class="inline-actions">
            <label class="check"><input type="checkbox" name="channels[]" value="inbox" @checked(in_array('inbox', $settings['channels'], true))> Maker inbox</label>
            @if($emailEnabled)<label class="check"><input type="checkbox" name="channels[]" value="email" @checked(in_array('email', $settings['channels'], true))> Email</label>@endif
        </div>
        @unless($emailEnabled)<p class="vd-help">Email delivery is off. Share a private link with outside vendors yourself.</p>@endunless
        <button class="button compact">Save date settings</button>
    </form>
</details>
