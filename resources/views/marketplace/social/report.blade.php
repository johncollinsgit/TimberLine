@php
    $reportLabel = match ($reportKind) {
        'maker' => 'business',
        'person' => 'profile',
        'entry' => !empty($commentReport) ? 'comment' : 'post',
        default => $reportKind,
    };
    $reportUrl = $reportKind === 'entry'
        ? route('marketplace.public.community.report', $reportId)
        : route('marketplace.public.social.report', [$reportKind, $reportId]);
@endphp
<details class="community-compose report-concern{{ ($compactReport ?? false) ? ' story-report' : '' }}">
    <summary>@if($compactReport ?? false)<span aria-hidden="true">&bull;&bull;&bull;</span><span class="sr-only">Report this {{ $reportLabel }}</span>@else Report this {{ $reportLabel }} @endif</summary>
    <form class="stack" method="post" action="{{ $reportUrl }}">@csrf
        <label>What’s the issue?
            <select name="topic">
                <option value="">Other concern</option>
                @foreach(\App\Services\Marketplace\CommunityReports::TOPICS as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>What should we review?
            <textarea required name="reason" maxlength="250" rows="3" placeholder="{{ $reportKind === 'video' ? 'Include a timestamp if useful.' : 'Describe what happened.' }}"></textarea>
        </label>
        <small>Reports go to moderators. Leave out contact and payment details.</small>
        <button class="button secondary compact">Send report</button>
    </form>
</details>
