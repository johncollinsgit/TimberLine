import test from 'node:test'
import assert from 'node:assert/strict'
import {pastSearch} from '../../public/images/marketplace/basket/past-makers.js'
import {archiveFilter} from '../../public/images/marketplace/basket/market-archive.js'

const march = {when: '2026-03-21', numbers: ['57'], label: 'mar 21 2026 march'}
const april = {when: '2026-04-18', numbers: ['77'], label: 'apr 18 2026 april'}
const candles = (term, day = '') => pastSearch(term, day)('modern forestry soy candles', [april, march])

test('look up a business by market, town and remembered product even without a booth', () => {
    const where = 'Holiday Fair, Greenville, SC · Dec 3–5, 2026'
    const vendor = 'moorecraft gifts pottery'
    assert.equal(archiveFilter('Greenville ceramics', where)(vendor), true)
    assert.equal(archiveFilter('Holiday pottery', where)(vendor), true)
    assert.equal(archiveFilter('Blacksburg pottery', where)(vendor), false)
    assert.equal(archiveFilter('Holiday Fair', where), null)
    assert.equal(archiveFilter('Anderson Soiree', 'Anderson Soirée'), null)
    assert.equal(archiveFilter('soap', where)(vendor), false)
    const single = {when:'2026-12-03', numbers:[], label:'dec 3 5 2026 december'}
    assert.equal(pastSearch('ceramics')(vendor, [single]), single)
    assert.equal(pastSearch('booth 3')(vendor, [single]), undefined)
})

test('a booth belongs to one date, even with a product, month or maker query', () => {
    assert.equal(candles('candles booth 77', march.when), undefined)
    assert.equal(candles('Modern #77', april.when), april)
    assert.equal(candles('march 77'), undefined)
    assert.equal(candles('march candle'), march)
    assert.equal(candles('57'), march)
    assert.equal(candles('7'), undefined)
    assert.equal(pastSearch('candles 1')('soy candles made since 2015', [march]), undefined)
    assert.equal(candles('booth #57 77'), undefined)
    assert.equal(pastSearch('#62')('boutique', [{...april, numbers: ['61','62']}]).when, april.when)
})

test('a season-only entry never counts toward a dated lineup or booth search', () => {
    assert.ok(pastSearch('potter')('ceramic tableware', []))
    assert.ok(pastSearch('mama’s')('mamas homemade', []))
    assert.ok(pastSearch('seasoning bar 864')('theseasoningbar864', []))
    assert.equal(pastSearch('pottery', march.when)('ceramic tableware', []), null)
    assert.equal(pastSearch('#64')('theseasoningbar864', []), null)
})
