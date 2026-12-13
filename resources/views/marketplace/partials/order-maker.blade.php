@if($maker?->status === 'approved' && $maker->slug)
    <a class="order-maker-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">{{ $maker->name }}</a>
@else
    <span>{{ $maker?->name ?? 'Previous maker' }}</span>
@endif
