@php
    $mediaUrls = app(\App\Services\ManagedWebsite\WebsiteMediaUrls::class);
    $themeSettings = (array) (($theme?->settings ?? null) ?: $site->settings ?? []);
    $palette = (array) data_get($themeSettings, 'theme_palette', []);
    $navigation = (array) (($theme?->navigation ?? null) ?: []);
    $isDraftPreview = (bool) ($isDraftPreview ?? false);
    $previewMode = (string) ($previewMode ?? 'public');
    $isEditorPreview = $isDraftPreview && $previewMode === 'editor';
    $isFullPreview = $isDraftPreview && $previewMode === 'site';
    $previewLinks = (array) ($previewLinks ?? []);
    $brand = data_get($palette, 'brand') ?: $tenant->brandProfile?->primary_color ?: '#1e5a63';
    $accent = data_get($palette, 'accent') ?: '#efb44b';
    $ink = data_get($palette, 'ink') ?: $tenant->brandProfile?->text_color ?: '#142327';
    $surface = data_get($palette, 'surface') ?: $tenant->brandProfile?->surface_color ?: '#ffffff';
    $soft = data_get($palette, 'soft') ?: '#edf4f1';
    $corner = ['square' => '0', 'rounded' => '1.25rem', 'soft' => '.65rem'][data_get($themeSettings, 'corners', 'soft')] ?? '.65rem';
    // Style elements are raw text: Blade's &quot; escaping is not decoded by CSS.
    // These application-owned, quote-free stacks keep the custom property valid.
    $neutralStarter = str_starts_with((string) data_get($themeSettings, 'theme_key'), 'starter-');
    $sans = ($neutralStarter ? 'Inter, ' : '').'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, Segoe UI, sans-serif';
    $font = data_get($themeSettings, 'typography') === 'serif' ? 'Georgia, ui-serif, serif' : $sans;
    $announcement = (array) data_get($themeSettings, 'announcement', []);
    $footer = (array) data_get($themeSettings, 'footer', []);
    $businessContact = (array) data_get($themeSettings, 'business_contact', []);
    $logoUrl = $mediaUrls->forSite($site, data_get($themeSettings, 'logo_url'));
    $socialImage = $mediaUrls->forSite($site, data_get($version->seo, 'social_image') ?: data_get($theme?->seo, 'social_image'));
    $contactPhone = preg_replace('/[^+0-9]/', '', (string) data_get($businessContact, 'phone'));
    $link = static function (?string $value) use ($isDraftPreview, $isEditorPreview, $isFullPreview, $previewLinks): array {
        $value = trim((string) $value);
        if (! $isDraftPreview) {
            return ['href' => $value !== '' ? $value : '#', 'external' => false, 'disabled' => $value === ''];
        }
        if ($value === '' || $value === '#') {
            return ['href' => '#', 'external' => false, 'disabled' => true];
        }
        if (str_starts_with($value, '#')) {
            return ['href' => $value, 'external' => false, 'disabled' => false];
        }
        if (preg_match('/^(tel|mailto):/i', $value) === 1) {
            return ['href' => '#', 'external' => false, 'disabled' => true];
        }
        if (str_starts_with($value, '/')) {
            $path = (string) (parse_url($value, PHP_URL_PATH) ?: '/');
            $path = trim('/'.trim($path, '/'), '/');
            $path = $path === '' ? '/' : '/'.$path;
            $fragment = parse_url($value, PHP_URL_FRAGMENT);
            $suffix = is_string($fragment) && $fragment !== '' ? '#'.$fragment : '';
            if ($isFullPreview && isset($previewLinks[$path])) {
                $target = $previewLinks[$path];
                if ($path === '/shop') {
                    // Keep product filters without carrying tenant or account parameters into preview.
                    parse_str((string) parse_url($value, PHP_URL_QUERY), $query);
                    $filters = array_filter(\Illuminate\Support\Arr::only($query, ['collection', 'category', 'q', 'page']), 'is_string');
                    if ($filters) {
                        $target .= (str_contains($target, '?') ? '&' : '?').http_build_query($filters, '', '&', PHP_QUERY_RFC3986);
                    }
                }
                return ['href' => $target.$suffix, 'external' => false, 'disabled' => false];
            }

            return ['href' => $isEditorPreview ? '#' : ($suffix ?: '#'), 'external' => false, 'disabled' => true];
        }
        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return ['href' => $isEditorPreview ? '#' : $value, 'external' => $isFullPreview, 'disabled' => $isEditorPreview];
        }

        return ['href' => '#', 'external' => false, 'disabled' => true];
    };
    $linkAttributes = static function (array $destination): string {
        $attributes = 'href="'.e((string) $destination['href']).'"';
        if ($destination['external']) {
            $attributes .= ' target="_blank" rel="noopener noreferrer"';
        }
        if ($destination['disabled']) {
            $attributes .= ' aria-disabled="true"';
        }

        return $attributes;
    };
    $storefront = $storefront ?? app(\App\Services\ManagedWebsite\WebsiteStorefrontPresentation::class)->capabilities($site, request(), $isDraftPreview);
    $homeLink = $link('/');
    $isSawyer = data_get($themeSettings, 'theme_key') === 'sawyer-naturals';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ data_get($version->seo, 'title') ?: $version->title }}</title>
    @if(data_get($version->seo, 'description'))<meta name="description" content="{{ data_get($version->seo, 'description') }}">@endif
    @if($socialImage)<meta property="og:image" content="{{ $socialImage }}"><meta property="og:image:alt" content="{{ data_get($version->seo, 'social_image_alt') ?: data_get($theme?->seo, 'social_image_alt') ?: $version->title }}">@endif
    @if($isDraftPreview)<meta name="robots" content="noindex,nofollow">@endif
    @if($isDraftPreview && isset($mobileReviewToken))<meta name="mobile-review-token" content="{{ $mobileReviewToken }}">@endif
    @if($isSawyer)<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&display=swap" rel="stylesheet">@endif
    <style>
        :root{--ink:{{ $ink }};--brand:{{ $brand }};--accent:{{ $accent }};--surface:{{ $surface }};--soft:{{ $soft }};--corner:{{ $corner }};--font:{{ $font }}}*{box-sizing:border-box}html{scroll-behavior:smooth}body{background:var(--surface);color:var(--ink);font-family:var(--font);margin:0}a{color:inherit}.site-shell{margin:auto;max-width:1180px;padding:0 1.35rem}.announcement{background:var(--ink);color:#fff;display:block;font-size:.83rem;font-weight:700;letter-spacing:.01em;padding:.68rem 1rem;text-align:center;text-decoration:none}.top{align-items:center;border-bottom:1px solid color-mix(in srgb,var(--ink) 12%,transparent);display:flex;gap:1rem;justify-content:space-between;min-height:76px}.brand{font-size:1.06rem;font-weight:850;letter-spacing:-.03em;text-decoration:none}.nav{align-items:center;display:flex;gap:1.2rem}.nav a{color:color-mix(in srgb,var(--ink) 72%,transparent);font-size:.9rem;font-weight:650;text-decoration:none}.nav a:hover,.nav a:focus-visible{color:var(--brand);text-decoration:underline;text-underline-offset:.28rem}.mobile-nav{display:none}.section{padding:5.5rem 0}.section--soft{background:var(--soft)}.section h1,.section h2,.hero h1{letter-spacing:-.055em;line-height:1.01;margin:0}.section h2{font-size:clamp(2rem,4vw,3.4rem);max-width:18ch}.eyebrow{color:var(--brand);font-size:.75rem;font-weight:850;letter-spacing:.14em;margin:0 0 .8rem;text-transform:uppercase}.copy{font-size:1.04rem;line-height:1.7;max-width:64ch}.button{background:var(--brand);border:1px solid var(--brand);border-radius:var(--corner);color:#fff;display:inline-block;font-size:.92rem;font-weight:800;margin-top:1.25rem;padding:.8rem 1.1rem;text-decoration:none}.button:hover,.button:focus-visible{filter:brightness(.92)}.button[aria-disabled=true]{cursor:default;opacity:.75}.hero{background:linear-gradient(100deg,color-mix(in srgb,var(--ink) 90%,transparent),color-mix(in srgb,var(--ink) 38%,transparent)),var(--hero-image) center/cover;min-height:clamp(480px,68vh,680px);padding:clamp(5rem,13vw,10rem) 0;position:relative}.hero__content{color:#fff;max-width:760px}.hero__content .eyebrow{color:var(--accent)}.hero h1{font-size:clamp(3rem,7vw,6.3rem);max-width:11ch}.hero .copy{color:color-mix(in srgb,#fff 86%,transparent);font-size:1.1rem}.hero .button{background:#fff;border-color:#fff;color:var(--ink)}.card-grid{display:grid;gap:1rem;grid-template-columns:repeat(3,minmax(0,1fr));margin-top:2rem}.card{background:#fff;border:1px solid color-mix(in srgb,var(--ink) 10%,transparent);border-radius:var(--corner);padding:1.4rem}.card h3{font-size:1.15rem;letter-spacing:-.025em;margin:0}.card p{color:color-mix(in srgb,var(--ink) 72%,transparent);line-height:1.55}.trust{display:grid;gap:1rem;grid-template-columns:repeat(4,minmax(0,1fr));padding:1.2rem 0}.trust__item{border-left:2px solid var(--accent);font-size:.9rem;font-weight:780;padding:.4rem .8rem}.split{align-items:center;display:grid;gap:clamp(2rem,6vw,5rem);grid-template-columns:1fr 1fr}.split--reverse .split__image{order:2}.split img,.gallery img{border-radius:var(--corner);display:block;height:100%;object-fit:cover;width:100%}.split__image{min-height:330px}.gallery{display:grid;gap:1rem;grid-template-columns:repeat(3,minmax(0,1fr));margin-top:2rem}.gallery img{aspect-ratio:1.15}.quote{border-left:4px solid var(--accent);font-size:clamp(1.35rem,2.5vw,2rem);font-style:italic;line-height:1.35;margin:1.5rem 0;max-width:34ch;padding-left:1.1rem}.faq{display:grid;gap:.7rem;margin-top:1.7rem;max-width:820px}.faq details{background:#fff;border:1px solid color-mix(in srgb,var(--ink) 11%,transparent);border-radius:var(--corner);padding:1rem 1.2rem}.faq summary{cursor:pointer;font-weight:780}.faq p{line-height:1.6}.contact-card{background:#fff;border:1px solid color-mix(in srgb,var(--ink) 11%,transparent);border-radius:var(--corner);box-shadow:0 18px 48px -34px color-mix(in srgb,var(--ink) 55%,transparent);max-width:760px;padding:clamp(1.4rem,4vw,2.5rem)}.field{display:block;font-size:.88rem;font-weight:760;margin:1rem 0}.field input,.field textarea{background:#fff;border:1px solid color-mix(in srgb,var(--ink) 25%,transparent);border-radius:calc(var(--corner) * .7);display:block;font:inherit;margin-top:.4rem;padding:.75rem;width:100%}.field textarea{min-height:130px}.site-footer{background:var(--ink);color:#fff;padding:3rem 0}.site-footer__grid{display:flex;flex-wrap:wrap;gap:1.5rem;justify-content:space-between}.site-footer p{color:color-mix(in srgb,#fff 70%,transparent);font-size:.9rem;line-height:1.6;margin:.35rem 0}.site-footer a{font-size:.88rem;font-weight:700;margin-left:1rem}.preview-toolbar{align-items:center;background:#102f36;color:#fff;display:flex;font-size:.82rem;font-weight:750;gap:1rem;justify-content:space-between;padding:.6rem max(1rem,calc((100vw - 1180px)/2 + 1.35rem))}.preview-toolbar a{background:#fff;color:#123c43;border-radius:.45rem;padding:.45rem .7rem;text-decoration:none}.preview-note{background:#fff5cf;border-bottom:1px solid #e6ce70;color:#443402;font-size:.78rem;font-weight:800;padding:.5rem 1rem;text-align:center}body[data-preview-mode=editor] [data-eb-select]{cursor:pointer;outline:2px solid transparent;outline-offset:-2px;position:relative}body[data-preview-mode=editor] [data-eb-select]:hover,body[data-preview-mode=editor] [data-eb-select]:focus{outline-color:#157bb8}body[data-preview-mode=editor] [data-eb-select]:focus{outline-style:solid}@media(prefers-reduced-motion:reduce){*{scroll-behavior:auto!important;transition:none!important}}@media(max-width:760px){.nav{display:none}.mobile-nav{display:block;position:relative}.mobile-nav summary{cursor:pointer;font-size:.87rem;font-weight:800;list-style:none}.mobile-nav summary::-webkit-details-marker{display:none}.mobile-nav nav{background:#fff;border:1px solid color-mix(in srgb,var(--ink) 13%,transparent);box-shadow:0 14px 28px -20px color-mix(in srgb,var(--ink) 70%,transparent);display:grid;gap:.8rem;min-width:180px;padding:1rem;position:absolute;right:0;top:1.8rem;z-index:5}.section{padding:3.7rem 0}.hero{min-height:510px}.card-grid,.trust,.gallery,.split{grid-template-columns:1fr}.split--reverse .split__image{order:0}.split__image{min-height:240px}.gallery{grid-template-columns:1fr 1fr}.top{min-height:64px}.preview-toolbar{padding:.55rem 1rem}}
    </style>
    <style>
        .site-footer__links{display:flex;flex-wrap:wrap;gap:.8rem 1rem;align-content:flex-start;max-width:100%;min-width:0}.site-footer__links a{margin:0}.site-footer__grid>div{min-width:0;max-width:100%}.site-footer .brand{margin-left:0}.site-logo{height:36px;max-width:120px;object-fit:contain;width:auto}.brand{align-items:center;display:inline-flex;gap:.6rem;min-width:0;overflow-wrap:anywhere}.top>.brand{max-width:65%}.hero h1,.section h2,.copy{overflow-wrap:anywhere}.card img{aspect-ratio:4/3;border-radius:calc(var(--corner) * .7);height:auto;object-fit:cover;width:100%;margin-bottom:1rem}.business-contact{display:grid;gap:.7rem;margin:1.5rem 0;overflow-wrap:anywhere}.business-contact div{display:grid;gap:.2rem}.business-contact dt{font-size:.8rem;font-weight:750}.business-contact dd{margin:0;line-height:1.5}.sr-only{border:0;clip:rect(0,0,0,0);height:1px;margin:-1px;overflow:hidden;padding:0;position:absolute;width:1px}
    </style>
    @if($isSawyer)<style>
        body[data-theme="sawyer-naturals"]{font-family:'DM Sans',system-ui,sans-serif;background:#fbfaf5}body[data-theme="sawyer-naturals"] .site-shell{max-width:1320px;padding-left:5vw;padding-right:5vw}body[data-theme="sawyer-naturals"] .announcement{font-size:.73rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;padding:.7rem}body[data-theme="sawyer-naturals"] .top{max-width:none;min-height:84px;background:rgba(251,250,245,.97);position:sticky;top:0;z-index:10;backdrop-filter:blur(12px);padding-left:max(5vw,calc((100vw - 1320px)/2));padding-right:max(5vw,calc((100vw - 1320px)/2))}body[data-theme="sawyer-naturals"] .brand{font-family:Fraunces,Georgia,serif;font-size:1.5rem;font-weight:600;letter-spacing:-.05em}body[data-theme="sawyer-naturals"] .nav{gap:1.4rem}body[data-theme="sawyer-naturals"] .nav a{font-size:.8rem;font-weight:700}body[data-theme="sawyer-naturals"] .hero{background:linear-gradient(90deg,rgba(32,47,35,.78),rgba(32,47,35,.16)),var(--hero-image) center/cover;min-height:630px;display:flex;align-items:center;padding:5rem 0}body[data-theme="sawyer-naturals"] .hero__content{max-width:650px;margin-left:max(5vw,calc((100vw - 1320px)/2));margin-right:0}body[data-theme="sawyer-naturals"] .hero h1,body[data-theme="sawyer-naturals"] .section h2{font-family:Fraunces,Georgia,serif;font-weight:500;letter-spacing:-.05em}body[data-theme="sawyer-naturals"] .hero h1{max-width:11ch;font-size:clamp(3.8rem,7vw,7rem)}body[data-theme="sawyer-naturals"] .hero .button{background:#fbfaf5;color:#263a2c;border-radius:0;padding:1rem 1.5rem}body[data-theme="sawyer-naturals"] .section{padding:6rem 0}body[data-theme="sawyer-naturals"] .section--soft{background:#e9eee6}body[data-theme="sawyer-naturals"] .eyebrow{font-size:.72rem;letter-spacing:.16em}body[data-theme="sawyer-naturals"] .card{border:0;border-top:2px solid #c6d0c3;border-radius:0;background:#fff;padding:1.8rem;box-shadow:0 18px 45px -38px #243a2d}body[data-theme="sawyer-naturals"] .card h3{font-family:Fraunces,Georgia,serif;font-size:1.45rem;font-weight:500}body[data-theme="sawyer-naturals"] .split img,body[data-theme="sawyer-naturals"] .gallery img{border-radius:0}body[data-theme="sawyer-naturals"] .split__image{min-height:480px}body[data-theme="sawyer-naturals"] .site-footer{background:#263a2c}body[data-theme="sawyer-naturals"] .button{border-radius:0}body[data-theme="sawyer-naturals"] .trust__item{border-left-color:#be985e}body[data-theme="sawyer-naturals"] .sawyer-actions{display:flex;gap:1rem;font-size:.8rem;font-weight:700}body[data-theme="sawyer-naturals"] .sawyer-actions a{text-decoration:none}@media(max-width:1000px){body[data-theme="sawyer-naturals"] .nav{display:none}body[data-theme="sawyer-naturals"] .mobile-nav{display:block}}@media(max-width:760px){body[data-theme="sawyer-naturals"] .hero{min-height:530px}body[data-theme="sawyer-naturals"] .hero__content{margin-left:0}body[data-theme="sawyer-naturals"] .top{min-height:68px}body[data-theme="sawyer-naturals"] .brand{font-size:1.2rem}body[data-theme="sawyer-naturals"] .sawyer-actions{gap:.6rem;font-size:.72rem}body[data-theme="sawyer-naturals"] .section{padding:4rem 0}}
    </style>@endif
    <style>
        @media(max-width:760px) {
            .mobile-nav summary,.mobile-nav nav a{display:flex;align-items:center;min-height:44px;min-width:44px}
            .mobile-nav summary{justify-content:center}
            .mobile-nav nav{top:100%;gap:0;padding:.4rem 1rem;max-height:65vh;overflow:auto}
            .field input,.field textarea{min-height:46px;font-size:1rem;font-weight:400}
            #contact .contact-card{margin-inline:auto;width:calc(100% - 2rem);padding:1.15rem}
            body[data-theme] #contact{padding:1.25rem 0}
            #contact .field{margin:.8rem 0}
            #contact .button{min-height:46px;width:100%;justify-content:center}
            #contact .field textarea{min-height:104px}
            body[data-theme] .hero:has(+ #contact){min-height:0;padding:2rem 0}
            body[data-theme] .hero:has(+ #contact) h1{font-size:clamp(2rem,8vw,2.7rem);max-width:17ch}
            .hero:has(+ #contact) .copy{margin-bottom:0}
        }
    </style>
</head>
<body data-testid="managed-site" data-preview-mode="{{ $previewMode }}" data-theme="{{ data_get($themeSettings, 'theme_key') }}">
@if($isFullPreview)<div class="preview-toolbar"><span>Private draft preview — changes are not public.</span><a href="{{ $editorUrl }}">{{ $previewBackLabel ?? 'Back to editor' }}</a></div>@endif
@if($isEditorPreview)<div class="preview-note">Draft editor canvas — select anything to edit it. Forms and contact links are disabled.</div>@endif
@if(data_get($announcement, 'enabled') && data_get($announcement, 'text'))
    @php($announcementLink = $link(data_get($announcement, 'url')))
    <a class="announcement" {!! $linkAttributes($announcementLink) !!} data-eb-select="announcement" data-eb-field="announcement_text">{{ data_get($announcement, 'text') }}</a>
@endif
<header class="site-shell top" data-eb-select="header" tabindex="{{ $isEditorPreview ? '0' : '-1' }}">
    <a class="brand" {!! $linkAttributes($homeLink) !!} data-eb-select="header" data-eb-field="theme_name">@if($logoUrl)<img class="site-logo" src="{{ $logoUrl }}" alt="{{ data_get($themeSettings, 'logo_alt') ?: data_get($themeSettings, 'theme_name') ?: $tenant->name }}" data-eb-field="logo_url">@endif<span>{{ data_get($themeSettings, 'theme_name') ?: $tenant->brandProfile?->display_name ?: $tenant->name }}</span></a>
    <nav class="nav" aria-label="Main navigation">@foreach($navigation as $item)@php($itemLink = $link(data_get($item, 'url')))<a {!! $linkAttributes($itemLink) !!} data-eb-select="navigation" data-eb-navigation-index="{{ $loop->index }}" data-eb-field="navigation_label">{{ data_get($item, 'label') }}</a>@endforeach @if($storefront['is_retail_starter'] && ! $isDraftPreview)@include('managed-website.storefront-actions')@endif</nav>
    @if($isSawyer && !$isDraftPreview)<div class="sawyer-actions">@if($storefront['can_account'])<a href="{{ route('managed-website.store.account') }}">Account</a>@endif @if($storefront['can_cart'])<a href="{{ route('managed-website.store.cart') }}">Bag</a>@endif</div>@endif
    <details class="mobile-nav" data-eb-select="header"><summary>Menu</summary><nav aria-label="Mobile navigation">@foreach($navigation as $item)@php($itemLink = $link(data_get($item, 'url')))<a {!! $linkAttributes($itemLink) !!} data-eb-select="navigation" data-eb-navigation-index="{{ $loop->index }}" data-eb-field="navigation_label">{{ data_get($item, 'label') }}</a>@endforeach @if($storefront['is_retail_starter'] && ! $isDraftPreview)@include('managed-website.storefront-actions')@endif</nav></details>
</header>
@foreach((array) $version->blocks as $block)
    @continue(data_get($block, 'hidden') === 'true')
    @php($type = (string) data_get($block, 'type'))
    @php($blockAttributes = 'data-eb-select="section" data-eb-block-index="'.$loop->index.'" tabindex="'.($isEditorPreview ? '0' : '-1').'"')
    @if($type === 'hero')
        @php($ctaLink = $link(data_get($block, 'cta_url')))
        <section class="hero" style="--hero-image:url('{{ $mediaUrls->forSite($site, data_get($block, 'image_url')) }}')" {!! $blockAttributes !!} data-eb-field="image">@if(data_get($block, 'image_alt') && $mediaUrls->forSite($site, data_get($block, 'image_url')))<span class="sr-only" role="img" aria-label="{{ data_get($block, 'image_alt') }}"></span>@endif<div class="site-shell hero__content"><p class="eyebrow" data-eb-field="label">{{ data_get($block, 'label') }}</p><h1 data-eb-field="heading">{{ data_get($block, 'heading') }}</h1>@if(data_get($block, 'body'))<p class="copy" data-eb-field="body">{{ data_get($block, 'body') }}</p>@endif @if(data_get($block, 'cta_url') && data_get($block, 'cta_label'))<a class="button" {!! $linkAttributes($ctaLink) !!} data-eb-select="section" data-eb-block-index="{{ $loop->index }}" data-eb-field="cta_label">{{ data_get($block, 'cta_label') }}</a>@endif</div></section>
    @elseif($type === 'service_cards' || $type === 'trust_bar')
        <section class="section {{ $type === 'trust_bar' ? 'section--soft' : '' }}" {!! $blockAttributes !!}><div class="site-shell">@if(data_get($block, 'heading'))<p class="eyebrow" data-eb-field="label">{{ data_get($block, 'label') }}</p><h2 data-eb-field="heading">{{ data_get($block, 'heading') }}</h2>@endif @if(data_get($block, 'body'))<p class="copy" data-eb-field="body">{{ data_get($block, 'body') }}</p>@endif <div class="{{ $type === 'trust_bar' ? 'trust' : 'card-grid' }}">@foreach((array) data_get($block, 'items', []) as $item)<article class="{{ $type === 'trust_bar' ? 'trust__item' : 'card' }}" data-eb-select="section" data-eb-block-index="{{ $loop->parent->index }}" data-eb-item-index="{{ $loop->index }}">@if($mediaUrls->forSite($site, data_get($item, 'image_url')))<img src="{{ $mediaUrls->forSite($site, data_get($item, 'image_url')) }}" alt="{{ data_get($item, 'image_alt') }}" data-eb-field="item_image">@endif
@if(data_get($item, 'heading'))<h3 data-eb-field="item_heading">{{ data_get($item, 'heading') }}</h3>@endif
@if(data_get($item, 'body'))<p data-eb-field="item_body">{{ data_get($item, 'body') }}</p>@endif</article>@endforeach</div></div></section>
    @elseif($type === 'product_grid')
        @include('managed-website.product-cards')
    @elseif($type === 'image_with_text')
        @php($ctaLink = $link(data_get($block, 'cta_url')))
        <section class="section" {!! $blockAttributes !!}><div class="site-shell split {{ data_get($block, 'image_position') === 'right' ? 'split--reverse' : '' }}"><div class="split__image">@if($mediaUrls->forSite($site, data_get($block, 'image_url')))<img src="{{ $mediaUrls->forSite($site, data_get($block, 'image_url')) }}" alt="{{ data_get($block, 'image_alt') }}" data-eb-select="section" data-eb-block-index="{{ $loop->index }}" data-eb-field="image">@endif</div><div><p class="eyebrow" data-eb-field="label">{{ data_get($block, 'label') }}</p><h2 data-eb-field="heading">{{ data_get($block, 'heading') }}</h2><p class="copy" data-eb-field="body">{{ data_get($block, 'body') }}</p>@if(data_get($block, 'cta_url') && data_get($block, 'cta_label'))<a class="button" {!! $linkAttributes($ctaLink) !!} data-eb-select="section" data-eb-block-index="{{ $loop->index }}" data-eb-field="cta_label">{{ data_get($block, 'cta_label') }}</a>@endif</div></div></section>
    @elseif($type === 'gallery')
        <section class="section section--soft" {!! $blockAttributes !!}><div class="site-shell"><p class="eyebrow" data-eb-field="label">{{ data_get($block, 'label') }}</p><h2 data-eb-field="heading">{{ data_get($block, 'heading') }}</h2><div class="gallery">@foreach((array) data_get($block, 'items', []) as $item)@if($mediaUrls->forSite($site, data_get($item, 'image_url')))<img src="{{ $mediaUrls->forSite($site, data_get($item, 'image_url')) }}" alt="{{ data_get($item, 'image_alt') }}" data-eb-select="section" data-eb-block-index="{{ $loop->parent->index }}" data-eb-item-index="{{ $loop->index }}" data-eb-field="item_image">@endif
@endforeach</div></div></section>
    @elseif($type === 'faq_list')
        <section class="section" {!! $blockAttributes !!}><div class="site-shell"><p class="eyebrow" data-eb-field="label">{{ data_get($block, 'label') }}</p><h2 data-eb-field="heading">{{ data_get($block, 'heading') }}</h2><div class="faq">@foreach((array) data_get($block, 'items', []) as $item)<details data-eb-select="section" data-eb-block-index="{{ $loop->parent->index }}" data-eb-item-index="{{ $loop->index }}"><summary data-eb-field="item_heading">{{ data_get($item, 'heading') }}</summary><p data-eb-field="item_body">{{ data_get($item, 'body') }}</p></details>@endforeach</div></div></section>
    @elseif($type === 'testimonial')
        <section class="section section--soft" {!! $blockAttributes !!}><div class="site-shell"><p class="eyebrow" data-eb-field="label">{{ data_get($block, 'label', 'Customer-first service') }}</p><blockquote class="quote" data-eb-field="body">“{{ data_get($block, 'body') }}”</blockquote>@if(data_get($block, 'heading'))<strong data-eb-field="heading">{{ data_get($block, 'heading') }}</strong>@endif</div></section>
    @elseif($type === 'contact_form')
        @if(collect($businessContact)->filter()->isNotEmpty())
            <section class="section" aria-label="Business contact details"><div class="site-shell"><dl class="business-contact">
                @if(data_get($businessContact, 'email'))@php($emailLink = $link('mailto:'.$businessContact['email']))<div><dt>Email</dt><dd><a {!! $linkAttributes($emailLink) !!}>{{ $businessContact['email'] }}</a></dd></div>@endif
                @if(data_get($businessContact, 'phone'))<div><dt>Phone</dt><dd>@if($contactPhone !== '')@php($phoneLink = $link('tel:'.$contactPhone))<a {!! $linkAttributes($phoneLink) !!}>{{ $businessContact['phone'] }}</a>@else{{ $businessContact['phone'] }}@endif</dd></div>@endif
                @if(data_get($businessContact, 'hours'))<div><dt>Hours</dt><dd>{{ $businessContact['hours'] }}</dd></div>@endif
                @if(data_get($businessContact, 'service_area'))<div><dt>Service area</dt><dd>{{ $businessContact['service_area'] }}</dd></div>@endif
            </dl></div></section>
        @endif
        <section class="section section--soft" id="contact" {!! $blockAttributes !!}><div class="site-shell contact-card"><p class="eyebrow" data-eb-field="label">{{ data_get($block, 'label', 'Contact') }}</p><h2 data-eb-field="heading">{{ data_get($block, 'heading', 'Contact us') }}</h2>@if(data_get($block, 'body'))<p class="copy" data-eb-field="body">{{ data_get($block, 'body') }}</p>@endif @if(session('website_form_status'))<p role="status">{{ session('website_form_status') }}</p>@endif @if($isDraftPreview)<button class="button" type="button" data-eb-select="section" data-eb-block-index="{{ $loop->index }}" data-eb-field="form">Preview form</button>@else
            <form method="POST" action="{{ route('managed-website.forms.submit', ['page' => $page], false) }}">
                @csrf
                <input type="hidden" name="attempt" value="{{ \Illuminate\Support\Str::uuid() }}">
                <input type="text" name="website" hidden tabindex="-1" autocomplete="off">
                @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
                <label class="field">Name<input required name="name" autocomplete="name" maxlength="190" value="{{ is_string(old('name')) ? old('name') : '' }}"></label>
                <label class="field">Email<input required type="email" name="email" autocomplete="email" maxlength="190" value="{{ is_string(old('email')) ? old('email') : '' }}"></label>
                <label class="field">Phone (optional)<input type="tel" name="phone" autocomplete="tel" maxlength="80" value="{{ is_string(old('phone')) ? old('phone') : '' }}"></label>
                <label class="field">How can we help?<textarea required name="message" maxlength="4000">{{ is_string(old('message')) ? old('message') : '' }}</textarea></label>
                <button class="button" type="submit">Send message</button>
            </form>
        @endif</div></section>
    @else
        @php($ctaLink = $link(data_get($block, 'cta_url')))
        <section class="section {{ $type === 'cta' ? 'section--soft' : '' }}" {!! $blockAttributes !!}><div class="site-shell">@if(data_get($block, 'label'))<p class="eyebrow" data-eb-field="label">{{ data_get($block, 'label') }}</p>@endif @if(data_get($block, 'heading'))<h2 data-eb-field="heading">{{ data_get($block, 'heading') }}</h2>@endif @if(data_get($block, 'body'))<p class="copy" data-eb-field="body">{{ data_get($block, 'body') }}</p>@endif @if($mediaUrls->forSite($site, data_get($block, 'image_url')))<img src="{{ $mediaUrls->forSite($site, data_get($block, 'image_url')) }}" alt="{{ data_get($block, 'image_alt') }}" style="border-radius:var(--corner);max-width:100%" data-eb-select="section" data-eb-block-index="{{ $loop->index }}" data-eb-field="image">@endif @if(data_get($block, 'cta_url') && data_get($block, 'cta_label'))<a class="button" {!! $linkAttributes($ctaLink) !!} data-eb-select="section" data-eb-block-index="{{ $loop->index }}" data-eb-field="cta_label">{{ data_get($block, 'cta_label') }}</a>@endif</div></section>
    @endif
@endforeach
<footer class="site-footer" data-eb-select="footer" tabindex="{{ $isEditorPreview ? '0' : '-1' }}"><div class="site-shell site-footer__grid"><div><a class="brand" {!! $linkAttributes($homeLink) !!} data-eb-select="footer" data-eb-field="theme_name">{{ data_get($themeSettings, 'theme_name') ?: $tenant->name }}</a><p data-eb-field="footer_tagline">{{ data_get($footer, 'tagline') }}</p>@if(data_get($businessContact, 'email'))@php($footerEmailLink = $link('mailto:'.$businessContact['email']))<p><a style="margin-left:0" {!! $linkAttributes($footerEmailLink) !!}>{{ $businessContact['email'] }}</a></p>@endif<p data-eb-field="footer_copyright">{{ data_get($footer, 'copyright') ?: '© '.now()->year.' '.(data_get($themeSettings, 'theme_name') ?: $tenant->name) }}</p></div><nav class="site-footer__links" aria-label="Footer navigation">@foreach($navigation as $item)@php($itemLink = $link(data_get($item, 'url')))<a {!! $linkAttributes($itemLink) !!} data-eb-select="navigation" data-eb-navigation-index="{{ $loop->index }}" data-eb-field="navigation_label">{{ data_get($item, 'label') }}</a>@endforeach</nav></div></footer>
@if($isEditorPreview)
<script>
    (() => {
        const send = (element, source) => {
            const field = (source instanceof Element ? source.closest('[data-eb-field]')?.dataset.ebField : null) ?? element.dataset.ebField ?? null;
            const selection = {
                type: 'everbranch.website.editor.select',
                kind: element.dataset.ebSelect,
                blockIndex: element.dataset.ebBlockIndex ?? null,
                itemIndex: element.dataset.ebItemIndex ?? null,
                navigationIndex: element.dataset.ebNavigationIndex ?? null,
                field,
            };
            window.parent.postMessage(selection, window.location.origin);
        };
        document.addEventListener('click', (event) => {
            const element = event.target.closest('[data-eb-select]');
            if (!element) return;
            event.preventDefault();
            event.stopPropagation();
            send(element, event.target);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            const element = event.target.closest('[data-eb-select]');
            if (!element) return;
            event.preventDefault();
            send(element, event.target);
        });
    })();
</script>
@endif
</body>
</html>
