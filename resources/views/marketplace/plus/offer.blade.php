@php($rate = $rate ?? '$'.number_format($policy['plus_cents'] / 100, $policy['plus_cents'] % 100 ? 2 : 0))
<h1 id="plus-title">{{ ($renew ?? false) ? 'Keep your market tools.' : 'Find your next market.' }}</h1>
<ul class="mplus-list">
    <li>@include('marketplace.plus.tool-icon', ['icon'=>'markets']) Find nearby markets</li>
    <li>@include('marketplace.plus.tool-icon', ['icon'=>'booth']) See fees & deadlines</li>
    <li>@include('marketplace.plus.tool-icon', ['icon'=>'notes']) Read what makers say</li>
    <li>@include('marketplace.plus.tool-icon', ['icon'=>'tracker']) Track applications privately & get alerts</li>
    @if(config('marketplace.applications', false))
        <li>@include('marketplace.plus.tool-icon', ['icon'=>'assistant'])
            @if(app(\App\Services\Marketplace\ApplicationQuestionMapper::class)->enabled())
                AI application assistant
            @else
                Reuse answers on links and PDFs
            @endif
        </li>
    @endif
</ul>
<p class="mplus-rate"><strong>{{ $rate }}</strong> per shop per month, <span>plus applicable tax.</span> No trial.</p>
