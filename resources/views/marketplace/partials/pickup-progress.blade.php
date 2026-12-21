@push('head')
<style>
.pickup-progress{background:#edf2e8;color:#263d30;border-radius:16px;padding:16px;display:grid;gap:12px;margin-block:14px}
.pickup-progress header{display:flex;align-items:center;gap:12px}
.pickup-progress svg{flex:none;width:42px;height:42px;color:#344c3b}
.pickup-progress strong,.pickup-progress span{display:block}
.pickup-progress span{font-size:.9rem;margin-top:3px;text-wrap:balance}
.pickup-progress progress{height:8px;width:100%;accent-color:#344c3b}
.pickup-progress a.button{min-height:46px;border-radius:12px;padding:10px 14px;font-weight:700;white-space:normal;text-align:center}
</style>
@endpush
<section class="pickup-progress" aria-label="Market Passport">
    <header>
        <svg aria-hidden="true" viewBox="0 0 44 44" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round">
            <circle cx="22" cy="22" r="20" stroke-dasharray="2 4"/>
            <path d="M10 19l4-7h16l4 7a4 4 0 0 1-8 0 4 4 0 0 1-8 0 4 4 0 0 1-8 0Zm3 4v8h18v-8M19 31v-5h6v5"/>
        </svg>
        <div>
            <strong>Market Passport</strong>
            <span>{{ $progress['count'] }} {{ Str::plural('pickup', $progress['count']) }} · {{ $progress['next'] ? 'Next stamp at '.$progress['next'] : 'All pickup stamps earned' }}</span>
        </div>
    </header>
    @if($progress['next'])
        <progress aria-label="Verified pickups toward your next stamp" value="{{ $progress['count'] }}" max="{{ $progress['next'] }}"></progress>
    @endif
    @if(!empty($shopAgain))
        <a class="button" href="{{ route('marketplace.public.account.shop-again', $order->id) }}">Shop again</a>
    @elseif($shop = $progress['maker'])
        <a class="button" href="{{ route('marketplace.public.maker', $shop->slug) }}">Shop {{ $shop->name }} again</a>
    @else
        <a class="button" href="{{ route('marketplace.public.account') }}#market-passport">View my Passport</a>
    @endif
</section>
