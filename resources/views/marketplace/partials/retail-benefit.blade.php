<section id="retail-benefit" class="panel"><h2>Everbranch Retail fee benefit</h2>
    <p>Verify the maker’s current Retail agreement to apply the {{ \App\Services\Marketplace\MarketplaceRates::labels()['retail'] }} marketplace rate. Record the subscription or agreement reference and its covered-through date.</p>
    @if($benefit = data_get($maker->private_details, 'retail_fee_benefit'))<p>Eligibility on file through {{ \Carbon\CarbonImmutable::parse($benefit['expires_at'])->setTimezone(config('marketplace.timezone'))->toFormattedDateString() }}.</p>@endif
    <form class="stack" method="post" action="{{ route('marketplace.operator.maker.retail-benefit', $maker->id) }}">@csrf
        <label>Action<select name="action"><option value="grant">Verify or renew</option><option value="revoke">End eligibility</option></select></label>
        <label>Covered through<input type="date" name="expires_on"></label>
        <label>Verification reference<input name="reference" maxlength="160" required></label><button class="button secondary">Update benefit</button>
    </form>
</section>
