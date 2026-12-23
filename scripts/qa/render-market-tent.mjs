// Run after build-market-tent.py. Only local assets are used.
import { chromium } from '@playwright/test';
import { pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
const dir = resolve('public/images/marketplace/tent');
const browser = await chromium.launch();
try {
    const page = await browser.newPage();
    await page.goto(pathToFileURL(dir+'/../basket/offline.html').href);
    async function render(file,width,height,body) {
        await page.setViewportSize({width, height});
        await page.setContent('<!doctype html><base href="'+pathToFileURL(dir+'/').href+'"><style>body{margin:0;display:grid;place-items:center;height:100vh}</style>'+body);
        await page.evaluate(async () => {
            await Promise.all([...document.images].map(img => img.decode()));
            await document.fonts.ready;
        });
        await page.screenshot({path:dir+'/'+file,omitBackground:true});
    }
    for (const px of [192,512]) {
        await render('app-'+px+'.png',px,px,'<style>body{background:#faf7ef}</style><img width="'+Math.round(px*.88)+'" src="mark.svg">');
    }
    await render('mark-mail.png',200,200,'<img src="mark.svg" width="200">');
    await render('wordmark-mail.png',712,240,'<img src="ink.svg" width="712">');
    await render('between-saturdays.jpg',1200,630,`<style>
        @font-face {font-family:brand;src:url('../basket/baskervville.woff2')}
        body{background:#faf7ef;color:#283d2c;display:flex;flex-direction:column;align-items:flex-start;justify-content:center}
        .scene{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;mask-image:linear-gradient(to right, transparent 25%,black 77%)}
        header,h1{position:relative;margin-left:72px}
        h1{font:76px/1.04 brand;margin-block:44px 24px;letter-spacing:-2px}
        </style><img class="scene" src="../welcome/market.webp"><header><img src="ink-wide.svg" width="446"></header><h1>Find us between<br>Saturdays.</h1>`);
} finally { await browser.close(); }
