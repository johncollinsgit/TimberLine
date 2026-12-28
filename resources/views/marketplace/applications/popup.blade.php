<!doctype html>
<html lang="en" @if($basketPreview ?? false) data-basket-preview @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title') · {{ $marketBrand::name() }}</title>
    @if($basketPreview ?? false) @include('marketplace.partials.basket-head') @endif
    @vite('resources/css/marketplace.css')
    @stack('head')
    <style>
        html,body{background:#fffef9;color:#183d2c;margin:0}
        main[data-application-popup]{padding:clamp(.8rem,3vw,1.25rem);min-width:0;overflow-wrap:anywhere}
        .mm-call.page-shell,.mm-call section.paper{width:100%;padding:0;border:0;margin:0;background:none}
        .mm-call h1{font-size:clamp(1.5rem,5vw,1.95rem);margin:0 0 .35rem;line-height:1.14}
        .mm-call p,.mm-call .call-note{margin:.28rem 0;line-height:1.4;font-size:.92rem}
        .mm-call .call-note{padding:.25rem .6rem}
        .mm-call section.paper{border-radius:0;margin-top:.5rem}
        .mm-call .event-costs{display:flex;flex-wrap:wrap;gap:2px .8rem;font-size:.92rem}
        #maker-application{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem}
        #maker-application .full{grid-column:1/-1}
        #maker-application :is(fieldset,label,div,input,select,textarea){min-width:0;max-width:100%}
        #maker-application :is(label,legend){font-size:.94rem;line-height:1.35}
        #maker-application :is(input:not([type=checkbox]),select,textarea){width:100%;font-size:16px;min-height:44px;padding:.54rem .65rem}
        #maker-application textarea{min-height:55px;height:3.7rem;resize:vertical}
        #maker-application .application-group{gap:.7rem;margin:0;padding-top:.5rem}
        #maker-application .application-group:has(>legend:first-child + :last-child){border:0;padding:0}
        #maker-application .application-group:has(>legend:first-child + :last-child) legend{position:absolute;clip-path:inset(50%);width:1px;height:1px;overflow:hidden}
        #maker-application .application-group legend{font-size:1.05rem}
        #maker-application [data-answer-row] small{font-size:.86rem;line-height:1.3;margin-bottom:.22rem}
        #maker-application .shop-details{border-radius:.65rem;background:#edf1e9;padding:.2rem .7rem}
        #maker-application .shop-details summary{list-style:none;display:flex;align-items:center;gap:8px;font-size:.95rem;line-height:1.4;min-height:44px;padding:0}
        #maker-application .shop-details summary::-webkit-details-marker{display:none}
        #maker-application .shop-details summary::after{content:"";width:12px;height:12px;flex:none;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg);margin-inline:auto 4px}
        #maker-application .shop-details[open] summary::after{transform:translateY(2px) rotate(225deg)}
        #maker-application .shop-details .shop-summary{display:grid;gap:.12rem;padding-block:.3rem}
        #maker-application .shop-details .shop-summary>span{font-size:.85rem;font-weight:400;color:#43584d}
        #maker-application .shop-details>label{display:block;margin:.35rem 0 .7rem}
        #maker-application .samples{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,6.25rem),1fr));gap:.55rem;margin:.35rem 0}
        #maker-application .samples img{width:100%}
        #maker-application .inline-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:stretch;margin:0;gap:.5rem}
        #maker-application .inline-actions > :only-child{grid-column:1/-1}
        .mm-call .button.compact{min-height:44px;padding:.65rem .75rem;border-radius:.65rem;justify-content:center;text-align:center;white-space:normal;font-size:1rem}
        .application-errors{color:#852e1f;margin-bottom:.8rem}
        .application-errors ul{padding-left:1.25rem;margin:.25rem 0}
        .popup-success .button{width:100%;margin-top:.75rem}
        @media(max-width:460px){#maker-application{grid-template-columns:minmax(0,1fr)}}
    </style>
</head>
<body>
<main data-application-popup>
    @if($errors->any())
        <div class="application-errors" role="alert">
            <strong>Check your application</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
