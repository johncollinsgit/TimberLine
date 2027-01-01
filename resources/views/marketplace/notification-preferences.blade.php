@extends('marketplace.layout')
@section('title', 'Alert settings')
@push('head')
<style>
    .mb-alert-preferences{max-width:650px;margin:0 auto;padding:20px clamp(14px,4vw,30px) 30px}
    .mb-alert-preferences .alert-heading,.mb-alert-preferences .alert-row{display:flex;align-items:center;justify-content:space-between;gap:10px}
    .mb-alert-preferences h1{font-size:clamp(25px,5vw,36px);line-height:1.15;margin:0}
    .mb-alert-preferences h2{font:650 17px/1.3 var(--sans);margin:0}
    .mb-alert-preferences .alert-heading{margin-bottom:14px}
    .mb-alert-preferences .alert-card{background:#fffefa;border:1px solid var(--line);border-radius:14px;padding:12px;margin-bottom:10px}
    .mb-alert-preferences .alert-row + .alert-row{border-top:1px solid var(--line);padding-top:8px;margin-top:8px}
    .mb-alert-preferences .alert-row > :first-child{min-width:0;overflow-wrap:anywhere}
    .mb-alert-preferences p{font-size:14px;margin:4px 0 0;line-height:1.4}
    .mb-alert-preferences form{margin:0;flex:none}
    .mb-alert-preferences .button{min-height:44px;font-size:14px;padding:7px 12px;border-radius:9px;text-align:center}
    .mb-alert-preferences .alert-result{padding:8px 10px;border-radius:9px;background:#e9f1e7;margin:0 0 10px}
    .mb-alert-preferences .muted-list{list-style:none;margin:6px 0 0;padding:0}
    .mb-alert-preferences .alert-video-name{font-weight:650}
    .mb-alert-preferences .alert-settings-back{margin-top:4px}
    @media(max-width:360px){
        .mb-alert-preferences .alert-heading .button,.mb-alert-preferences form .button{font-size:13px;padding-inline:8px}
    }
</style>
@endpush
@section('content')
<div class="mb-alert-preferences">
    <header class="alert-heading">
        <h1>Alert settings</h1>
        <a class="button secondary" href="{{ route('marketplace.public.account.notifications') }}">Notifications</a>
    </header>
    @if(session('video_alerts_result'))
        <p class="alert-result" role="status">{{ session('video_alerts_result') }}</p>
    @endif
    @if($id)
        @if($video)
            <section class="alert-row alert-card" aria-label="Alerts for this video">
                <div>
                    <h2>{{ $video->title }}</h2>
                    @if($identity->video_notices_muted_at)
                        <p>All video alerts are off</p>
                        @if($videoMuted)<p>This video is also muted</p>@endif
                    @else
                        <p>{{ $videoMuted ? 'Muted for this video' : 'Video alerts on' }}</p>
                    @endif
                </div>
                @if($videoMuted || !$identity->video_notices_muted_at)
                    <form method="post" action="{{ route('marketplace.public.account.notifications.video-alerts') }}">
                        @csrf
                        <input type="hidden" name="video" value="{{ $video->id }}">
                        <input type="hidden" name="view" value="video">
                        <button class="button {{ $videoMuted ? 'secondary' : '' }}" name="enabled" value="{{ $videoMuted ? 1 : 0 }}">{{ $videoMuted ? 'Unmute this video' : 'Mute this video' }}</button>
                    </form>
                @endif
            </section>
        @else
            <p class="alert-card">This video is unavailable.</p>
        @endif
        <a class="button secondary alert-settings-back" href="{{ route('marketplace.public.account.notifications.preferences') }}">All alert settings</a>
    @else
        <section class="alert-row alert-card" aria-labelledby="video-alert-title">
            <div>
                <h2 id="video-alert-title">Video alerts</h2>
                <p>{{ $identity->video_notices_muted_at ? 'Off' : 'On' }} · Video discussions</p>
            </div>
            <form method="post" action="{{ route('marketplace.public.account.notifications.video-alerts') }}">
                @csrf
                <button class="button secondary" name="enabled" value="{{ $identity->video_notices_muted_at ? 1 : 0 }}">{{ $identity->video_notices_muted_at ? 'Turn on video alerts' : 'Turn off video alerts' }}</button>
            </form>
        </section>
        @php($activityOn = app(\App\Services\Marketplace\ActivityEmails::class)->enabled($identity))
        @if(session('activity_result'))
            <p class="alert-result" role="status">{{ session('activity_result') }}</p>
        @endif
        @if($activityOn || app(\App\Services\Marketplace\MakerPlus::class)->eventEmailReady())
            <section class="alert-card" aria-labelledby="activity-title">
                <div class="alert-row">
                    <h2 id="activity-title">Activity emails</h2>
                    <form method="post" action="{{ route('marketplace.public.account.notifications.activity-email') }}">
                        @csrf
                        <button class="button secondary" aria-label="{{ $activityOn ? 'Turn off activity emails' : 'Turn on activity emails' }}" name="enabled" value="{{ $activityOn ? 0 : 1 }}">{{ $activityOn ? 'Turn off' : 'Turn on' }}</button>
                    </form>
                </div>
                <p>Shop approval, community reviews and unread messages. Private conversations stay in your inbox.</p>
            </section>
        @endif
        <section class="alert-row alert-card" aria-labelledby="market-alert-title">
            <div>
                <h2 id="market-alert-title">Market alerts</h2>
                <p>Email and text</p>
            </div>
            <a class="button secondary" aria-label="Manage market email and text alerts" href="{{ route('marketplace.public.plus.preferences') }}">Manage</a>
        </section>
        <section class="alert-card" aria-labelledby="muted-videos-title">
            <h2 id="muted-videos-title">Muted videos</h2>
            @if($muted->isEmpty())
                <p>No muted videos.</p>
            @else
                <ul class="muted-list">
                    @foreach($muted as $choice)
                        <li class="alert-row">
                            <span class="alert-video-name">{{ $choice['video']?->title ?? 'Unavailable video' }}</span>
                            <form method="post" action="{{ route('marketplace.public.account.notifications.video-alerts') }}">
                                @csrf
                                <input type="hidden" name="video" value="{{ $choice['id'] }}">
                                <input type="hidden" name="view" value="settings">
                                <button class="button secondary" name="enabled" value="1" aria-label="Unmute {{ $choice['video']?->title ?? 'unavailable video' }}">Unmute</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
            {{ $muted->links('marketplace.partials.pagination') }}
        </section>
    @endif
</div>
@endsection
