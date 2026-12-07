@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', 'Connected store products')
@section('content')
<div class="page-shell">
    <a class="back-link" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">← Maker workspace</a>
    <h1>Connected store products</h1>
    <p>Choose retail variants to show in the shop and on your maker page. Shoppers check out at your store. Your store handles payment, shipping and returns.</p>
    @if(session('status'))<p role="status" class="notice">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <section class="panel"><h2>Shared variants</h2>
        @forelse($selected as $item)
            <form method="post" action="{{ route('marketplace.public.selected-catalog.remove', [$maker->id, $item->id]) }}">@csrf @method('DELETE')
                <p><strong>{{ $item->title ?: 'Variant '.$item->variant_id }}</strong> {{ $item->snapshot['option'] ?? '' }}
                    · {{ $item->visible && $item->checked_at?->greaterThanOrEqualTo(now()->subHour()) ? 'Shared' : 'Awaiting source confirmation' }}</p>
                <button class="button compact secondary">Remove variant</button>
            </form>
        @empty <p>You haven’t shared any store variants.</p>
        @endforelse
        {{ $selected->links() }}
        @if($selected->total())
            <form method="post" action="{{ route('marketplace.public.selected-catalog.updates', $maker->id) }}">@csrf
                <label class="check"><input type="checkbox" name="updates" value="1" required>Allow this Shopify store to notify Markets &amp; Makers when product or stock details change.</label>
                <button class="button compact secondary">Enable or verify updates</button>
            </form>
        @endif
    </section>
    <section class="panel"><h2>Choose from Shopify</h2>
        @if($state)<p>{{ $state }}</p>@endif
        @if($page)
            @forelse($page['variants'] as $variant)
                <form method="post" action="{{ route('marketplace.public.selected-catalog.select', $maker->id) }}">@csrf
                    <input type="hidden" name="variant" value="{{ $variant['legacyResourceId'] }}">
                    <label class="check"><input type="checkbox" name="share" value="1" required>Share {{ $variant['product']['title'] }} · {{ $variant['title'] }} with current photo, price and availability.</label>
                    <button class="button compact">Share variant</button>
                </form>
            @empty <p>No published variants on this page.</p>
            @endforelse
            @if($page['next'])<a class="text-link" href="{{ route('marketplace.public.selected-catalog', ['id'=>$maker->id, 'after'=>$page['next']]) }}">Next variants →</a>@endif
        @endif
    </section>
</div>
@endsection
