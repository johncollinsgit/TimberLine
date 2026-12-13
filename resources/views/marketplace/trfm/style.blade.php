<style>
    @font-face{font-family:Barlow;src:url(/fonts/marketplace/barlow-regular.woff2) format("woff2");font-display:swap}
    @font-face{font-family:Barlow;src:url(/fonts/marketplace/barlow-semibold.woff2) format("woff2");font-weight:600 900;font-display:swap}
    :root{--sans:Barlow,system-ui,sans-serif;--ink:#173e34;--paper:#faf9f2;--line:#dde2d6;--rust:#a74429;font:16px/1.4 var(--sans);color:var(--ink);background:var(--paper)}
    *{box-sizing:border-box}
    body,h1,h2,h3,p,ol{margin:0}
    [hidden]{display:none!important}
    a{color:inherit;text-decoration:none}
    button,select,input{font:inherit;color:inherit}
    button,summary,select{cursor:pointer}
    :focus-visible{outline:3px solid #ce6d28;outline-offset:3px}
    h1{font:400 clamp(34px,4.1vw,55px)/1 Georgia,serif;letter-spacing:-.044em;text-wrap:balance}
    h2{font-size:1.35rem;letter-spacing:-.03em}
    p{line-height:1.5;color:#4f6358;margin:10px 0 18px}
    small,.meta{font-size:.91rem;color:#5e6c60;line-height:1.35}
    .gate{display:grid;width:min(920px,92%);grid-template-columns:1fr 1.06fr;margin:8svh auto;align-items:stretch;box-shadow:0 20px 70px #26472e19;border:1px solid var(--line);border-radius:26px;background:white;overflow:hidden}
    .gate-art{background:#322922 url(/images/marketplace/events/trfm-merry-market.jpg) center/contain no-repeat}
    .gate-copy{padding:clamp(24px,4vw,57px)}
    .gate h1{font-size:clamp(34px,4vw,47px)}
    .gate .label{color:var(--rust);margin:28px 0 12px}
    .gate label,.close-grid label,summary{font-weight:600}
    .gate input,.filters input,.filters select,.close-grid input,#record select{background:white;border:1px solid #a7b8ac;padding:10px 12px;min-width:0;width:100%;border-radius:10px;min-height:46px}
    .gate input,.close-grid input{display:block;margin:6px 0 14px}
    .gate .btn{width:100%}
    [role=alert]{color:#962e1e}
    .shell{display:grid;grid-template-columns:224px minmax(0,1fr);min-height:100svh}
    .rail{position:sticky;top:0;height:100svh;display:flex;flex-direction:column;gap:35px;background:#123d32;color:#fffcf1;padding:30px 15px 18px}
    .identity,.rail nav a,.banner,.buttons,.btn,.subhead,.row,.task,.filters,.tag,.options,.rail form{display:flex;align-items:center;gap:12px}
    .identity{padding:0 6px;font-size:17px;line-height:1.12}
    .identity img{border-radius:12px;outline:1px solid #fff5}
    .rail nav{display:grid;gap:5px}
    .rail nav a,.plain,.btn,.task{font-weight:600;border-radius:11px;padding:11px 15px;min-height:44px}
    .rail nav a{color:#f5f9e8}
    .rail nav svg{fill:none;stroke:currentColor;stroke-width:1.75;stroke-linejoin:round;stroke-linecap:round;width:21px;height:21px}
    .rail nav a:hover,.rail .plain:hover{background:#ffffff15}
    .rail nav a[aria-current]{background:#fbf7e8;color:var(--ink)}
    .rail form{margin-top:auto;justify-content:space-between;gap:0}
    .plain,.task{border:none;background:none}
    .workspace{width:min(100%,1300px);min-width:0;margin:auto;margin-block:0;padding:0 clamp(18px,3.2vw,54px) 50px}
    .banner{margin:20px 0 24px;flex-wrap:wrap;gap:6px 12px}
    .banner span,.tag{border-radius:6px;background:#f5e9c8;font-size:14px;padding:4px 9px;font-weight:600;color:#72491b}
    .feature{isolation:isolate;position:relative;display:grid;grid-template-columns:1fr auto;gap:20px;align-items:center;background:#143c30;color:#fff8e4;padding:clamp(24px,3.3vw,46px);overflow:hidden;border-radius:22px}
    .feature::before{content:'';z-index:-1;position:absolute;inset:0;background:linear-gradient(100deg,#10382ff7 10%,#143c30df 49%,#12292055),url(/images/marketplace/welcome/blue-ridge.webp) center 58%/cover}
    .poster{display:block;width:clamp(130px,16vw,221px);transform:rotate(4deg);box-shadow:0 8px 24px #070f0970;border-radius:8px;border:4px solid #fff5dc;overflow:hidden}
    .poster img{display:block;width:100%;aspect-ratio:4/5}
    .label{font-weight:600;letter-spacing:.105em;text-transform:uppercase;font-size:.8rem;color:#fcd890;margin-bottom:14px}
    .feature p{color:inherit;margin:14px 0 24px}
    .buttons{flex-wrap:wrap;gap:9px}
    .btn{justify-content:center;line-height:1.18;border:1px solid #c5d1c0;background:white;text-align:center}
    .gold{background:#fcd886;color:#24391d;border-color:#fcd886}
    .solid{color:white;background:#164937;border-color:#164937}
    .glass{color:white;background:#143c3050;border-color:#fff8}
    .btn:hover,.total:hover{box-shadow:0 2px 10px #13382f19;border-color:#ba853e}
    .under{font-weight:600;text-decoration:underline;text-underline-offset:3px}
    .totals,.columns,.close-grid,.stack{display:grid;gap:16px}
    .totals{grid-template-columns:repeat(4,minmax(0,1fr));margin:20px 0}
    .columns{grid-template-columns:repeat(2,minmax(0,1fr))}
    .panel,.total,#record{background:white;padding:22px;border-radius:17px;border:1px solid var(--line)}
    .total{display:grid;gap:8px;text-align:left}
    .total strong{font-size:clamp(25px,2.3vw,36px);letter-spacing:-.04em;line-height:1.1;font-variant-numeric:tabular-nums}
    .task,.row,.schedule li{border-top:1px solid var(--line)}
    .task{width:100%;border-radius:0;padding:14px 0;line-height:1.28;text-align:left}
    .task:hover,.row:hover{background:#f7faf4}
    .task .tag{min-width:31px;justify-content:center}
    .task span:last-child,.row>.btn:last-child{margin-left:auto}
    .panel h2{margin-bottom:12px}
    .schedule{padding:0;list-style:none}
    .schedule li{display:grid;grid-template-columns:78px 1fr;gap:10px;padding:10px 0}
    .schedule b{color:#96501e}
    .subhead,.filters,.options{justify-content:space-between;margin-bottom:20px;flex-wrap:wrap}
    .filters input{flex:1 1 180px}
    .filters select{width:auto}
    .list{padding:0 18px}
    .list+.panel{margin-top:18px}
    .row{padding:14px 0;flex-wrap:wrap;gap:8px}
    .row:first-child{border:0}
    .vendor{flex:1 1 160px;display:grid;justify-items:start;text-align:left;padding:4px;background:none;border:none;min-width:0;overflow-wrap:anywhere}
    .vendor b{font-size:18px}
    .row .booth{background:#e9f0e2;min-width:62px;border:none;max-width:100%;overflow-wrap:anywhere}
    .done{background:#ebf4e9;color:#26593c}
    .options{margin:14px 0}
    .close-grid{margin-top:14px;grid-template-columns:repeat(3,minmax(0,1fr))}
    #record{width:min(430px,92%);color:inherit}
    #record::backdrop{background:#061d17aa}
    #record form{float:right}
    #record h2{margin-top:5px;overflow-wrap:anywhere}
    #record label{display:flex;align-items:center;gap:10px;min-height:44px;font-weight:600}
    #record input{width:20px;height:20px;accent-color:#255241}
    #record .buttons{margin-top:14px}
    #notice:not(:empty){position:fixed;bottom:5vh;left:50%;transform:translateX(-50%);max-width:90vw;width:max-content;padding:12px 18px;border-radius:12px;background:#103e32;color:white;z-index:5}
    @media(max-width:1080px){
        .shell{display:block}
        .rail{position:static;height:auto;display:grid;grid-template-columns:1fr auto;gap:12px;padding:14px 20px 9px}
        .rail nav{display:flex;grid-column:1/-1;grid-row:2;justify-content:space-around}
        .rail form{margin:0}
        .rail nav a{padding:9px}
    }
    @media(max-width:760px){
        .gate{display:block;margin:4svh auto}
        .gate-art{height:140px;background-size:cover;background-position:50% 37%}
        .gate-copy img{width:134px}
        .gate .label{margin-top:18px}
        .rail{display:flex;flex-direction:row;justify-content:space-between;align-items:center;gap:2px;padding:10px}
        .identity{font-size:15px;padding:0;gap:7px}
        .identity img{width:34px;height:34px}
        .rail .plain{font-size:14px;padding:6px}
        .rail nav{position:fixed;inset:auto 0 0;background:#123d32;display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:0;padding:6px 2px calc(6px + env(safe-area-inset-bottom));z-index:4}
        .rail nav a{font-size:clamp(11px,2.95vw,14px);padding:8px 0;flex-direction:column;gap:4px;text-align:center;justify-content:flex-start;line-height:1.15;letter-spacing:-.03em}
        .workspace{padding:0 12px calc(95px + env(safe-area-inset-bottom))}
        .banner{margin:14px 0;align-items:start;flex-wrap:nowrap;gap:8px}
        .banner span{font-size:12px;padding:4px 6px;flex-shrink:0}
        .banner small{font-size:12px}
        .feature{display:block;padding:20px 17px}
        .feature h1{font-size:clamp(26px,7.5vw,40px);max-width:74%}
        .feature .label{font-size:11px;letter-spacing:.06em}
        .poster{position:absolute;right:4%;top:clamp(48px,11vw,64px);width:20%;max-width:102px;border-width:2px}
        .feature p{font-size:14px;margin:18px 0 14px}
        .btn{font-size:15px;padding:9px 11px;gap:5px}
        .feature .btn{flex:1 1 110px}
        .columns,.totals{gap:10px}
        .columns{grid-template-columns:1fr}
        .totals,.close-grid{grid-template-columns:repeat(2,minmax(0,1fr));margin:12px 0}
        .panel,.total{padding:15px}
        .list{padding:0 10px}
        .row{gap:7px}
        .filters select{width:100%}
        #notice:not(:empty){bottom:calc(84px + env(safe-area-inset-bottom))}
    }
    @media print{.rail,.banner,#notice{display:none!important}.shell{display:block}.workspace{padding:0}}
</style>
