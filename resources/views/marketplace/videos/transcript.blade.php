@if($video->source_type !== \App\Models\Marketplace\MakerVideo::YOUTUBE)
    @php
        $chapters = [];
        foreach (preg_split('/\R/u', (string) $video->description) as $line) {
            if (!preg_match('/^\s*(?:(\d{1,2}):)?(\d{1,3}):([0-5]\d)\s+(?:[-–—]\s+)?(.+?)\s*$/u', $line, $parts)) {
                continue;
            }
            [, $hours, $minutes, $seconds, $chapterTitle] = $parts;
            $offset = (int) $hours * 3600 + (int) $minutes * 60 + (int) $seconds;
            if (($hours !== '' && (int) $minutes > 59) || ($video->duration && $offset >= $video->duration)) {
                continue;
            }
            $chapters[$offset] ??= $chapterTitle;
        }
        ksort($chapters, SORT_NUMERIC);
        $moments = $cards->filter(fn ($item) => $item['tag']->start_seconds !== null
            && $item['tag']->start_seconds >= 0 && (!$video->duration || $item['tag']->start_seconds < $video->duration))
            ->sortBy('tag.start_seconds');
        $hasTranscript = filled($video->captions);
        $stamp = static fn ($offset) => $offset >= 3600 ? gmdate('G:i:s', $offset) : intdiv($offset, 60).gmdate(':s', $offset);
    @endphp
    @if($chapters || $hasTranscript || $moments->isNotEmpty())
        <section class="watch-guide" aria-label="In this video" data-mm-guide hidden
                 @if($hasTranscript) data-captions-url="{{ route('marketplace.public.watch.captions', $video->id) }}" @endif>
            <div class="watch-guide-choices" role="group" aria-label="Jump to a moment">
                @if($chapters)
                    <button type="button" data-mm-view="chapters" aria-expanded="false" aria-controls="{{ $guidePrefix ?? '' }}watch-chapters{{ $clipSuffix ?? '' }}">Chapters <span>{{ count($chapters) }}</span></button>
                @endif
                @if($hasTranscript)
                    <button type="button" data-mm-view="transcript" aria-expanded="false" aria-controls="{{ $guidePrefix ?? '' }}watch-transcript{{ $clipSuffix ?? '' }}">Transcript</button>
                @endif
                @if($moments->isNotEmpty())
                    <button type="button" data-mm-view="moments" aria-expanded="false" aria-controls="{{ $guidePrefix ?? '' }}watch-moments{{ $clipSuffix ?? '' }}">Shop moments <span>{{ $moments->count() }}</span></button>
                @endif
            </div>
            @if($chapters)
                <div class="watch-guide-scroll" id="{{ $guidePrefix ?? '' }}watch-chapters{{ $clipSuffix ?? '' }}" hidden>
                    @foreach($chapters as $offset => $label)
                        <button type="button" class="watch-guide-jump" data-mm-chapter data-seconds="{{ $offset }}" data-label="{{ $label }}">
                            <span>{{ $stamp($offset) }}</span><span>{{ $label }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
            @if($hasTranscript)
                <div id="{{ $guidePrefix ?? '' }}watch-transcript{{ $clipSuffix ?? '' }}" hidden>
                    <div class="watch-guide-tools">
                        <label><span class="sr-only">Search transcript</span><input type="search" autocomplete="off" placeholder="Search transcript" data-mm-query></label>
                        <label><input type="checkbox" data-mm-follow checked> Follow playback</label>
                    </div>
                    <p role="status" data-mm-result></p>
                    <button type="button" class="text-button" data-mm-retry hidden>Try loading captions again</button>
                    <div class="watch-guide-scroll" data-mm-cues></div>
                    <div class="watch-guide-tools" data-mm-pages hidden>
                        <button type="button" class="text-button" data-mm-back>Previous lines</button>
                        <button type="button" class="text-button" data-mm-forward>Next lines</button>
                    </div>
                </div>
            @endif
            @if($moments->isNotEmpty())
                <div class="watch-guide-scroll" id="{{ $guidePrefix ?? '' }}watch-moments{{ $clipSuffix ?? '' }}" hidden>
                    @foreach($moments as ['tag' => $moment, 'card' => $product])
                        <div class="watch-guide-product">
                            <button type="button" class="watch-guide-jump" data-mm-moment data-seconds="{{ $moment->start_seconds }}" data-end="{{ $moment->end_seconds }}">
                                <span>{{ $stamp($moment->start_seconds) }}</span><span>{{ $product['label'] ?? $moment->label }}</span>
                            </button>
                            <a class="text-link" href="#watch-product-{{ $moment->id }}">Details<span class="sr-only"> for {{ $product['label'] ?? $moment->label }}</span></a>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
@endif
