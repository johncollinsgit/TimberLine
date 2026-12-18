<input type="hidden" name="agreement_digest" value="{{ \App\Services\Marketplace\ChannelAgreement::digest() }}">
<input type="hidden" name="agreement_store" value="{{ $domain }}">
<label style="display:flex;align-items:flex-start;gap:.65rem;line-height:1.45;text-align:left">
    <input type="checkbox" required name="data_agreement" value="1" style="flex:0 0 1.15rem;width:1.15rem;height:1.15rem;min-height:0;margin:.16rem 0 0">
    <span>I am authorized to represent this store. I have reviewed and accept the
        <a class="text-link" href="{{ route('marketplace.public.channel.agreement') }}" target="_blank" rel="noopener noreferrer">Markets &amp; Makers merchant data agreement</a>
        for <strong>{{ $domain }}</strong>.</span>
</label>
@error('data_agreement')<p role="alert">{{ $message }}</p>@enderror
