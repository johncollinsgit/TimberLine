<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="theme-color" content="#153e34">
    <title>Travelers Rest Farmers Market · {{ \App\Services\Marketplace\MarketplaceBrand::name() }}</title>
    <link rel="icon" href="/images/marketplace/app-192.png">
    @include('marketplace.trfm.style')
</head>
<body>
@unless($unlocked)
    <main class="gate">
        <div class="gate-art"></div>
        <div class="gate-copy">
            <img src="{{ ($basketPreview ?? false) ? '/images/marketplace/basket/ink.svg' : '/images/marketplace/markets-makers-wordmark.png' }}" width="165" alt="{{ \App\Services\Marketplace\MarketplaceBrand::name() }}">
            <div class="label">Organizer preview</div>
            <h1>Travelers Rest<br>Farmers Market</h1>
            <p>Step inside the Christmas market at Trailblazer Park. Try the booth map, check in vendors and plan the day.</p>
            <form action="{{ route('marketplace.public.trfm.unlock') }}" method="post">
                @csrf
                <label for="password">Workspace password</label>
                <input id="password" type="password" name="password" autocomplete="current-password" maxlength="72" required>
                @error('password')<p role="alert">{{ $message }}</p>@enderror
                <button class="btn solid">Open workspace</button>
            </form>
        </div>
    </main>
