import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../resources/js/website-shop-pay.js', import.meta.url), 'utf8');
function harness({submitted = false, handle = () => ({})} = {}) {
    const events = new Map(), clicks = new Map(), calls = [], confirmations = [], redirects = [];
    const message = {textContent: ''};
    let rendered = false;
    const session = {paymentRequest: {paymentMethod: 'fictional-provider-token'},
        addEventListener: (name, handler) => events.set(name, handler),
        completePaymentConfirmationRequest: value => confirmations.push(value),
        completeSessionRequest: () => {}, completeShippingAddressChange: () => {},
        completeDeliveryMethodTypeChange: () => {}, completeDeliveryMethodChange: () => {},
        completePickupLocationChange: () => {}, completePickupLocationFilterChange: () => {},
        completeDiscountCodeChange: () => {}, close: () => {},
    };
    const button = {disabled: false, addEventListener: (name, handler) => clicks.set(name, handler)};
    const root = {dataset: {eventUrl: '/checkout/website/shop-pay/fictional'}, querySelector: () => button};
    const api = {configure: () => {}, build: value => value, createSession: () => session,
        createButton: () => ({render: () => {rendered = true;}})};
    vm.runInNewContext(source, {
        document: {readyState: 'complete', querySelector: selector => ({
            '[data-website-wallet]': root, '#wallet-message': message,
            '#website-wallet-config': {textContent: JSON.stringify({shopId: 12345, clientId: 'fictional', initial: {}, method: 'pickup', submitted})},
            'meta[name="csrf-token"]': {content: 'fictional-csrf'},
        })[selector]},
        window: {ShopPay: {PaymentRequest: api}}, location: {assign: url => redirects.push(url)},
        fetch: async (url, options) => {
            const body = JSON.parse(options.body);
            calls.push(body);
            const data = await handle(body);
            return {ok: true, json: async () => data};
        },
    });
    return {events, clicks, calls, confirmations, redirects, message, button, rendered};
}

test('requires a reviewed server total before the explicit payment confirmation', async () => {
    const h = harness({handle: body => body.event === 'quote' ? {quote_hash: 'a'.repeat(64), payment_request: {total: {amount: '21.75', currencyCode: 'USD'}}} : {}});
    assert.equal(h.rendered, true);
    await h.events.get('paymentconfirmationrequested')();
    assert.deepEqual(h.calls.map(x => x.event), ['quote']);
    assert.match(h.confirmations[0].errors[0].message, /Review/);
    assert.equal(h.confirmations[0].updatedPaymentRequest.total.amount, 21.75);
    await h.events.get('paymentconfirmationrequested')();
    assert.deepEqual(h.calls.map(x => x.event), ['quote', 'submit']);
    assert.equal(h.calls[1].payment_method_token, 'fictional-provider-token');
    assert.equal(h.calls[1].quote_hash, 'a'.repeat(64));
});

test('a lost submission response never sends another payment when Pay is tapped again', async () => {
    const h = harness({handle: body => {
        if (body.event === 'quote') return {quote_hash: 'a'.repeat(64), payment_request: {}};
        throw new Error('Fictional lost response');
    }});
    await h.events.get('paymentconfirmationrequested')();
    await h.events.get('paymentconfirmationrequested')();
    await h.events.get('paymentconfirmationrequested')();
    assert.equal(h.calls.filter(x => x.event === 'submit').length, 1);
    assert.match(h.message.textContent, /already submitted/);
});

test('a provider completion event retrieves status and waits for server-confirmed payment', async () => {
    let paid = false;
    const h = harness({handle: () => paid ? {status: 'paid', confirmation_url: '/checkout/website/success?order=WEB-FICTIONAL'} : {status: 'submitted'}});
    await h.events.get('paymentcomplete')();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(h.redirects.length, 0);
    paid = true;
    h.clicks.get('click')({currentTarget: h.button});
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(h.redirects[0], '/checkout/website/success?order=WEB-FICTIONAL');
    assert.deepEqual(h.calls.map(x => x.event), ['status', 'status']);
});

test('opening a submitted checkout offers recovery without creating another SDK session', () => {
    const h = harness({submitted: true});
    assert.equal(h.rendered, false);
    assert.equal(h.events.size, 0);
    assert.equal(h.clicks.has('click'), true);
    assert.equal(h.calls.length, 0);
});

const marketplaceSource = fs.readFileSync(new URL('../../resources/js/marketplace-wallet.js', import.meta.url), 'utf8');
const requestId = '00000000-0000-4000-8000-000000000123';
const quoteHash = 'b'.repeat(64);
const pickupRequest = amount => ({selectedDeliveryMethodType: 'PICKUP', total: {amount, currencyCode: 'USD'}});

