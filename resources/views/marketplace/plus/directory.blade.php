@extends('marketplace.layout')
@section('title', 'Event directory · Maker Plus')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/market-day/pin.css">
    @vite(['resources/css/marketplace-event-directory.css', 'resources/js/marketplace-event-directory.js'])
@endpush
@section('body-mode', 'mm-directory-shell')
@section('hide-footer', '1')
@section('content')
<div class="ed" data-directory data-today="{{ $today }}" @include('marketplace.partials.map-provider')>
    <template data-directory-pin>@include('marketplace.partials.market-pin')</template>
    <nav class="ed-sidebar" aria-label="Maker Plus events">
        <div class="ed-hero">
        <div>
            <a class="ed-back" href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'next']) Maker Plus
            </a>
            <h1>Event directory</h1>
        </div>
        <img class="ed-scenery" src="/images/marketplace/welcome/maker-event-directory.webp" width="2172" height="724" alt="" fetchpriority="high">
    </div>
        <div class="ed-tabs" role="group" aria-label="Explore events" hidden>
        <button type="button" data-view="calendar" aria-pressed="true">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18M7 14h2m3 0h2m2 3h1"/></svg>
            Calendar
        </button>
        <button type="button" data-view="map" aria-pressed="false">@include('marketplace.partials.maker-glyph', ['glyph'=>'pin']) Map</button>
        <button type="button" data-view="name" aria-pressed="false">@include('marketplace.partials.icon', ['name'=>'search']) Name search</button>
    </div>
        <div class="ed-personal">
            <button type="button" data-mine aria-pressed="false">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18M8.5 15l2.5 2.5 4.5-4.5"/></svg>
                My calendar <span data-going-count></span>
            </button>
            <button type="button" data-saved aria-pressed="false">
            @include('marketplace.plus.directory-heart')
            Saved <span data-count>{{ count($favorites) }}</span>
        </button>
        </div>
        <div class="ed-planning">
            @if(config('marketplace.applications'))
                <a class="ed-wizard" href="{{ route('marketplace.public.assistant.index', $maker->id) }}" aria-label="Application wizard, beta">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="M13 4H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-8M10 14l1-4 8-8 3 3-8 8-4 1Z"/></svg>
                    <span><span>Application </span>wizard</span><small>Beta</small>
                </a>
            @endif
            <details class="ed-year">
                <summary>My year <span data-summary></span> @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</summary>
                <div class="ed-year-top">
                    <h2 data-year-name></h2>
                    <span data-year-total></span>
                    <button type="button" data-year-plan>Saved dates</button>
                </div>
                <div data-months></div>
                <div data-itinerary></div>
            </details>
            <details class="ed-rates">
                <summary>Trip settings @include('marketplace.partials.maker-glyph',['glyph'=>'down'])</summary>
                <div>
                    <label>Fuel $/gal<input type="number" data-rate="fuel" value="3.25" step="0.01" min="0" max="50"></label>
                    <label>MPG<input type="number" data-rate="mpg" value="22" min="1" max="200"></label>
                    <label>Hotel $/night<input type="number" data-rate="hotel" value="140" min="0" max="5000"></label>
                </div>
                <small>From Greenville, SC. At 100+ miles each way, estimates include the night before and nights between show days. Adjust nights on any date.</small>
            </details>
        </div>
    </nav>
    <div class="ed-space">
    <header class="ed-controls">
        <h2 class="ed-section-title" aria-hidden="true"></h2>
        <div class="ed-month">
                    <button type="button" data-move="-1" aria-label="Previous month">@include('marketplace.partials.maker-glyph', ['glyph'=>'next'])</button>
                    <h2><span data-any>All dates</span><select data-month aria-label="Jump to month"></select></h2>
                    <button type="button" data-move="1" aria-label="Next month">@include('marketplace.partials.maker-glyph', ['glyph'=>'next'])</button>
                </div>
        <div class="ed-shortcuts">
                    <button type="button" data-weekend>This weekend</button>
                    <button type="button" data-all>All dates</button>
                </div>
        <div class="ed-toolbar" hidden>
            <button type="button" data-filters aria-expanded="false" aria-controls="ed-filters">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.7" aria-hidden="true"><path d="M3 6h3m4 0h11M3 12h11m4 0h3M3 18h5m4 0h9"/><circle cx="8" cy="6" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="10" cy="18" r="2"/></svg>
            Filters <span data-filter-count></span>
        </button>
            <button type="button" data-list aria-pressed="false">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h1m3 0h12M4 12h1m3 0h12M4 18h1m3 0h12"/></svg>
                <span>List</span>
            </button>
        </div>
    </header>
    <div class="ed-scope">
        <span data-scope></span>
        <span data-legend hidden><b>Going</b> <b>Considering</b></span>
        <button type="button" data-period-clear hidden></button>
        <span data-setup-legend hidden>Setup</span>
        <span data-estimated-legend hidden>Estimated</span>
        <button type="button" data-pending-toggle aria-controls="ed-waiting" aria-expanded="false" hidden></button>
        <button type="button" data-reset hidden>Reset</button>
    </div>
    <section id="ed-waiting" aria-label="Markets awaiting dates" hidden>
        <h3></h3>
        <div></div>
    </section>
    <div class="ed-find" hidden>
        <label class="ed-search">
            @include('marketplace.partials.icon', ['name'=>'search'])
            <input type="search" data-query aria-label="Search events, towns and notes" placeholder="Search events, towns or notes" autocomplete="off">
        </label>
    </div>
    @include('marketplace.plus.directory-filters')
    <div class="ed-chips" hidden></div>
    <button type="button" data-region hidden></button>
    <p class="ed-error" role="alert" hidden></p>
    <div class="ed-board">
        <aside class="ed-rail" hidden>
            <section class="ed-names" aria-label="Name search" hidden>
                <div data-letters></div>
                <div data-index></div>
            </section>
            <section class="ed-map" aria-label="Map search" hidden>
                <div class="ed-map-top">
                    <select data-town aria-label="Search near a town"><option value="">All locations</option></select>
                    <select data-radius aria-label="Search radius">
                        @foreach([0=>'In town',25=>'25 mi',50=>'50 mi',100=>'100 mi',200=>'200 mi'] as $dist=>$label)
                            <option value="{{ $dist }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div data-canvas aria-label="Event locations"></div>
                <div class="ed-shortcuts">
                    <button type="button" data-area disabled>Search this area</button>
                    <button type="button" data-clear-area>All locations</button>
                </div>
                <form data-geocode hidden>
                    <input type="search" aria-label="Google Maps city or ZIP" placeholder="City or ZIP">
                    <button type="submit">Find on Google Maps</button>
                </form>
                <small data-map-status role="status"></small>
                <small>Street festivals use a marked entrance or meeting point. Check your assigned load-in route.</small>
            </section>
            <section class="ed-calendar" aria-label="Event calendar">

                <div class="ed-weekdays" aria-hidden="true">
                    @foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $letter)<span>{{ $letter }}</span>@endforeach
                </div>
                <div data-days></div>
                <div class="ed-empty-plan" hidden>
                    <h2>No dates on your calendar</h2>
                    <button type="button" data-browse>Explore events</button>
                </div>

            </section>

        </aside>
        <section class="ed-main" aria-label="Directory results">
            <div class="ed-results" hidden>
                <h2 data-period tabindex="-1"></h2>
                <span data-total role="status"></span>
                <button type="button" data-hide-list aria-label="Close event list">×</button>
                <select aria-label="Sort events" data-order>
                    <option value="">Recommended</option>
                    <option value="date">Earliest</option>
                    <option value="booth">Booth fee</option>
                    <option value="total">Trip cost</option>
                    <option value="distance">Closest</option>
                    <option value="rating">Tent rating</option>
                </select>
            </div>
            <div class="ed-blank" hidden>
                @include('marketplace.plus.tool-icon', ['icon'=>'markets'])
                <h3></h3>
                <button type="button" data-reset>Show upcoming events</button>
            </div>
            <div class="ed-list">
                @foreach($shows as $key => $show)
                    @php
                        $first = collect($show['dates'])->first(fn ($date) => $date['end'] >= $today) ?? last($show['dates']);
                        $savedDays = $favorites[$key] ?? [];
                        $saved = in_array($first['start'], $savedDays, true);
                        $hasNote = isset($show['review']) || isset($show['field']) || isset($show['voices']);
                        $fee = $show['fee'] ?? null;
                        $booth = $show['booth'] ?? [];
                        $photo = $show['photo'];
                        $trip = $show['trip'];
                        $band = !$booth ? 0 : ($booth[0] < 100 ? 1 : ($booth[0] < 300 ? 2 : 3));
                        $destination = rawurlencode($show['address']);
                        $pendingPin = !$show['point'];
                    @endphp
                    <article class="ed-card" data-key="{{ $key }}" data-place="{{ $show['place'] }}" data-alias="{{ $show['aliases'] ?? '' }}"
                        data-short="{{ $show['short'] ?? '' }}" data-initials="{{ $show['initials'] ?? '' }}"
                        data-pending="{{ json_encode($show['pendingMonths'] ?? []) }}"
                        @isset($show['sellingDays']) data-selling-days="{{ $show['sellingDays'] }}" @endisset
                        @isset($show['bundle']) data-bundle="{{ json_encode($show['bundle']) }}" @endisset
                        data-point="{{ json_encode($show['point']) }}" data-town-point="{{ json_encode($trip['center'] ?? $show['point']) }}"
                        data-miles="{{ $trip['miles'] ?? '' }}" data-average="{{ $ratings[$key]['average'] ?? '' }}"
                        data-cost="{{ json_encode($booth) }}" @if(!empty($show['daily'])) data-daily @endif data-band="{{ $band }}" data-saves="{{ json_encode($savedDays) }}" data-going="{{ json_encode($going[$key] ?? []) }}"
                        data-dates="{{ json_encode($show['dates'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) }}"
                        @if($hasNote) data-reviewed @endif @if($booth) data-booth @endif>
                        <div class="ed-card-top">
                            <img class="ed-photo" src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" loading="lazy" decoding="async">
                            <div class="ed-meta">
                                <div class="ed-line">
                                    <span class="ed-when">{{ $first['start'] }}</span>
                                    <span class="ed-place">{{ $show['place'] }}</span>
                                </div>
                                <h3>{{ $show['name'] }}</h3>
                            </div>
                            <form action="{{ route('marketplace.public.plus.directory.favorite', [$maker->id, $key]) }}" method="post" class="ed-favorite">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="day" value="{{ $first['start'] }}">
                                <input type="hidden" name="saved" value="{{ (int) !$saved }}">
                                <button type="submit" aria-label="Save {{ $show['name'] }}" aria-pressed="{{ $saved ? 'true' : 'false' }}">
                                    @include('marketplace.plus.directory-heart')
                                </button>
                            </form>
                        </div>
                        @if($pendingPin)
                        <p class="ed-address"><span data-venue>{{ $show['address'] }} · Location pending</span></p>
                        @else
                        <a class="ed-address" href="https://www.google.com/maps/search/?api=1&amp;query={{ $destination }}" target="_blank" rel="noopener noreferrer">
                            @include('marketplace.partials.maker-glyph',['glyph'=>'pin'])
                            <span data-venue>{{ ($show['locationKind'] ?? '') === 'area' ? 'Landmark · ' : '' }}{{ $show['address'] }}</span> ↗
                        </a>
                        @endif
                        @if(!empty($show['access']))<p class="ed-access">{{ $show['access'] }}</p>@endif
                        <div class="ed-facts">
                            <span data-duration></span>
                            <span data-tentative class="ed-tag" hidden></span>
                            <button data-attend type="button" aria-pressed="false" hidden>I’m going</button>
                            <span data-nearby-distance hidden></span>
                            @if($band)<b class="ed-band">{{ str_repeat('$', $band) }}</b>@endif
                            @if($fee)
                                <strong>{{ $fee }}</strong>
                                <span>{{ $show['basis'] ?? 'Listed · '.substr($first['start'],0,4) }}</span>
                            @endif
                            @unless($booth)<span>Booth fee unconfirmed</span>@endunless
                            <span class="ed-tag" data-past @if($first['end'] >= $today) hidden @endif>Past edition</span>
                            @if($show['closed'])
                                <span class="ed-tag">Deadline passed</span>
                            @elseif(!empty($show['opens']) && $show['opens'] > $today)
                                <span class="ed-tag">Opens {{ \Carbon\CarbonImmutable::parse($show['opens'])->format('M j') }}</span>
                            @endif
                            @if(!$show['closed'] && !empty($show['deadline']))
                                <span class="ed-due">Apply by {{ \Carbon\CarbonImmutable::parse($show['deadline'])->format('M j') }}</span>
                            @endif
                        </div>
                        <p data-calendar-note hidden>
                            <span></span>
                            <a href="{{ $show['dateSource'] ?? $show['reference'] ?? $show['url'] }}" target="_blank" rel="noopener noreferrer">Check dates ↗</a>
                        </p>
                        <p data-setup-info class="ed-extra" hidden></p>
                        <small data-plan-status role="status"></small>
                        @if(isset($show['extra']))<p class="ed-extra">{{ $show['extra'] }}</p>@endif
                        <details class="ed-costs">
                            <summary>
                                <span>@include('marketplace.partials.maker-glyph',['glyph'=>'pin']) {{ $trip['miles'] ?? '—' }} mi from Greenville</span>
                                <span data-stay hidden><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M2 5v15m20 0V10a2 2 0 0 0-2-2h-8v7M2 15h20"/><circle cx="7" cy="10" r="2"/></svg> <span></span></span>
                                <strong data-estimate></strong>
                                @include('marketplace.partials.maker-glyph',['glyph'=>'down'])
                            </summary>
                            <div class="ed-details">
                                <label>One-way miles <input type="number" data-distance min="0" max="5000" value="{{ $trip['miles'] ?? '' }}"></label>
                                <label>Hotel nights <input type="number" data-nights min="0" max="30"></label>
                                <div>Round-trip fuel <strong data-drive></strong></div>
                                <div>Hotel <strong data-hotel></strong></div>
                                <div>Booth <strong data-rent></strong></div>
                                <div>Reported gross <strong data-gross>{{ $ratings[$key]['gross'] ?? 'No range reported' }}</strong></div>
                            </div>
                            <small data-math></small>
                            <small>Estimates exclude application fees, extras, meals, parking and tolls. {{ $trip['via'] ?? '' }}</small>
                            @unless($pendingPin)
                                <a target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps/dir/?api=1&amp;origin=Greenville%2C%20SC&amp;destination={{ $destination }}&amp;travelmode=driving">Directions in Google Maps ↗</a>
                            @endunless
                        </details>
                        @include('marketplace.plus.directory-rating', ['rating' => $ratings[$key] ?? null])
                        @if(isset($show['review']))
                            <div class="ed-take">
                                <div><span class="ed-portrait" role="img" aria-label="John"></span><div><b>Note from John</b> <strong>{{ $show['verdict'] }}</strong></div></div>
                                <p>{{ $show['review'] }}</p>
                            </div>
                        @endif
                        @php($organizerNote = ($show['season'] ?? '') === 'Organizer testimonials')
                        <section class="ed-field" data-advice @if(empty($show['voices']) && (empty($show['field']) || $organizerNote)) hidden @endif>
                            <h4>
                                <svg width="28" height="26" viewBox="0 0 32 29" fill="none" aria-hidden="true">
                                    <path d="M12 19c1 4 5 6 10 5l5 3-1-5c3-2 4-6 2-9-1-2-3-3-5-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M3 11c0-5 4-9 11-9 6 0 10 4 10 9s-4 9-10 9l-3-.2L5 23l1-5C4 16 3 14 3 11Z" fill="currentColor"/>
                                    <g fill="#fffaf0"><circle cx="9" cy="11" r="1.3"/><circle cx="13.5" cy="11" r="1.3"/><circle cx="18" cy="11" r="1.3"/></g>
                                </svg>
                                Makers say…
                            </h4>
                            <ul data-community>
                                @foreach((array) ($show['voices'] ?? []) as $voice)
                                    <li>{{ $voice }}</li>
                                @endforeach
                                @if(isset($show['field']) && !$organizerNote)
                                    <li>{{ $show['field'] }} <small>{{ $show['season'] }}</small></li>
                                @endif
                            </ul>
                        </section>
                        @if($organizerNote && isset($show['field']))
                            <p class="ed-tip"><strong>Organizer testimonials</strong> {{ $show['field'] }}</p>
                        @endif
                        @if(!empty($show['tip']))<p class="ed-tip">{{ $show['tip'] }}</p>@endif
                        <div class="ed-actions">
                            <details class="ed-source">
                                <summary>Show info @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</summary>
                                <div>
                                    <a href="{{ $show['url'] }}" rel="noopener noreferrer" target="_blank">Vendor information ↗</a>
                                    @if(!empty($show['reference']))
                                        <a href="{{ $show['reference'] }}" rel="noopener noreferrer" target="_blank">Source ↗</a>
                                    @endif
                                    <small>Reviewed {{ \Carbon\CarbonImmutable::parse($show['checked'])->format('M j, Y') }}</small>
                                    @if(!empty($show['venueSource']))
                                        <a href="{{ $show['venueSource'] }}" rel="noopener noreferrer" target="_blank">Venue details ↗</a>
                                    @endif
                                    @if(isset($trip['source']))
                                        <a href="{{ $trip['source'] }}" rel="noopener noreferrer" target="_blank">Mileage source ↗</a>
                                        @if(isset($trip['leg']))<a href="{{ $trip['leg'] }}" rel="noopener noreferrer" target="_blank">Second leg ↗</a>@endif
                                    @endif
                                    @if(($photo['scope'] ?? '') === 'illustration')<small>Illustrative image</small>@endif
                                    @if(!empty($photo['credit']))
                                        <a href="{{ $photo['source'] ?? $photo['url'] }}" rel="noopener noreferrer" target="_blank">{{ $photo['credit'] }} ↗</a>
                                    @endif
                                    @if(isset($photo['license']))
                                        <a href="{{ $photo['license_url'] }}" target="_blank" rel="noopener noreferrer">{{ $photo['license'] }} · Display crop and color treatment ↗</a>
                                    @endif
                                </div>
                            </details>
                            @if(count($show['dates']) > 1)
                                <select class="ed-pick" aria-label="Choose date for {{ $show['name'] }}" hidden></select>
                            @endif
                            <a class="ed-apply" @if($first['apply']) href="{{ $first['apply'] }}" @else hidden @endif>
                                Application wizard <small>Beta</small> @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    </div>
    </div>
    <dialog class="ed-popup" aria-labelledby="ed-title">
        <div class="ed-nav">
            <button type="button" data-previous aria-label="Previous event">@include('marketplace.partials.maker-glyph', ['glyph'=>'next'])</button>
            <span data-position></span>
            <button type="button" data-next aria-label="Next event">@include('marketplace.partials.maker-glyph', ['glyph'=>'next'])</button>
            <button type="button" data-close autofocus>Close <span aria-hidden="true">×</span></button>
        </div>
        <div data-content></div>
    </dialog>
    <div data-reserve hidden></div>
    <svg width="0" height="0" class="ed-live" aria-hidden="true"><defs><symbol id="ed-rating-tent" viewBox="0 0 32 32">@include('marketplace.plus.tent')</symbol></defs></svg>
    <span role="status" class="ed-live"></span>
</div>
@endsection
