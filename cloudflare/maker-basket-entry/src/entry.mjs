// Discovery paths match MarketplaceBasketAlias. The Worker also handles public recruitment links.
export function pair(profile = 'markets') {
    const markets = 'https://marketsandmakers.com';
    const basket = 'https://makerandbasket.com';
    if (profile === 'markets') return {primary: markets, alias: basket, name: 'Markets &amp; Makers'};
    if (profile === 'basket') return {primary: basket, alias: markets, name: 'Maker &amp; Basket'};
    throw new Error('Unknown marketplace profile');
}
const pages = new Set([
    '/', '/shop', '/markets', '/makers', '/stories', '/market-feed', '/watch', '/watch/clips', '/sell', '/seller-fees',
    '/join', '/join/shopper', '/join/maker', '/join/organizer', '/invite', '/invite/market',
]);
const slug = '[a-z0-9][a-z0-9-]{0,149}';
const detail = new RegExp('^/(?:(?:makers|markets|products|shop/category)/' + slug +
    '|shop/goods/' + slug + '/' + slug + '|watch/[1-9][0-9]{0,17})$');

function missing(mark, signIn, {primary, name}) {
    const shop = `<a href="${primary}/shop">Shop goods</a>`;
    const markets = `<a href="${primary}/markets">Find markets</a>`;
    const links = signIn ? `<a href="${primary}/account">Sign in</a>${shop}` : shop + markets;
    return `<!doctype html>
<html lang="en"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#fcfaf2">
<title>Page unavailable · ${name}</title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100svh;display:grid;place-items:center;background:#fcfaf2;color:#262e25;font:16px/1.5 system-ui,sans-serif}
main{padding:28px 20px;width:min(100%,30rem);text-align:center}
header{font:22px Georgia,serif;color:#35462d}
svg{display:block;width:92px;height:92px;margin:0 auto 6px}
h1{margin:26px 0 18px;font:normal clamp(25px,6vw,32px)/1.15 Georgia,serif;text-wrap:balance}
nav{display:flex;flex-wrap:wrap;gap:10px;justify-content:center}
a{display:grid;place-items:center;min-height:48px;padding:10px 18px;border-radius:12px;border:1px solid #354b36;color:#354b36;text-decoration:none;font-weight:600;flex:1 1 145px}
a:first-child{background:#354b36;color:white}
a:focus-visible{outline:3px solid #aa542d;outline-offset:3px}
</style></head><body>
<main><header><span aria-hidden="true">${mark}</span>${name}</header>
<h1>${signIn ? 'Sign in to ' + name : 'This link isn’t available'}</h1>
<nav aria-label="Continue on ${name}">${links}</nav>
</main></body></html>`;
}

export function handle(request, mark, profile = 'markets') {
    const brand = pair(profile);
    const {alias, primary} = brand;
    const headers = {
        'Cache-Control': 'no-store, private',
        'Referrer-Policy': 'no-referrer',
        'X-Robots-Tag': 'noindex',
        'Content-Security-Policy': "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
    };
    const url = new URL(request.url);
    const host = request.headers.get('host')?.toLowerCase();
    const exactHost = url.origin === alias && (!host || host === url.host || host === url.host + ':443');
    const read = request.method === 'GET' || request.method === 'HEAD';
    const clean = request.url === alias + url.pathname &&
        !request.headers.has('authorization') && !request.headers.has('transfer-encoding') &&
        !request.headers.has('content-length') && request.body == null;

    if (exactHost && read && clean && (pages.has(url.pathname) || detail.test(url.pathname))) {
        // An explicit empty fragment prevents the browser from inheriting the original one.
        headers.Location = primary + url.pathname + '#';
        return new Response(null, { status: 302, headers });
    }

    headers['Content-Type'] = 'text/html; charset=utf-8';
    const page = exactHost && request.method === 'GET' && request.headers.get('accept')?.includes('text/html');
    return new Response(page ? missing(mark, clean && url.pathname === '/account', brand) : null, { status: 404, headers });
}