@else
    @php
        $sections = [
            'today' => ['Overview', 'M3 3h7v8H3zM14 3h7v5h-7zM3 15h7v6H3zM14 12h7v9h-7z'],
            'map' => ['Booth map', 'M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15M15 6v15'],
            'vendors' => ['Vendors', 'M3 11V21H21V11M2 9l2-6h16l2 6a3.3 3.3 0 0 1-6.6 0 3.4 3.4 0 0 1-6.8 0A3.3 3.3 0 0 1 2 9M9 21v-6h6v6'],
            'messages' => ['Messages', 'M4 4h16v12H9l-5 4zM8 8h8M8 12h5'],
            'review' => ['Applications', 'M9 5H5v16h14V5h-4M9 3h6v4H9zM8 14l3 3 5-6'],
            'fees' => ['Fees & forms', 'M4 3h16v18l-4-2-4 2-4-2-4 2zM8 8h8M8 12h8M8 16h3'],
        ];
    @endphp
    <div class="shell">
        <header class="rail">
            <div class="identity">
                <img src="/images/marketplace/app-192.png" alt="" width="42" height="42">
                <strong>Travelers Rest<br>Farmers Market</strong>
            </div>
            <nav aria-label="Market workspace">
                @foreach($sections as $id => [$label, $path])
                    <a href="#{{ $id }}" data-section="{{ $id }}" @if($loop->first)aria-current="page"@endif>
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="{{ $path }}"/></svg>{{ $label }}
                    </a>
                @endforeach
            </nav>
            <form action="{{ route('marketplace.public.trfm.lock') }}" method="post" id="lock">
                @csrf
                <button class="plain" type="button" id="reset">Reset demo</button>
                <button class="plain">Lock</button>
            </form>
        </header>
        <main class="workspace">
            <div class="banner">
                <span>Organizer preview</span>
                <small>Dec 12 roster &amp; map · Sample activity and fees · Changes stay in this tab</small>
            </div>
            <noscript>Enable JavaScript to edit the map and try the organizer tools.</noscript>
            <section data-view="today" aria-label="Overview">
                <div class="feature">
                    <div>
                        <div class="label">Saturday, Dec 12, 2026 &nbsp; / &nbsp; Noon – 4 pm</div>
                        <h1>Very Merry<br>Christmas Market</h1>
                        <p>Trailblazer Park · Travelers Rest, SC</p>
                        <div class="buttons">
                            <a class="btn gold" href="#map">Edit booth map</a>
                            <a class="btn glass" href="#vendors">Check in vendors</a>
                        </div>
                    </div>
                    <a class="poster" href="/images/marketplace/events/trfm-merry-market.jpg" target="_blank" rel="noopener">
                        <img src="/images/marketplace/events/trfm-merry-market.jpg" alt="Open the original Christmas Market poster">
                    </a>
                </div>
                <div class="totals" id="totals"></div>
                <div class="columns">
                    <div class="panel">
                        <h2>On your list</h2>
                        <div id="tasks"></div>
                    </div>
                    <div class="panel">
                        <h2>Market day</h2>
                        <ol class="schedule">
                            <li><b>9 am</b>Vendor load-in begins</li>
                            <li><b>10:50 am</b>Clear vehicles from the market</li>
                            <li><b>11 am</b>Finish booth setup</li>
                            <li><b>Noon</b>Open for shopping, music and Santa</li>
                            <li><b>4 pm</b>Close and start teardown</li>
                        </ol>
                    </div>
                    <div class="panel">
                        <h2>Pavilion &amp; perimeter</h2>
                        <p>Marked spaces need a white tent and a table. Festival Lawn spots are first come, first served and separate from the numbered map.</p>
                        <a class="under" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($event['address']) }}" target="_blank" rel="noopener">{{ $event['address'] }}</a>
                    </div>
                    <div class="panel">
                        <h2>Share the market</h2>
                        <p>Download the December artwork for your event page or a vendor’s post.</p>
                        <div class="buttons">
                            <a class="btn" href="/images/marketplace/events/trfm-merry-market.jpg" download>Download event poster</a>
                            <a class="btn" href="/images/marketplace/events/trfm-vendor.jpg" download>Download vendor graphic</a>
                        </div>
                    </div>
                </div>
            </section>
            <div data-view="map" hidden>
                @include('marketplace.trfm.map')
            </div>
            <section data-view="vendors" hidden>
                <div class="subhead"><h1>Vendors</h1><a class="btn" href="#map">Open map</a></div>
                <div class="filters">
                    <input id="search" type="search" aria-label="Search vendors" placeholder="Name, category or booth">
                    <select id="filter" aria-label="Filter vendors">
                        <option value="all">All vendors</option>
                        <option value="arriving">Awaiting check-in</option>
                        <option value="here">Checked in</option>
                        <option value="unplaced">Needs a booth</option>
                        <option value="due">Fee due</option>
                        <option value="missing">Missing forms</option>
                    </select>
                </div>
                <p id="result" role="status"></p>
                <div id="roster" class="panel list"></div>
            </section>
            <section data-view="messages" hidden>
                <h1>Messages</h1>
                <p>Try a sample conversation. Messages stay in this tab and are never sent.</p>
                <div class="columns">
                    <div class="panel"><h2>Vendor conversations</h2><div id="threads"></div></div>
                    <div class="panel"><h2 id="thread-title">Modern Forestry</h2><div id="conversation" aria-live="polite"></div>
                        <form id="compose"><label for="message-text">Your message</label>
                            <textarea id="message-text" required maxlength="1000" rows="3" style="display:block;width:100%;margin:8px 0 12px;padding:10px;border:1px solid #a7b8ac;border-radius:10px;font:inherit"></textarea>
                            <button class="btn solid">Add sample message</button>
                        </form>
                    </div>
                </div>
            </section>
            <section data-view="review" hidden>
                <h1>Applications</h1>
                <p>Try reviewing three sample applicants. Accepted vendors are available in the map editor.</p>
                <div id="applications" class="stack"></div>
            </section>
            <section data-view="fees" hidden>
                <h1>Fees &amp; forms</h1>
                <p>Practice tracking a $50 booth fee and collecting documents. No real payments or messages.</p>
                <div class="totals" id="money"></div>
                <div class="subhead"><h2>Needs attention</h2><button class="btn" id="remind">Preview reminder</button></div>
                <div class="panel list" id="attention"></div>
                <details class="panel">
                    <summary>Market closeout</summary>
                    <p>Enter totals in dollars. SNAP and direct EBT stay separate from cash in the drawer.</p>
                    <div class="close-grid">
                        @foreach(['opening' => 'Opening cash', 'cash' => 'Cash received', 'counted' => 'Closing cash', 'tokens' => 'SNAP tokens issued', 'redeemed' => 'Tokens redeemed', 'direct' => 'Vendor EBT'] as $name => $label)
                            <label>{{ $label }}<input data-balance="{{ $name }}" type="number" inputmode="decimal" step="0.01" min="0" max="999999"></label>
                        @endforeach
                    </div>
                    <p id="balance" role="status"></p>
                </details>
            </section>
        </main>
    </div>
    <dialog id="record"><form method="dialog"><button aria-label="Close" class="plain">✕</button></form><div id="detail"></div></dialog>
    <div id="notice" role="status"></div>
    @include('marketplace.trfm.script')
@endunless
</body>
</html>
