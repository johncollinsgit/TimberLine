// Build Vite and run PastMarketMakersTest with BASKET_PREVIEW_FIXTURES=1.
import {chromium, webkit} from '@playwright/test'
import assert from 'node:assert/strict'
import {readFileSync, statSync} from 'node:fs'
import {resolve, sep} from 'node:path'

const fixtures = resolve('storage/framework/testing/basket-review')
const assets = resolve('public')
const pages = new Map()
for (const file of ['archive','finder','holiday','holly','frost']) {
    const body = readFileSync(resolve(fixtures, file + '.html'), 'utf8')
    const path = file === 'archive' ? '/markets/past-makers' : file === 'finder' ? '/markets'
        : new URL(body.match(/<link rel="canonical" href="([^"]+)"/)[1]).pathname
    pages.set(path, body)
}
for (const [engine, width] of [[webkit, 375],[chromium, 320],[chromium, 1366]]) {
    const browser = await engine.launch()
    try {
        const page = await browser.newPage({viewport:{width,height:840}, hasTouch:width < 700,
            reducedMotion:'reduce', serviceWorkers:'block'})
        page.setDefaultTimeout(6000)
        const errors = []
        page.on('pageerror', error => errors.push(error.message))
        await page.route('**/*', route => {
            const url = new URL(route.request().url())
            if (url.hostname !== 'marketsandmakers.test') return route.abort()
            if (pages.has(url.pathname)) return route.fulfill({contentType:'text/html', body:pages.get(url.pathname)})
            const path = resolve(assets, '.' + url.pathname)
            if (path.startsWith(assets + sep) && statSync(path, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path})
            return route.fulfill({json:{}})
        })
        async function inspect(name) {
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name + ' overflow at ' + width)
            if (process.env.BASKET_PREVIEW_FIXTURES && width === 375)
                await page.screenshot({path:resolve(fixtures, name + '-phone.png')})
        }
        await page.goto('http://marketsandmakers.test/markets')
        await inspect('finder')
        await page.locator('.market-past-link').click()
        const input = page.locator('.archive-search input')
        await input.waitFor()
        assert.equal(await page.locator('.archive-event:visible').count(), 13)
        await input.fill('Yellow Daisy Knox')
        assert.equal(await page.locator('.archive-matches a:visible').count(), 1)
        assert.match(await page.locator('.archive-matches a:visible').innerText(), /Knox Handmade Toys/)
        await input.fill('')
        await inspect('archive')
        await page.getByRole('button',{name:'Pottery',exact:true}).click()
        await page.locator('.archive-matches a').filter({hasText:'Moorecraft Gifts'}).waitFor()
        await inspect('pottery')
        await input.fill('Holiday Fair pottery')
        assert.equal(await page.locator('.archive-event:visible').count(), 1)
        await page.locator('.archive-matches a').filter({hasText:'Moorecraft Gifts'}).click()
        const open = page.locator('details.past-card[open]')
        await open.waitFor()
        assert.match(await open.innerText(), /Moorecraft Gifts/)
        assert.match(await page.locator('.past-event-name').innerText(), /Holiday Fair · Dec 3–5, 2026/)
        assert.equal(await open.locator('a[href^="http"]').count(), 0)
        await inspect('result')
        await page.reload()
        await open.waitFor()
        const field = page.locator('.past-controls input')
        await field.fill('nothing-named-this')
        await page.locator('.past-none button').click()
        assert.equal(await page.locator('.past-card:visible').count(), 12)
        await page.locator('.past-more').click()
        assert.equal(await page.locator('.past-card:visible').count(), 24)
        await page.locator('.past-all').click()
        await input.fill('Holly Jolly pottery')
        await page.locator('.archive-matches a').filter({hasText:'Temunah Pottery'}).click()
        await open.waitFor()
        assert.match(await open.innerText(), /Temunah Pottery/)
        assert.doesNotMatch(await open.innerText(), /Booth|undefined/)
        await field.fill('')
        await page.locator('.past-makers').evaluate(el => el.scrollIntoView())
        await inspect('holly')
        await page.goto('http://marketsandmakers.test/markets/frosty-farmer2027-01-02#past-makers')
        await page.locator('.past-controls select').selectOption('2026-04-18')
        await field.fill('candles 77')
        assert.equal(await page.locator('.past-card:visible').count(),1)
        assert.match(await page.locator('.past-card:visible').innerText(),/Modern Forestry/)
        assert.deepEqual(errors, [])
        console.log(engine.name(), width, 'past market search, matched card, exact reload, filter reset and booth dates passed')
    } finally {
        await browser.close()
    }
}
