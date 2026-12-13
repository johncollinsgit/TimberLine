@if($reports->total())
    <section id="community-reports">
        <h2>Video, business and community reports</h2>
        @foreach($reports as $report)
            @php
                $resolve = route('marketplace.operator.community.social-report', $report->id);
                $video = $report->target_kind === 'video' ? $videos->get($report->target_id) : null;
                $business = $report->target_kind === 'maker' ? $businesses->get($report->target_id) : null;
                $sameRevision = $video && $report->target_revision !== null && $video->revision === (int) $report->target_revision;
            @endphp
            <article class="community-entry">
                <header>
                    <strong>{{ $business?->name ?? $video?->title ?? ucfirst($report->target_kind).' #'.$report->target_id }}</strong>
                    <small>Report #{{ $report->id }} · {{ $report->created_at }} UTC</small>
                </header>
                <p class="preserve-lines">{{ $report->reason }}</p>
                @if($report->target_kind === 'video')
                    @if($sameRevision)
                        <a class="text-link" href="{{ route('marketplace.public.watch.show', $video->id) }}">Watch reported video</a>
                        <details class="community-compose">
                            <summary>Hide video and request changes</summary>
                            <form class="stack" method="post" action="{{ $resolve }}">@csrf
                                <label>Feedback to the maker<textarea name="note" required maxlength="1000" rows="3"></textarea></label>
                                <small>Hides this edit from public playback. Keep reporter details private.</small>
                                <button class="button secondary" name="action" value="hide_video">Hide this video</button>
                            </form>
                        </details>
                    @else
                        <p>The reported edit is no longer public. A different edit needs a separate review.</p>
                    @endif
                @elseif($business)
                    <div class="inline-actions">
                        <a class="text-link" href="{{ route('marketplace.operator.maker.detail', $business->id) }}">Review business</a>
                        @if($business->status === 'approved')
                            <a class="text-link" href="{{ route('marketplace.public.maker', $business->slug) }}">View public shop</a>
                        @else
                            <span>{{ ucfirst($business->status) }}</span>
                        @endif
                    </div>
                    @if($business->status === 'approved')
                        <details class="community-compose">
                            <summary>Suspend business</summary>
                            <p>This removes the entire shop from public view and pauses its listings. Resolve the report separately after checking the result.</p>
                            <form method="post" action="{{ route('marketplace.operator.maker', $business->id) }}">@csrf
                                <button class="button secondary" name="status" value="suspended">Suspend {{ $business->name }}</button>
                            </form>
                        </details>
                    @endif
                @elseif($report->target_kind === 'person' && $report->target_revision !== null && (int) $profiles->get($report->target_id) === (int) $report->target_revision)
                    <a class="text-link" href="{{ route('marketplace.public.social.profile', ['person', $report->target_id]) }}">Review public profile</a>
                    <details class="community-compose">
                        <summary>Make this profile private</summary>
                        <p>Removes this version from discovery, recognition and public passport sharing. Members can edit and republish their profile.</p>
                        <form method="post" action="{{ $resolve }}">@csrf
                            <label>Reason for hiding this profile<textarea name="note" maxlength="1000" required></textarea></label>
                            <button class="button secondary" name="action" value="hide_profile">Make private</button>
                        </form>
                    </details>
                @elseif(in_array($report->target_kind, ['circle', 'person'], true))
                    <a class="text-link" href="{{ $report->target_kind === 'circle' ? route('marketplace.public.social.circle', $report->target_id) : route('marketplace.public.social.profile', ['person', $report->target_id]) }}">Review {{ $report->target_kind }}</a>
                @endif
                <form method="post" class="inline-actions" action="{{ $resolve }}">@csrf
                    <button class="button compact" name="action" value="review">Mark reviewed</button>
                    <button class="button secondary compact" name="action" value="dismiss">Dismiss report</button>
                </form>
            </article>
        @endforeach
        {{ $reports->fragment('community-reports')->links('marketplace.partials.pagination') }}
    </section>
@endif
