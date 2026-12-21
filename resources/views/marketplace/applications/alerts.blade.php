@if($alerts && ($alerts['emailReady'] || $alerts['textReady'] || $alerts['email'] || $alerts['text']))
    @if($manage)
        <form class="mb-alert-form" action="{{ route('marketplace.public.applications.alerts', [$market->id, $maker->id]) }}" method="post">
            @csrf
    @endif
    <fieldset class="full mb-application-alerts">
        <legend>Application updates</legend>
        <input type="hidden" name="alert_revision" value="{{ $alerts['revision'] }}">
        @php($keep = old('alert_revision') === $alerts['revision'])
        <div>
            @if($alerts['emailReady'] || $alerts['email'])
                <label class="check"><input type="checkbox" name="alert_email" value="1" @checked($keep ? old('alert_email') : $alerts['email'])> Email me</label>
            @endif
            @if($alerts['textReady'] || $alerts['text'])
                @if($alerts['ending'])
                    <label class="check"><input type="checkbox" name="alert_text" value="1" @checked($keep ? old('alert_text') : $alerts['text'])> Text · •••• {{ $alerts['ending'] }}</label>
                @else
                    <a class="button compact secondary" href="{{ route('marketplace.public.plus.preferences') }}" target="_blank" rel="noopener">Set up event texts</a>
                @endif
            @endif
        </div>
        <small>Only for this application. Your inbox stays on.</small>
        @if($alerts['ending'] && ($alerts['textReady'] || $alerts['text']))
            <small>Message and data rates may apply. Reply STOP to unsubscribe.</small>
        @endif
    </fieldset>
    @if($manage)
            <button class="button compact secondary">Save alerts</button>
        </form>
    @endif
@endif
