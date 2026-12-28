@if(($desk['shops'] ?? collect())->isNotEmpty())
    <h2>Shop inboxes</h2>
    @foreach($desk['shops'] as $otherShop)
        <a class="inbox-row" data-inbox-row="Shop" data-unread="{{ (int)$otherShop->unread_count }}" href="{{ route('marketplace.public.maker.audience', $otherShop->id) }}">
            <span class="ib-avatar" aria-hidden="true">@include('marketplace.partials.maker-glyph',['glyph'=>'markets'])</span>
            <strong>{{ $otherShop->name }}</strong>
            @if($otherShop->unread_count)<span class="ib-unread">{{ $otherShop->unread_count }} unread</span>@else @include('marketplace.partials.maker-glyph',['glyph'=>'next']) @endif
        </a>
    @endforeach
@endif
@if(($desk['contacts'] ?? collect())->isNotEmpty())
    <h2>Start a conversation</h2>
    @foreach($desk['contacts'] as $contactMaker)
        <a class="inbox-row" data-inbox-row="Maker" data-unread="0" href="{{ route('marketplace.public.account.maker-messages', $contactMaker->id) }}">
            <span class="ib-avatar">@include('marketplace.partials.craft-avatar',['maker'=>$contactMaker])</span>
            <strong>{{ $contactMaker->name }}</strong>
            @include('marketplace.partials.maker-glyph',['glyph'=>'audience'])
        </a>
    @endforeach
    {{ $desk['contacts']->links('marketplace.partials.pagination') }}
@endif
@if($desk['shop'] && (!$privateShop || $desk['count']))
    <details class="ib-followers" @if(request()->has('followers')) open @endif>
        <summary>{{ $desk['count'] }} {{ Str::plural('follower', $desk['count']) }}</summary>
        @forelse($desk['visible'] as $follower)
            <p>{{ $follower->public_name }}</p>
        @empty
            <p>No followers have shared their name yet.</p>
        @endforelse
        {{ $desk['visible']->links('marketplace.partials.pagination') }}
    </details>
@endif
