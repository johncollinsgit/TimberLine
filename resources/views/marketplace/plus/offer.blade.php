@php($rate = $rate ?? '$'.number_format($policy['plus_cents'] / 100, $policy['plus_cents'] % 100 ? 2 : 0))
<h1 id="plus-title">{{ match (true) {
    $resume ?? false => 'Finish setting up Maker Plus',
    $renew ?? false => 'Keep your market tools.',
    default => 'Find markets. Apply faster.',
} }}</h1>
<ul class="mplus-list">
    <li>@include('marketplace.plus.tool-icon', ['icon'=>'markets']) Compare booth fees &amp; deadlines</li>
    <li>@include('marketplace.plus.tool-icon', ['icon'=>'tracker']) Track applications &amp; get alerts</li>
    <li>@include('marketplace.plus.tool-icon', ['icon'=>'notes']) Read tips from past vendors</li>
    @if(config('marketplace.applications', false))
        @php($assistantLabel = app(\App\Services\Marketplace\ApplicationQuestionMapper::class)->enabled() ? 'AI application assistant' : 'Reuse answers on links and PDFs')
        <li>
            @if(!empty($applicationPreview))
                <details class="mplus-sample" data-plus-sample>
                    <summary>
                        @include('marketplace.plus.tool-icon', ['icon'=>'assistant'])
                        <span>{{ $assistantLabel }}</span>
                        <span class="mplus-try">Preview @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</span>
                    </summary>
                    <div>
                        <strong>Sample application</strong>
                        <dl>
                            @foreach(['name' => 'Shop', 'city' => 'Town', 'statement' => 'What you make'] as $key => $label)
                                @if(filled($applicationPreview[$key] ?? null))
                                    <dt>{{ $label }}</dt>
                                    <dd>{{ \Illuminate\Support\Str::limit($applicationPreview[$key], 140) }}</dd>
                                @endif
                            @endforeach
                        </dl>
                        <p>Plus matches your answers to questions on a link or PDF. You review and submit.</p>
                    </div>
                </details>
            @else
                @include('marketplace.plus.tool-icon', ['icon'=>'assistant']) {{ $assistantLabel }}
            @endif
        </li>
    @endif
</ul>
<div class="mplus-price">
    <p class="mplus-rate"><strong>{{ $rate }}</strong> per shop per month, <span>plus applicable tax.</span></p>
    <p class="mplus-tax">No trial. Stripe calculates tax for your billing address.</p>
</div>
