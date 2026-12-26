@if($billing['can_manage'])
    <form method="post" action="{{ route('marketplace.public.plus.portal', $maker->id) }}">
        @csrf
        <button class="button secondary">Manage billing</button>
    </form>
@else
    <small>The subscribing owner can manage billing.</small>
@endif
