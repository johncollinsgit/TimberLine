<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Travelers Rest Farmers Market · Markets & Makers</title>

<link rel="icon" href="/images/marketplace/tr/logo.jpg">
<link rel="stylesheet" href="/images/marketplace/tr/market.css"></head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" style="display:none">
<symbol id="heart" viewBox="0 0 24 24"><path d="M20.7 5.7a5.5 5.5 0 0 0-7.8 0L12 6.6l-.9-.9a5.5 5.5 0 0 0-7.8 7.8L12 22l8.7-8.5a5.5 5.5 0 0 0 0-7.8Z"/></symbol>
<symbol id="pin" viewBox="0 0 24 24"><path d="M20 10c0 5.5-8 12-8 12S4 15.5 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.8"/></symbol>
<symbol id="find" viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></symbol>



<symbol id="x" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></symbol>
<symbol id="tenticon" viewBox="0 0 24 24"><path d="M2 10l10-7 10 7H2Zm3 0v11m14-11v11M3 16h18v5H3Z"/></symbol><symbol id="cal" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></symbol>
<symbol id="fold" viewBox="0 0 24 24"><path d="M2 5l7-3 6 3 7-3v17l-7 3-6-3-7 3ZM9 2v17m6-14v17"/></symbol>
</svg>
<header><nav class="wrap"><a href="https://marketsandmakers.com/" target="_blank" rel="noopener"><img src="/images/marketplace/markets-makers-wordmark.png?v=tent" alt="Markets & Makers"></a>
<span class="tagline">Find us between Saturdays</span>
<a class="mediaLink" href="/Tr/media">Media</a><button id="marketInfo" aria-haspopup="dialog">Market info</button>
<button id="saved" aria-label="Saved makers"><svg><use href="#heart"/></svg><span>Saved</span></button>
</nav></header>
<main class="wrap">
<aside id="sidebar" aria-label="Market information">
<div class="sidewrap"><img class="logo" alt="Travelers Rest Farmers Market" src="/images/marketplace/tr/logo.jpg">
<h1>Travelers Rest<br>Farmers Market</h1>
<div class="details">
<div class="inforow"><svg><use href="#pin"/></svg><div><strong>Trailblazer Park</strong><p>235 Trailblazer Drive<br>Travelers Rest, SC 29690</p><a target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=Travelers+Rest+Farmers+Market+Trailblazer+Park+SC">Get directions</a></div></div>
<div class="inforow"><svg><use href="#tenticon"/></svg><div><strong>At the winter market</strong><p>Live music, food trucks and a playground for kids.</p><a target="_blank" rel="noopener" href="https://www.travelersrestfarmersmarket.com/events">Market calendar</a></div></div>
<button id="visit" class="primary"><svg><use href="#fold"/></svg>Market map</button>
<a class="official" target="_blank" rel="noopener" href="https://www.travelersrestfarmersmarket.com/">Official market website</a>
</div></div></aside><div class="content"><section class="hero">
<div class="intro"><img class="logo" alt="Travelers Rest Farmers Market" src="/images/marketplace/tr/logo.jpg">
<div><h1 class="mobiletitle">Travelers Rest<br>Farmers Market</h1>
<button class="location" id="park"><svg><use href="#pin"/></svg>Trailblazer Park, Travelers Rest, SC</button></div></div>
<img class="farmer" src="/images/marketplace/tr/pavilion.png" alt="Market vendors in front of the Travelers Rest Farmers Market pavilion">
</section>
<section class="upcoming" aria-labelledby="next"><div class="uphead"><h2 id="next">Upcoming markets <span>2027</span></h2><a href="https://www.travelersrestfarmersmarket.com/events" target="_blank" rel="noopener">Full calendar</a></div><ul><li><a href="https://www.travelersrestfarmersmarket.com/events/2027/1/16/winter-pop-up" target="_blank" rel="noopener"><time datetime="2027-01-16T12:00:00-05:00"><span>Jan</span><b>16</b></time><div><strong>Winter Pop-Up</strong><span>Sat, noon – 3 pm</span></div></a></li><li><a href="https://www.travelersrestfarmersmarket.com/events/2027/1/16/winter-pop-up-tt32l" target="_blank" rel="noopener"><time datetime="2027-02-20T12:00:00-05:00"><span>Feb</span><b>20</b></time><div><strong>Winter Pop-Up</strong><span>Sat, noon – 3 pm</span></div></a></li><li><a href="https://www.travelersrestfarmersmarket.com/events/2027/1/16/winter-pop-up-tt32l-zk8y9" target="_blank" rel="noopener"><time datetime="2027-03-20T12:00:00-04:00"><span>Mar</span><b>20</b></time><div><strong>Winter Pop-Up</strong><span>Sat, noon – 3 pm</span></div></a></li></ul></section>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
<section id="directory" aria-label="Maker directory">
<div class="tools">
<h2 id="heading">Meet the makers</h2>
<label class="search"><svg><use href="#find"/></svg><input id="q" aria-label="Search makers or products" type="search" placeholder="Search makers or products"></label>
<label class="filter"><select aria-label="Category" id="cat"><option value="">All categories</option><option>Farm &amp; garden</option><option>Food &amp; drink</option><option>Handmade</option><option>Food trucks</option></select><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h4m4 0h10M3 17h10m4 0h4"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="17" r="2"/></svg></label>
</div>
<div class="meta"><span id="status" role="status"></span><button id="reset" hidden>Show all</button></div>
<div id="grid"></div>
<button class="outline" id="more">Show more makers</button>
</section>
</div></main>
<footer class="wrap"><a href="https://www.travelersrestfarmersmarket.com/" target="_blank" rel="noopener">Travelers Rest Farmers Market</a><a href="https://travelersrestfarmersmarket.mymarket.org/profiles" target="_blank" rel="noopener">2026 vendor directory</a><span><a href="/Tr/admin">Market organizer</a></span></footer>
<dialog id="panel" aria-labelledby="title"></dialog>
<script>const makers = {{ Js::from($makers) }};</script>
<script src="/images/marketplace/tr/market.js"></script>

</body></html>
