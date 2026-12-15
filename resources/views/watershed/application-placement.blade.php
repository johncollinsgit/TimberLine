@php
    $placement = app(\App\Services\Watershed\WatershedPlacement::class);
    $gradeLabel = fn ($grade) => match ((int) $grade) {
        -2 => 'Nursery age',
        -1 => 'Preschool',
        0 => 'Kindergarten',
        default => 'Grade '.$grade,
    };
    $decisionPending = $reviewable && in_array($child['placement_status'], ['pending', 'declined'], true);
    $birthday = $child['birthday'] ?? null;
    $assessment = $placement->assess($birthday, $term->school_year);
    $age = $assessment['age'] ?? null;
    $classRanges = [
        'nursery' => 'under age 3',
        'kinder' => 'age 3 through kindergarten',
        'lower' => 'grades 1–3',
        'upper' => 'grades 4–'.$maximum,
    ];
@endphp
<div class="notice" style="margin:12px 0;{{ $decisionPending ? 'background:#fff7e5;border:1px solid #e2bf76' : '' }}">
    <p><strong>{{ $child['name'] }}</strong> @if ($birthday) · Born {{ $birthday }} @endif · {{ $classes[$child['class']] }} · {{ $gradeLabel($child['grade']) }}</p>
    @if ($age !== null && $birthday > $assessment['cutoff'])
        <p class="quiet">Born after the September 1, {{ $term->school_year }} cutoff</p>
    @elseif ($age !== null)
        <p class="quiet">Age {{ $age }} at the September 1, {{ $term->school_year }} cutoff</p>
    @endif

    @if ($child['exception'])
        @if ($child['placement_status'] === 'declined')
            <p><strong>Recommended placement awaiting leadership approval</strong></p>
        @elseif ($decisionPending)
            <p><strong>Outside recommended placement · Review required</strong></p>
        @elseif (($child['placement_decision'] ?? null) === 'recommended')
            <p><strong>Leadership assigned the recommended placement</strong></p>
        @elseif ($child['placement_status'] === 'approved')
            <p><strong>Placement exception approved</strong></p>
        @else
            <p><strong>Outside recommended placement</strong></p>
        @endif
        <dl style="margin:10px 0">
            <div><dt><strong>Requested</strong></dt><dd>{{ $classes[$child['requested_class'] ?? $child['class']] }} ({{ $classRanges[$child['requested_class'] ?? $child['class']] }}) · {{ $gradeLabel($child['requested_grade'] ?? $child['grade']) }}</dd></div>
            <div><dt><strong>Recommended</strong></dt><dd>{{ $classes[$child['suggested_class']] }} ({{ $classRanges[$child['suggested_class']] }}) · {{ $gradeLabel($child['suggested_grade']) }}</dd></div>
        </dl>
        @if (filled($child['reason'] ?? null))
            <p><strong>Parent’s reason</strong> {{ $child['reason'] }}</p>
        @endif
        @if (filled($child['leadership_note'] ?? null))
            <p><strong>Leadership note</strong> {{ $child['leadership_note'] }}</p>
        @endif
    @else
        <p class="quiet">Matches recommended placement</p>
    @endif

    @if ($decisionPending)
        <form method="post" action="{{ $actionUrl('approve-placement') }}">
            @csrf
            <input type="hidden" name="application_id" value="{{ $application['id'] }}">
            <input type="hidden" name="version" value="{{ $application['version'] }}">
            <input type="hidden" name="player_id" value="{{ $child['player_id'] }}">
            <label>Placement note <textarea name="reason" maxlength="2000"></textarea></label>
            <button>Approve requested placement</button>
            <button formaction="{{ $actionUrl('decline-placement') }}">Use {{ $classes[$child['suggested_class']] }}</button>
            <p class="quiet">Leadership’s placement decision is final. The family is approved once every placement is resolved.</p>
        </form>
    @endif

    @foreach ($application['releases']->where('player_id', $child['player_id']) as $release)
        <p><a href="{{ route('watershed.release', ['id' => $release->id, 'tenant' => $tenant->slug]) }}">Signed release · {{ $release->signed_at }}</a></p>
    @endforeach
</div>
