@php
    $rate = $rate ?? '$'.number_format($policy['plus_cents'] / 100, $policy['plus_cents'] % 100 ? 2 : 0);
    $answers = count($applicationPreview ?? []);
@endphp
<h1 id="plus-title">{{ match (true) {
    $resume ?? false => 'Finish setting up Maker Plus',
    $renew ?? false => 'Keep your market tools.',
    $answers > 0 => 'Your next application',
    default => 'Find markets. Apply faster.',
} }}</h1>
<ul class="mplus-list">
    @unless($answers)
        <li>@include('marketplace.plus.tool-icon', ['icon'=>'markets']) Compare booth fees &amp; deadlines</li>
        <li>@include('marketplace.plus.tool-icon', ['icon'=>'tracker']) Track applications &amp; get alerts</li>
        <li>@include('marketplace.plus.tool-icon', ['icon'=>'notes']) Read tips from past vendors</li>
    @endunless
    @if(config('marketplace.applications', false))
        @php($assistantLabel = app(\App\Services\Marketplace\ApplicationQuestionMapper::class)->enabled() ? 'AI application assistant' : 'Reuse answers on links and PDFs')
        <li>
            @if($answers)
                <details class="mplus-sample" data-plus-sample>
                    <summary>
                        @include('marketplace.plus.tool-icon', ['icon'=>'assistant'])
                        <span class="mplus-ready-answers">
                            <strong>{{ $answers }} {{ $answers === 1 ? 'answer' : 'answers' }} ready to reuse</strong>
                            <span>{{ $assistantLabel }}</span>
                        </span>
                        <span class="mplus-try">Preview @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</span>
                    </summary>
                    <div>
                        <dl>
                            @foreach(['name' => 'Shop', 'city' => 'Town', 'statement' => 'What you make'] as $key => $label)
                                @if(filled($applicationPreview[$key] ?? null))
                                    <dt>{{ $label }}</dt>
                                    <dd>{{ \Illuminate\Support\Str::limit($applicationPreview[$key], 140) }}</dd>
                                @endif
                            @endforeach
                        </dl>
                    </div>
                </details>
            @else
                @include('marketplace.plus.tool-icon', ['icon'=>'assistant']) {{ $assistantLabel }}
            @endif
        </li>
    @endif
    @if($answers)
        <li>@include('marketplace.plus.tool-icon', ['icon'=>'tracker']) Booth fees and deadline alerts</li>
    @endif
</ul>
<div class="mplus-price">
    @if($paused ?? false)
        <p class="mplus-paused" role="status">Plus signup is paused. You can still apply for free.</p>
    @endif
    @if(isset($previewArea) && $billing['can_checkout'])
        @include('marketplace.plus.included', ['billedShop' => $maker->name])
    @endif
    <p class="mplus-rate"><strong>{{ $rate }}</strong> per shop per month, <span>plus applicable tax.</span></p>
    <p class="mplus-terms">No trial. Cancel anytime.</p>
</div>
