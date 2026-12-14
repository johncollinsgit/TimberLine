<nav class="list" aria-label="{{ $areas[$area] }}">
    @foreach($choices as $id => $choice)
        <a href="{{ $link($area, $id) }}#record" @if($id === $key) aria-current="page" @endif>
            <strong>{{ $choice['title'] }}</strong>
            <span class="tag {{ $choice['complete'] ? 'done' : ($choice['blocked'] ? 'hold' : '') }}">
                {{ $choice['complete'] ? 'Checked' : ($choice['blocked'] ? 'Blocked' : ($daily ? 'Due' : 'Open')) }}
            </span>
            @if($daily)
                <small>{{ $queues[$id][0] ?? 'Manual' }} · {{ $queues[$id][1] }}</small>
            @elseif(! $choice['complete'])
                <small>Next · {{ $envs[$choice['next']] }}</small>
            @endif
        </a>
    @endforeach
</nav>
<p>{{ $daily ? 'Counts flag records for review. Repeat the review each day and when counts change.' : 'Every listed environment needs its own evidence. Deferred work stays open.' }}</p>
