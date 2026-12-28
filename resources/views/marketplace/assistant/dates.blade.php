@php($openDates = collect($dates)->filter(fn($date)=> $date['external'] && !$date['closed'] && !$date['official']))
@if($openDates->count() || $chosen)
    <details class="ap-fold" @if(count($chosen)) open @endif>
        <summary>Link market dates ({{ count($chosen) }})</summary>
        <input type="search" data-date-search placeholder="Search dates" aria-label="Search available market dates">
        <div class="ap-calendar">
            @foreach($openDates->sortByDesc(fn($row)=>in_array($row['market']->id,$chosen)) as $id=>$row)
                <label class="form-choice"><input type="checkbox" name="dates[]" value="{{ $id }}" @checked(in_array($id,$chosen))>
                    <span>{{ $row['label'] }}
                        @if($row['cost'])<small>{{ $row['cost'] }}</small>@endif
                        @if($row['conflict'])<small class="ap-warn">Overlaps {{ $row['conflict'] }}</small>@endif
                    </span>
                </label>
            @endforeach
        </div>
    </details>
@endif
