@extends('marketplace.layout')
@section('title', $video->exists ? $video->title : 'Create a maker video')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="page-shell watch-editor mm-studio">
    @php
        $prefs = $video->studio_options ?? [];
        $external = $video->source_type === \App\Models\Marketplace\MakerVideo::YOUTUBE;
        $tz = config('marketplace.timezone');
        $scheduled = $video->publish_at?->isFuture() ? $video->publish_at : (isset($prefs['scheduled_at']) ? \Illuminate\Support\Carbon::parse($prefs['scheduled_at']) : null);
        $scheduled = $scheduled?->isFuture() ? $scheduled->timezone($tz) : null;
        $staged = old('source_upload_id');
    @endphp
    <a class="studio-back" href="{{ route('marketplace.public.maker.videos', $maker->id) }}">Maker Studio · {{ $maker->name }}</a>
    <div class="studio-title">
        <h1>{{ $video->exists ? 'Edit video' : 'Create a video' }}</h1>
        @if($video->exists)
            <span class="studio-state">{{ $external && $video->status === 'draft' ? 'Needs video file' : ucfirst($video->status) }}@if($scheduled) · {{ $scheduled->format('M j, Y · g:i a T') }}@endif</span>
        @endif
    </div>
    @if($video->review_note)<p role="status">{{ $video->review_note }}</p>@endif
    @if($video->status === 'unlisted' && $video->publish_at?->isPast())
        <label>Unlisted link<input readonly type="url" value="{{ route('marketplace.public.watch.shared', [$video->id, $video->shareKey()]) }}"></label>
    @endif
    @if($invited && $maker->status === 'approved')
    @php
        $rows = old('tags', $tags->where('active', true)->map(fn ($t) => ['key' => $t->product_key, 'start' => $t->start_seconds, 'end' => $t->end_seconds])->values()->all());
        $rows = array_slice(array_values($rows), 0, 12);
        if (count($rows) < 12) $rows[] = [];
    @endphp
    <form class="watch-form" method="post" enctype="multipart/form-data" data-video-editor data-draft-scope="{{ $draftScope }}" data-draft-saved="{{ $confirmedDraft }}" @if($errors->any()) data-draft-validation @endif data-has-source="{{ ($video->exists && !$external) || $staged ? '1' : '0' }}" data-video-id="{{ $video->id }}" data-upload-url="{{ route('marketplace.public.maker.videos', $maker->id) }}/uploads" data-max-mb="{{ config('marketplace.video_upload_mb') }}" action="{{ $video->exists ? route('marketplace.public.maker.videos.save', [$maker->id, $video->id]) : route('marketplace.public.maker.videos.create', $maker->id) }}">
        @csrf <input type="hidden" name="revision" value="{{ $video->revision }}">
        <input type="hidden" name="source_sha256" value="{{ old('source_sha256', '') }}">
        <input type="hidden" name="source_upload_id" value="{{ old('source_upload_id', '') }}">

        <button hidden type="submit" name="action" value="draft" tabindex="-1">Save privately</button>
        <div class="studio-resume" data-draft-resume hidden>
            <div role="status" aria-live="polite"></div>
            <div class="studio-buttons">
                <button type="button" class="button secondary compact" data-keep-video hidden>Keep saved video</button>
                <button type="button" class="button secondary compact" data-keep-thumbnail hidden>Skip new thumbnail</button>
            </div>
        </div>
        <nav class="studio-steps" aria-label="Upload steps" hidden>
            @foreach(['Details','Elements','Checks','Visibility'] as $step => $name)
                <button type="button" data-step="{{ $step }}" aria-controls="studio-step-{{ $step }}"><span>{{ $step + 1 }}</span>{{ $name }}</button>
            @endforeach
        </nav>
        <div class="studio-work">
            <aside class="studio-preview" aria-label="Video preview">
                <div class="studio-screen" data-screen>
                    <video class="watch-preview" data-source-preview controls playsinline preload="metadata" @if($video->exists && !$external && !$staged) src="{{ route('marketplace.public.maker.videos.source', [$maker->id, $video->id]) }}" @else hidden @endif></video>
                    <label class="studio-drop">
                        <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.45" aria-hidden="true"><path d="M12 16V3m-6 6 6-6 6 6M4 15v5h16v-5"/></svg>
                        <strong data-source-title>{{ $staged ? 'Replace staged video' : ($video->exists && !$external ? 'Replace source video' : 'Upload a video') }}</strong>
                        <small>MP4, MOV or WebM · up to {{ config('marketplace.video_upload_mb') }} MB</small>
                        <input data-video-file type="file" name="source" accept="video/mp4,video/webm,video/quicktime,.mov,.mp4,.webm" @required(!$video->exists && !$staged)>
                    </label>
                </div>
                @if($external)
                    <p class="fine-print"><a class="text-link" href="https://www.youtube.com/watch?v={{ $video->source_path }}" target="_blank" rel="noopener noreferrer">Check the original</a> before attaching your file from <a class="text-link" href="https://studio.youtube.com/video/{{ $video->source_path }}/edit" target="_blank" rel="noopener noreferrer">YouTube Studio</a>.</p>
                @endif
                @if($staged)<p class="fine-print">Your uploaded video is staged for this draft. You can correct the fields below and save again.</p>@endif
                <div class="studio-preview-meta">
                    <strong data-preview-title>{{ $video->title ?: 'Video preview' }}</strong>
                    <small data-file-label>{{ $video->duration ? intdiv((int)$video->duration,60).':'.sprintf('%02d', (int)$video->duration%60) : 'Only you can see this preview' }}</small>
                </div>
                <div class="studio-buttons">
                    <button type="button" class="button secondary compact" data-record hidden>Record with camera</button>
                    <button type="button" class="button secondary compact" data-stop hidden>Finish recording</button>
                    <a class="button secondary compact" data-download-recording hidden download>Download recording</a>
                </div>
                <span data-record-status role="status"></span>
            </aside>
            <div class="studio-panels">
                <section class="studio-pane" data-pane id="studio-step-0">
                    <h2>Details</h2>
                    <label>Title<input name="title" maxlength="160" required placeholder="Give your video a title" value="{{ old('title', $video->title) }}"></label>
                    <label>Description<textarea name="description" rows="4" maxlength="5000" placeholder="Share the story behind this video" aria-describedby="watch-chapter-hint watch-market-hint">{{ old('description', $video->description) }}</textarea></label>
                    <small id="watch-market-hint">Paste a <a class="text-link" href="{{ route('marketplace.public.markets') }}" target="_blank" rel="noopener">market link</a> on its own line to feature that market.</small>
                    <div class="studio-grid">
                        <label>Format<select name="format">@foreach(['short' => 'Short video', 'long' => 'Long video'] as $key => $label)<option value="{{ $key }}" @selected(old('format', $video->format) === $key)>{{ $label }}</option>@endforeach</select></label>
                        <label>Watch theme<select name="theme" required>@foreach(\App\Models\Marketplace\MakerVideo::THEMES as $key => $label)<option value="{{ $key }}" @selected(old('theme', $video->theme) === $key)>{{ $label }}</option>@endforeach</select></label>
                    </div>
                    <div>
                        <h3>Thumbnail</h3>
                        <div class="studio-cover">
                            <img data-cover-preview alt="Thumbnail preview" @if(!empty($prefs['cover'])) src="{{ route('marketplace.public.maker.videos.cover', [$maker->id,$video->id]) }}" @else hidden @endif>
                            <div class="studio-buttons">
                                <label class="button secondary compact studio-image">Upload image<input type="file" name="cover" accept="image/jpeg,image/webp,image/png" aria-label="Upload thumbnail"></label>
                                <button class="button secondary compact" type="button" data-frame hidden>Use current frame</button>
                                <button class="watch-time" type="button" data-remove-cover hidden>Use automatic</button>
                                <input type="hidden" name="remove_cover" value="{{ old('remove_cover', 0) }}">
                            </div>
                        </div>
                        <small data-cover-note role="status">Leave blank for an automatic frame.</small>
                    </div>
                    @include('marketplace.tr.picker', ['chosen'=>old('market_id',$prefs['market_id']??''),'markets'=>$markets,'field'=>'market_id'])
                    <label>Playlist<input name="playlist" list="studio-playlists" maxlength="80" placeholder="Choose or create a playlist" value="{{ old('playlist', $prefs['playlist'] ?? '') }}"></label>
                    <datalist id="studio-playlists">@foreach($playlists as $list)<option value="{{ $list }}"></option>@endforeach</datalist>
                    <details class="studio-more"><summary>More options</summary>
                        <label>Keywords<input name="keywords" maxlength="500" placeholder="Pottery, wheel throwing, stoneware" value="{{ old('keywords', $prefs['keywords'] ?? '') }}"></label>
                        <div class="studio-grid">
                            <label>Spoken language<select name="language">@foreach(['en'=>'English','es'=>'Spanish','fr'=>'French','de'=>'German','it'=>'Italian','pt'=>'Portuguese','other'=>'Other'] as $code=>$label)<option value="{{ $code }}" @selected(old('language', $prefs['language'] ?? 'en') === $code)>{{ $label }}</option>@endforeach</select></label>
                            <label>Recording date<input type="date" name="recorded_on" value="{{ old('recorded_on', $prefs['recorded_on'] ?? '') }}"></label>
                        </div>
                        <label>Recording location<input name="location" maxlength="100" placeholder="City or market name" value="{{ old('location', $prefs['location'] ?? '') }}"></label>
                    </details>
                    @include('marketplace.videos.social-import')
        <details class="panel" data-package-panel hidden><summary>Import a Windows Studio export</summary>
            <label>Approved public export folder<input type="file" data-package-files webkitdirectory multiple></label>
            <label>Video to import<select data-package-choice></select></label>
            <button class="button secondary compact" type="button" data-package-apply disabled>Verify and use this video</button>
            <p role="status" aria-live="polite"></p>
        </details>

                </section>
                <section class="studio-pane" data-pane id="studio-step-1">
                    <h2>Video elements</h2>
                    <p class="notice" data-package-result role="status" hidden></p>
                    <h3>Trim</h3>
            <div class="studio-grid">
                <label>Trim start (seconds)<input type="number" min="0" max="14399" name="trim_start" value="{{ old('trim_start', $video->trim_start ?? 0) }}"><button class="watch-time" type="button" data-trim="trim_start" hidden>Use playhead</button></label>
                <label>Trim end (seconds)<input type="number" min="1" max="14400" name="trim_end" value="{{ old('trim_end', $video->trim_end) }}" placeholder="End of recording"><button class="watch-time" type="button" data-trim="trim_end" hidden>Use playhead</button></label>
            </div>

                    <h3>Chapters</h3>
                    <small id="watch-chapter-hint">Start with 0:00. Each chapter goes on its own line in your description. Times start at the beginning of the trimmed video.</small>
                    <div class="studio-chapter" hidden data-chapter>
                        <input type="text" aria-label="Chapter title" maxlength="120" placeholder="Chapter title">
                        <button type="button" class="button secondary compact">Add at playhead</button>
                    </div>
                    <div data-chapter-list></div>
                    <h3>Captions</h3>
                    <label data-vtt-import hidden>Import English captions (.vtt or .srt)<input type="file" accept=".vtt,.srt,text/vtt,application/x-subrip" data-vtt-file></label>
                    <label>English captions (WebVTT)<textarea name="captions" rows="4" maxlength="1000000" placeholder="WEBVTT&#10;&#10;00:00:00.000 --> 00:00:03.000&#10;Your opening line">{{ old('captions', $video->captions) }}</textarea></label>
                    <label>Related video<select name="related"><option value="">None</option>@foreach($related as $film)<option value="{{ $film->id }}" @selected(old('related', $prefs['related'] ?? '') == $film->id)>{{ $film->title }}</option>@endforeach</select></label>
        <fieldset class="panel"><legend>Shop this video</legend>
            <p><a class="text-link" href="{{ route('marketplace.public.maker.video-catalog', $maker->id) }}">Manage your video catalog</a></p>
            <div data-tag-list>
                @foreach($rows as $index => $row)
                    <div class="watch-tag-row" data-tag-row>
                        <label>Product or variant<select name="tags[{{ $index }}][key]"><option value="">No tag</option>
                            @if(!empty($row['key']) && !collect($options)->contains('key', $row['key']))<option selected value="{{ $row['key'] }}">{{ $tags->firstWhere('product_key', $row['key'])?->label ?? 'Previous product' }} (unavailable)</option>@endif
                            @foreach($options as $option)
                                <option value="{{ $option['key'] }}" @selected(($row['key'] ?? '') === $option['key'])>{{ $option['label'] }} {{ $option['variant'] ?? '' }} · {{ !empty($option['preview_url']) ? 'Product details' : match ($option['lane']) { 'maker_quote' => 'Request a quote', 'marketplace' => 'Marketplace', default => 'Maker store' } }}</option>
                            @endforeach
                        </select></label>
                        <label>From (sec)<input type="number" min="0" max="14399" name="tags[{{ $index }}][start]" value="{{ $row['start'] ?? '' }}"></label>
                        <label>Until (sec)<input type="number" min="1" max="14400" name="tags[{{ $index }}][end]" value="{{ $row['end'] ?? '' }}"></label>
                    </div>
                @endforeach
            </div>
            <button class="button secondary compact" type="button" data-add-tag hidden>Add another product</button>
            <p class="fine-print">Leave times empty to feature a product throughout. Choose “No tag” to remove it.</p>
        </fieldset>

                </section>
                <section class="studio-pane" data-pane id="studio-step-2">
                    <h2>Audience</h2>
                    <label class="studio-choice"><input type="checkbox" name="children" value="1" @checked(old('children', $prefs['children'] ?? false))> Made for children</label>
                    <label>Comments<select name="comments"><option value="1" @selected(old('comments', $prefs['comments'] ?? true))>On · reviewed before posting</option><option value="0" @selected(!old('comments', $prefs['comments'] ?? true))>Off</option></select></label>
                    <small>Comments are off for children’s videos and unlisted videos.</small>
                    <h3>Rights and disclosures</h3>
                    <label class="studio-choice"><input type="checkbox" name="rights" value="1" @checked(old('rights'))> I own or have permission to publish this footage, artwork and music.</label>
                    <label class="studio-choice"><input type="checkbox" name="paid" value="1" @checked(old('paid', $prefs['paid'] ?? false))> Includes a paid promotion or sponsorship</label>
                    <label class="studio-choice"><input type="checkbox" name="altered" value="1" @checked(old('altered', $prefs['altered'] ?? false))> Includes realistic altered or synthetic footage</label>
                    <h3>Checks</h3>
                    <ul class="studio-checks" data-checks aria-live="polite"></ul>
                    <small>We check playback when you submit. Copyright clearance is your responsibility.</small>
                </section>
                <section class="studio-pane" data-pane id="studio-step-3">
                    <h2>Visibility</h2>
                    <p>Save a private draft at any time. Only submit when you’re ready to share.</p>
                    @foreach(['public' => ['Public','Listed in Watch and on your maker page.'], 'unlisted' => ['Unlisted','Anyone with the link can watch. Hidden from feeds, search and your profile.']] as $value => [$label, $hint])
                        <label class="studio-choice studio-radio">
                            <input type="radio" name="visibility" value="{{ $value }}" @checked(old('visibility', $prefs['visibility'] ?? 'public') === $value)>
                            <span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span>
                        </label>
                    @endforeach
                    <label>Release<select name="timing">
                        <option value="now">As soon as approved</option>
                        <option value="schedule" @selected(old('timing', $scheduled ? 'schedule' : 'now') === 'schedule')>Schedule for later</option>
                    </select></label>
                    <label data-publish-date>Publish at ({{ $tz }})<input type="datetime-local" name="publish_at" value="{{ old('publish_at', $scheduled?->format('Y-m-d\TH:i')) }}"></label>
                    <small>Release waits for processing, any required review and your scheduled time.</small>
                    @if($maker->videoTrustVersion())<button type="submit" name="action" value="submit" class="button secondary">Submit for review</button>@endif
                </section>
            </div>
        </div>
        @if(in_array($video->status, ['approved','unlisted']))<p class="studio-warning">Saving any edit removes this version from Watch and disables its shared link until the new edit is approved.</p>@endif
        <p data-studio-warning role="alert" hidden></p>
            <div data-upload-panel hidden>
                <progress max="100" aria-label="Video upload progress"></progress>
                <div class="studio-upload-status">
                    <span role="status" aria-live="polite"></span>
                    <a class="button compact" data-upload-signin href="{{ route('marketplace.public.account', ['role' => 'maker', 'maker' => $maker->slug]) }}"
                       target="_blank" rel="noopener" hidden>Sign in (new tab)</a>
                    <button type="button" class="button secondary compact" data-pause-upload hidden>Pause upload</button>
                    <button type="button" class="button secondary compact" data-retry-upload hidden>Retry upload</button>
                    <a class="button secondary compact" data-reopen-editor hidden href="{{ $video->exists ? route('marketplace.public.maker.videos.edit', [$maker->id, $video->id]) : route('marketplace.public.maker.videos.new', ['id' => $maker->id] + ($video->format === 'long' ? ['format' => 'long'] : [])) }}">Reopen editor</a>
                </div>
            </div>

        <div class="studio-actions">
            <button type="submit" name="action" value="draft" class="button secondary">Save draft</button>
            <button type="button" data-prev-step class="button secondary" hidden>Back</button>
            <button type="button" data-next-step class="button" hidden>Next</button>
            @if($maker->videoTrustVersion())
                <button name="action" value="publish" class="button" data-release data-publish>Publish now</button>
            @else
                <button name="action" value="submit" class="button" data-release>Submit for review</button>
            @endif
        </div>
    </form>
    @endif
    @if($video->exists)
        <details class="panel studio-metrics"><summary>Video performance</summary>
            <p>{{ number_format($video->views) }} views · {{ number_format($tags->sum('clicks')) }} product clicks · {{ number_format($summary['orders']) }} verified marketplace orders · {{ '$'.number_format($summary['net_merchandise_cents']/100, 2) }} net marketplace merchandise</p>
            @if($tags->isNotEmpty())
            <table><caption>Performance by product</caption><thead><tr><th>Product</th><th>Clicks</th><th>Verified marketplace orders</th><th>Net merchandise</th></tr></thead><tbody>
            @foreach($tags as $tag)
                <tr><th>{{ $tag->label }}</th><td>{{ $tag->clicks }}</td><td>{{ $sales[$tag->id]['orders'] ?? '—' }}</td><td>{{ isset($sales[$tag->id]) ? '$'.number_format($sales[$tag->id]['net_merchandise_cents']/100,2) : '—' }}</td></tr>
            @endforeach
            </tbody></table>
            @endif

        </details>
    @endif
</div>
@endsection
