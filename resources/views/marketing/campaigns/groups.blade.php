@foreach($campaign->groups as $group)
    <a class="cm-link block" href="{{ route('marketing.groups.show', [$group, 'campaign' => $campaign->id]) }}">{{ $group->name }}</a>
@endforeach
@if($campaign->segment)
    <div>Segment · {{ $campaign->segment->name }}</div>
@elseif($campaign->groups->isEmpty())
    <span class="cm-muted">{{ ($total ?? $campaign->recipients_count) ? 'Individual recipients' : 'No audience yet' }}</span>
@endif
