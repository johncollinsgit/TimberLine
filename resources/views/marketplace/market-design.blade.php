<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Customize {{ $name }} · Markets &amp; Makers</title>
<link rel="stylesheet" href="/images/marketplace/tr/market.css?v=3">
@include('marketplace.tr.theme')
<link rel="stylesheet" href="/images/marketplace/tr/editor.css?v=3">
</head>
<body class="design">
<header><nav class="wrap">
    <a href="{{ $back }}"><img src="/images/marketplace/markets-makers-wordmark.png?v=tent" alt="Markets &amp; Makers"></a>
    <a href="{{ $back }}">Dashboard</a>
    @if($public)<a href="{{ $public }}" target="_blank" rel="noopener">View page</a>@endif
</nav></header>
<main class="editor">
    <div class="editor-title"><h1>Customize page</h1><p>{{ $scope }}</p></div>
    @if(session('design_status'))<p role="status">{{ session('design_status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <div class="workbench">
        <form id="design" method="post" enctype="multipart/form-data" action="{{ request()->url() }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $brand['revision'] }}">
            <label class="market-name">Market name
                <input type="text" name="display_name" value="{{ old('display_name', $brand['display_name']) }}" placeholder="{{ $name }}" maxlength="100" autocomplete="off">
            </label>
            <fieldset>
                <legend>Market logo</legend>
                <div class="logo-actions">
                    <label class="upload">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3M6 9l6-6 6 6M4 14v6h16v-6"/></svg>
                        {{ $brand['has_logo'] ? 'Change logo' : 'Upload logo' }}
                        <input type="file" name="logo" accept="image/jpeg,image/png,image/webp">
                    </label>
                    <button type="button" data-clear @if(!$brand['has_logo']) hidden @endif>Remove</button>
                    <input type="hidden" name="remove_logo" value="0">
                </div>
                <small data-file role="status">PNG, JPG or WebP · Up to 3 MB</small>
            </fieldset>
            <fieldset>
                <legend>Market color</legend>
                <div class="swatches">
                    @foreach(['Forest'=>'#14392e','Indigo'=>'#272c57','Clay'=>'#a34429','Plum'=>'#66395e','Marigold'=>'#eeb845'] as $label=>$color)
                        <button type="button" data-swatch="{{ $color }}" aria-label="{{ $label }}" title="{{ $label }}" style="--swatch:{{ $color }}"></button>
                    @endforeach
                    <label class="custom" title="Custom color">
                        <input type="color" aria-label="Choose any market color" value="{{ $brand['color'] }}">
                    </label>
                </div>
                <label class="hex"><span>Hex</span><input type="text" name="color" maxlength="7" required pattern="#[0-9A-Fa-f]{6}" value="{{ old('color',$brand['color']) }}" aria-label="Hex color"></label>
            </fieldset>
            <label class="welcome">Welcome message
                <textarea rows="3" name="about" maxlength="600" placeholder="What should visitors know?">{{ old('about',$brand['about']) }}</textarea>
            </label>
            <button type="submit" class="primary save">Save changes</button>
        </form>
        <section class="preview" aria-label="Live preview">
            <h2>Preview</h2>
            <div class="example">
                <div class="preview-top">
                    <img data-logo data-default="{{ $brand['fallback_logo'] }}" class="logo" alt="" @if($brand['logo']) src="{{ $brand['logo'] }}" @else hidden @endif>
                    <span data-initial class="logo monogram" @if($brand['logo']) hidden @endif>{{ Str::upper(Str::substr($name,0,1)) }}</span>
                    <div><h3 data-title>{{ $brand['display_name'] ?: $name }}</h3><p>{{ $place }}</p></div>
                </div>
                <img class="sample-photo" src="{{ $cover['src'] }}" alt="">
                <div class="sample-actions"><span>Follow market</span><span>{{ $isVenue && $name === 'Travelers Rest Farmers Market' ? 'Market map' : 'Directions' }}</span></div>
                <p data-welcome>{{ $brand['about'] }}</p>
                <section class="sample-events">
                    <div class="events-top">
                        <h4>{{ $isVenue ? 'Upcoming events' : 'Event details' }}</h4>
                        <a href="{{ $isVenue || $operator ? $back : route('marketplace.public.organizer.setup', ['change_market' => $market->id]) }}" target="_blank" rel="noopener">{{ $isVenue ? 'Manage dates' : 'Edit event' }}</a>
                    </div>
                    @forelse($upcoming as $date)
                        @php
                            $start = $date->starts_at->timezone($date->timezone);
                            $end = $date->ends_at->timezone($date->timezone);
                        @endphp
                        <div class="sample-date">
                            <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('M') }}<b>{{ $start->day }}</b></time>
                            <div>
                                <strong>{{ $date->name }}</strong>
                                @if(in_array($date->id, $customDates, true))<small class="override">Custom design</small>@endif
                                <small>{{ $start->format('D, M j, Y · g:i a') }} – {{ $end->format($start->isSameDay($end) ? 'g:i a T' : 'M j, Y · g:i a T') }}</small>
                            </div>
                        </div>
                    @empty
                        <p>No upcoming events published yet.</p>
                    @endforelse
                    @if($upcoming->count() > 1)
                        <button class="more-dates" type="button" aria-expanded="false" hidden>More dates</button>
                    @endif
                </section>
                <details class="market-details">
                    <summary>Market details</summary>
                    <p>{{ $address }}</p>
                    <div>
                        <a href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($address) }}" rel="noopener" target="_blank">Directions</a>
                        @if($location)<a href="{{ $location }}" rel="noopener" target="_blank">Official website</a>@endif
                        @if(!$operator)
                            <a href="{{ route('marketplace.public.organizer.setup',['action'=>'propose']) }}" target="_blank" rel="noopener">Add date</a>
                            @if(!$isVenue)
                                <a href="{{ route('marketplace.public.organizer.dashboard',['date'=>$market->id, 'photos'=>1]) }}#event-photos" target="_blank" rel="noopener">Event photo</a>
                            @endif
                        @endif
                    </div>
                </details>
            </div>
        </section>
    </div>
    @if($brand['custom'])
        <details class="reset"><summary>Restore defaults</summary>
            <form method="post" action="{{ request()->url() }}">@csrf
                <input type="hidden" name="revision" value="{{ $brand['revision'] }}">
                <p>This removes the custom name, logo, color and welcome message for this {{ $isVenue ? 'market' : 'date' }}.</p>
                <button class="outline" name="reset" value="1">Restore default design</button>
            </form>
        </details>
    @endif
</main>
<script src="/images/marketplace/tr/editor.js?v=2"></script>
</body></html>