function marketplaceHarness({testMode, wallet = true, sdk = true, lockedEvent} = {}) {
    const events = new Map(), calls = [], configurations = [], renders = [], redirects = [];
    const sessions = [], confirmations = [], closed = [];
    const message = {textContent: ''};
    const root = {dataset: {eventUrl: '/checkout/fictional/shop-pay', confirmationUrl: '/checkout/fictional'}};
    const session = {
        paymentRequest: {paymentMethod: 'fictional-pickup-token'},
        addEventListener: (name, handler) => events.set(name, handler),
        completeSessionRequest: result => sessions.push(result),
        completePaymentConfirmationRequest: result => confirmations.push(result),
        close: () => closed.push(true),
    };
    const api = {
        configure: settings => configurations.push(settings),
        build: request => request,
        createSession: () => session,
        createButton: () => ({render: selector => renders.push(selector)}),
    };
    const elements = wallet ? {
        '[data-marketplace-wallet]': root,
        '#marketplace-wallet-message': message,
        '#marketplace-wallet-config': {textContent: JSON.stringify({
            shopId: 12345, clientId: 'fictional', testMode, group: 'pickup:7', initial: pickupRequest('20.00'),
        })},
        'meta[name="csrf-token"]': {content: 'fictional-csrf'},
    } : {};
    vm.runInNewContext(marketplaceSource, {
        document: {readyState: 'complete', querySelector: selector => elements[selector]},
        window: sdk ? {ShopPay: {PaymentRequest: api}} : {},
        location: {assign: url => redirects.push(url)},
        crypto: {randomUUID: () => requestId},
        fetch: async (url, options) => {
            const body = JSON.parse(options.body);
            calls.push(body);
            assert.equal(url, root.dataset.eventUrl);
            assert.equal(options.method, 'POST');
            assert.equal(options.credentials, 'same-origin');
            assert.equal(options.headers['X-CSRF-TOKEN'], 'fictional-csrf');
            if (body.event === lockedEvent) {
                return {ok: false, status: 423, json: async () => ({message: 'Shop Pay is unavailable for this checkout.'})};
            }
            const responses = {
                session: {token: 'sample', checkoutUrl: 'https://shop.example.test/checkout', sourceIdentifier: 'fictional', payment_request: pickupRequest('20.00')},
                quote: {quote_hash: quoteHash, payment_request: pickupRequest('21.75')},
                submit: {submitted: true},
            };
            return {ok: true, status: 200, json: async () => responses[body.event]};
        },
    });
    return {events, calls, configurations, renders, redirects, sessions, confirmations, closed, message};
}

for (const [mode, expected] of [[true, true], [false, false], [undefined, false]]) {
    test('marketplace Shop Pay sets SDK debug correctly when test mode is ' + (mode ?? 'absent'), () => {
        const h = marketplaceHarness({testMode: mode});
        assert.deepEqual(h.configurations.map(config => config.debug), [expected]);
        assert.deepEqual(h.renders, ['#marketplace-shop-pay-button']);
        assert.equal(h.calls.length, 0);
    });
}

test('marketplace on an old page without a wallet never configures or renders Shop Pay', () => {
    const h = marketplaceHarness({wallet: false});
    assert.equal(h.configurations.length, 0);
    assert.equal(h.renders.length, 0);
    assert.equal(h.events.size, 0);
    assert.equal(h.calls.length, 0);
});

test('marketplace missing SDK offers a fallback without starting payment', async () => {
    const h = marketplaceHarness({sdk: false});
    await new Promise(resolve => setImmediate(resolve));
    assert.match(h.message.textContent, /Choose another payment method/);
    assert.equal(h.renders.length, 0);
    assert.equal(h.calls.length, 0);
});

test('marketplace pickup requires a second Pay after the server confirms the total', async () => {
    const h = marketplaceHarness({testMode: true});
    await h.events.get('sessionrequested')();
    assert.equal(h.sessions[0].updatedPaymentRequest.total.amount, 20);
    await h.events.get('paymentconfirmationrequested')();
    assert.deepEqual(h.calls, [{event: 'session'}, {event: 'quote', contact: null}]);
    assert.equal(h.confirmations[0].updatedPaymentRequest.total.amount, 21.75);
    assert.match(h.confirmations[0].errors[0].message, /Review the total and choose Pay again/);
    await h.events.get('paymentconfirmationrequested')();
    assert.equal(h.calls.length, 3);
    assert.deepEqual(h.calls[2], {
        event: 'submit', quote_hash: quoteHash, request_uuid: requestId, payment_method_token: 'fictional-pickup-token',
    });
    assert.equal(h.confirmations[1].errors, undefined);
    assert.match(h.message.textContent, /being confirmed/);
    assert.deepEqual(h.redirects, []);
    h.events.get('paymentcomplete')();
    assert.deepEqual(h.redirects, ['/checkout/fictional']);
});

test('marketplace closes a stale wallet on a 423 session response without submitting', async () => {
    const h = marketplaceHarness({lockedEvent: 'session'});
    await h.events.get('sessionrequested')();
    assert.equal(h.message.textContent, 'Shop Pay is unavailable for this checkout.');
    assert.equal(h.closed.length, 1);
    assert.equal(h.sessions.length, 0);
    assert.deepEqual(h.calls, [{event: 'session'}]);
    assert.deepEqual(h.redirects, []);
});

test('marketplace rejects payment when the pickup quote is locked after the session opened', async () => {
    const h = marketplaceHarness({lockedEvent: 'quote'});
    await h.events.get('sessionrequested')();
    await h.events.get('paymentconfirmationrequested')();
    assert.equal(h.confirmations[0].errors[0].message, 'Shop Pay is unavailable for this checkout.');
    assert.equal(h.message.textContent, h.confirmations[0].errors[0].message);
    assert.deepEqual(h.calls.map(body => body.event), ['session', 'quote']);
    assert.deepEqual(h.redirects, []);
});
