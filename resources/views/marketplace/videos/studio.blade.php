@extends('marketplace.layout')
@section('title', 'Maker Studio')
@section('content')
<div class="page-shell">
    <a class="back-link" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">{{ $maker->name }} workspace</a>
    <h1>{{ $maker->name }} <span>· Maker Studio</span></h1>
    @if($invited)
        <p>Upload footage and add a caption. @if($maker->videoTrustVersion())Choose Publish now to put the finished video on your maker page and in Watch.@else Submit it for editorial review to appear on your maker page and in Watch.@endif</p>
        <div class="creator-formats">
            <a href="{{ route('marketplace.public.maker.videos.new', [$maker->id, 'format' => 'short']) }}"><img src="/images/marketplace/studio.jpg" alt=""><strong>Upload a short</strong><span>Show a detail or a moment from your day.</span></a>
            <a href="{{ route('marketplace.public.maker.videos.new', [$maker->id, 'format' => 'long']) }}"><img src="/images/marketplace/retail.jpg" alt=""><strong>Upload a long video</strong><span>Share a walkthrough, interview, or full episode.</span></a>
        </div>
    @endif
    @unless($invited)
        @if($maker->status !== 'approved')<p>After your maker application is approved, request video access here.</p>
        @elseif(!empty($maker->private_details['video_access_requested']))<p role="status">Your video access request is awaiting review.</p>
        @else<form method="post" action="{{ route('marketplace.public.maker.videos.request-access', $maker->id) }}">@csrf
            <p>Request access to upload shorts and long videos for this maker page.</p><button class="button">Request video access</button>
        </form>@endif
    @endunless
    @if($invited)<p><a class="text-link" href="{{ route('marketplace.public.maker.video-catalog', $maker->id) }}">Manage your video catalog</a></p>@endif
    @if($invited)
        <details class="panel"><summary>Connect Everbranch Studio</summary>
            <form method="post" action="{{ route('marketplace.public.maker.studio.grant', $maker->id) }}">
                @csrf
                <p>A new key replaces the current desktop connection for this maker.</p>
                <label class="check"><input type="checkbox" name="submit_for_review" value="1"> Allow Studio to submit videos for editorial review</label>
                @if($maker->videoTrustVersion())<label class="check"><input type="checkbox" name="publish" value="1"> Allow Studio to publish directly to this trusted channel</label>@endif
                <button class="button secondary" type="submit">Create connection key</button>
                @if(isset($maker->private_details['studio_grant']))<button class="button secondary" name="revoke" value="1">Revoke connection</button>@endif
            </form>
        </details>
    @endif
    <div class="dashboard-list">
        @forelse($videos as $video)
            <article class="panel"><h2>
                @if($video->source_type === \App\Models\Marketplace\MakerVideo::YOUTUBE)
                    @if($video->status === 'approved')<a href="{{ route('marketplace.public.watch.show', $video->id) }}">{{ $video->title }}</a>@else{{ $video->title }}@endif
                @else<a href="{{ route('marketplace.public.maker.videos.edit', [$maker->id, $video->id]) }}">{{ $video->title }}</a>@endif
            </h2>
                <p>{{ ucfirst($video->format) }} video · {{ ucfirst($video->status) }} · {{ number_format($video->views) }} views</p>
            </article>
        @empty
            @if($invited)<p>Your first video will appear here after you save a draft.</p>@endif
        @endforelse
    </div>
    {{ $videos->links('marketplace.partials.pagination') }}
</div>
@endsection
