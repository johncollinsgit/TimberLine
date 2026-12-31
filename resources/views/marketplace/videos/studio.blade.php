@extends('marketplace.layout')
@section('title', 'Maker Studio')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="page-shell mm-studio">
    <a class="studio-back" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">{{ $maker->name }} workspace</a>
    <div class="studio-title">
        <div><h1>Maker Studio</h1>
            <small>{{ number_format($counts->total) }} videos · {{ number_format($counts->drafts ?? 0) }} drafts · {{ number_format($counts->views ?? 0) }} views</small>
        </div>
        @if($invited)
            <div class="studio-buttons">
                <a class="button" href="{{ route('marketplace.public.maker.videos.new', [$maker->id, 'format' => 'long']) }}">
                    <svg aria-hidden="true" viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 16V3m-6 6 6-6 6 6M4 15v5h16v-5"/></svg>
                    Upload video
                </a>
                <a class="button secondary" href="{{ route('marketplace.public.maker.videos.new', [$maker->id, 'format' => 'short']) }}">Create clip</a>
                @if($channel)<a class="button secondary" href="{{ route('marketplace.public.maker.videos.youtube', $maker->id) }}">From YouTube</a>@endif
            </div>
        @endif
    </div>
    @unless($invited)
        @if($maker->status !== 'approved')<p>After your maker application is approved, request video access here.</p>
        @elseif(!empty($maker->private_details['video_access_requested']))<p role="status">Your video access request is awaiting review.</p>
        @else<form method="post" action="{{ route('marketplace.public.maker.videos.request-access', $maker->id) }}">@csrf
            <p>Request access to upload clips and long videos for this maker page.</p><button class="button">Request video access</button>
        </form>@endif
    @endunless

    @if($kit)
        @include('marketplace.videos.kit')
    @endif
    @if($invited && ($features = \App\Services\Marketplace\MakerFeatures::available($maker)))
        <section class="panel" id="features" style="scroll-margin-top:110px">
            <h2>Featured products</h2>
            @foreach($features as $key => $feature)
                @php
                    $hidden = isset($maker->private_details['hidden_features'][$key]);
                @endphp
                <form method="post" action="{{ route('marketplace.public.maker.videos.visibility', [$maker->id,$key]) }}" style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin:0;padding:12px 0;border-top:1px solid #d8ddcf">
                    @csrf
                    <span style="flex:1 1 134px"><strong>{{ $feature['product'] }}</strong>@if(isset($feature['title']))<br><small>{{ $feature['title'] }}</small>@endif</span>
                    <button class="button secondary" name="visible" value="{{ $hidden ? '1' : '0' }}">{{ $hidden ? 'Show on shop' : 'Hide from shop' }}</button>
                </form>
            @endforeach
        </section>
    @endif
    @if($counts->total)
        <form class="studio-filters" method="get">
            <input type="search" name="q" maxlength="160" aria-label="Search your videos" placeholder="Search your videos" value="{{ request('q') }}">
            <select name="kind" aria-label="Show videos">
                @foreach(['' => 'All videos', 'long' => 'Long videos', 'short' => 'Clips', 'draft' => 'Drafts', 'review' => 'In review', 'changes' => 'Needs changes', 'scheduled' => 'Scheduled', 'approved' => 'Public', 'unlisted' => 'Unlisted'] as $value => $label)
                    <option value="{{ $value }}" @selected($kind === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="button secondary" type="submit">Filter</button>
        </form>
    @endif
    <div class="studio-list">
        @forelse($videos as $video)
            @php
                $external = $video->source_type === \App\Models\Marketplace\MakerVideo::YOUTUBE;
                $pending = $external && $video->status === 'draft';
                $scheduled = in_array($video->status, ['approved', 'unlisted']) && $video->publish_at?->isFuture();
                $public = $video->status === 'approved' && $video->publish_at?->isPast();
                $edit = ! $external || $pending || ($public && $invited);
                $link = $edit ? route('marketplace.public.maker.videos.edit', [$maker->id, $video->id]) : ($public ? route('marketplace.public.watch.show', $video->id) : null);
                $label = $pending ? 'Needs video file' : ($scheduled ? 'Scheduled' : match ($video->status) {
                    'approved' => 'Public', 'review' => 'In review', 'changes' => 'Needs changes', 'draft' => 'Private draft', default => ucfirst($video->status),
                });
            @endphp
            <article class="studio-item">
                <div class="studio-thumb">
                    @if($public || !$external && ($video->render_path || !empty($video->studio_options['cover'])))
                        <img loading="lazy" alt="" src="{{ $public ? route('marketplace.public.watch.poster', $video->id) : route('marketplace.public.maker.videos.cover', [$maker->id,$video->id]) }}">
                    @else
                        <svg width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3Z" fill="currentColor"/></svg>
                    @endif
                    @if($video->duration)<span>{{ intdiv((int)$video->duration,60) }}:{{ sprintf('%02d', (int)$video->duration%60) }}</span>@endif
                </div>
                <div>
                    <h2>@if($link)<a href="{{ $link }}">{{ $video->title }}</a>@else{{ $video->title }}@endif</h2>
                    <small>{{ $video->format === 'long' ? 'Video' : 'Clip' }} · {{ number_format($video->views) }} views ·
                        @if($scheduled)
                            {{ $video->publish_at->timezone(config('marketplace.timezone'))->format('M j, Y g:i a T') }}
                        @elseif($original = $video->youtubePublishedAt())
                            @include('marketplace.videos.youtube-date')
                        @else
                            {{ ($public ? $video->publish_at : $video->updated_at)?->timezone(config('marketplace.timezone'))->format('M j, Y') }}
                        @endif
                    </small>
                </div>
                <span class="studio-state {{ $public ? 'is-live' : '' }}">{{ $label }}</span>
                @if($link)<a href="{{ $link }}" class="studio-open" aria-label="{{ $edit ? 'Edit' : 'View' }} {{ $video->title }}">{{ $edit ? 'Edit' : 'View' }}</a>@endif
            </article>
        @empty
            @unless($kit)<p>{{ $counts->total ? 'No videos match these filters.' : 'Your first saved video will appear here.' }}</p>@endunless
        @endforelse
    </div>
    {{ $videos->links('marketplace.partials.pagination') }}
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

</div>
@endsection
