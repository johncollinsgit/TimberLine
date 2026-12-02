<?php

use App\Mail\ModernForestryFundraiserDraftReviewMail;
use App\Models\IntegrationConnection;
use App\Models\ModernForestryFundraiserInvoicePackage;
use App\Models\ModernForestryFundraiserOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Shopify\ModernForestryFundraiserInvoiceSettingsService;
use App\Services\Shopify\ModernForestryFundraiserQuickBooksService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

test('a reviewed fundraiser package creates and sends one replay-safe QuickBooks invoice', function (): void {
    Mail::fake();
    config()->set('services.quickbooks.api_base', 'https://quickbooks.test');
    config()->set('services.quickbooks.fundraiser_writes_enabled', true);
    config()->set('services.quickbooks.fundraiser_send_enabled', true);
    config()->set('services.quickbooks.fundraiser_customer_id', 'customer-7');
    config()->set('services.quickbooks.fundraiser_item_id', 'item-candles');
    config()->set('services.quickbooks.fundraiser_shipping_item_id', 'item-shipping');
    config()->set('services.quickbooks.fundraiser_send_to', 'info@bedsheetfundraising.com');
    $tenant = Tenant::query()->create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry']);
    $operator = User::factory()->create(['email' => 'johncollinsemail@gmail.com']);
    IntegrationConnection::query()->create(['tenant_id' => $tenant->id, 'provider' => 'quickbooks', 'external_account_id' => 'fingerprint', 'external_account_secret' => 'realm-1', 'status' => 'connected', 'access_token' => 'token', 'connected_by_user_id' => $operator->id]);
    $order = ModernForestryFundraiserOrder::query()->create(['tenant_id' => $tenant->id, 'source' => 'zapier', 'external_order_id' => '32733', 'order_reference' => '32733', 'recipient_name' => 'Customer', 'shipping_address' => [], 'currency' => 'usd', 'subtotal_cents' => 1000, 'discount_cents' => 0, 'shipping_cents' => 935, 'tax_cents' => 0, 'total_cents' => 1935, 'status' => 'packaged', 'fingerprint' => str_repeat('a', 64), 'line_items' => [], 'received_at' => now()]);
    $package = ModernForestryFundraiserInvoicePackage::query()->create(['tenant_id' => $tenant->id, 'package_reference' => 'BSF-SEP-2026', 'status' => 'review_required', 'delivery_status' => 'not_sent', 'tracking_status' => 'not_available', 'payer_name' => 'Dan Arnoldussen', 'payer_email' => 'info@bedsheetfundraising.com', 'notification_email' => 'info@theforestrystudio.com', 'currency' => 'usd', 'payment_terms_days' => 14, 'invoice_date' => today(), 'due_date' => today()->addDays(14), 'subtotal_cents' => 1000, 'discount_cents' => 0, 'shipping_cents' => 935, 'tax_cents' => 0, 'total_cents' => 1935, 'order_ids' => [$order->id], 'invoice_lines' => [], 'prepared_at' => now()]);
    $invoiceReads = 0;
    Http::fake(function (Request $request) use (&$invoiceReads) {
        $url = $request->url();
        if (str_contains($url, '/query?') && str_contains($url, 'CompanyInfo')) {
            return Http::response(['QueryResponse' => ['CompanyInfo' => [['CompanyName' => 'Modern Forestry', 'Email' => ['Address' => 'info@theforestrystudio.com']]]]]);
        }
        if (str_contains($url, '/query?')) {
            return Http::response(['QueryResponse' => ['Invoice' => []]]);
        }
        if (str_contains($url, '/invoice/invoice-9/send?')) {
            return Http::response(['Invoice' => ['Id' => 'invoice-9', 'EmailStatus' => 'EmailSent']]);
        }
        if ($request->method() === 'GET' && str_contains($url, '/invoice/invoice-9?')) {
            $invoiceReads++;

            return Http::response(['Invoice' => [
                'Id' => 'invoice-9', 'DocNumber' => 'BSF-SEP-2026', 'SyncToken' => (string) ($invoiceReads - 1),
                'TotalAmt' => 19.35, 'CustomerRef' => ['value' => 'customer-7'],
                'BillEmail' => ['Address' => 'info@bedsheetfundraising.com'],
                'Line' => [['Description' => 'Candle proceeds - Order 32733'], ['Description' => 'Purchased shipping label - Order 32733']],
                'AllowOnlineACHPayment' => $invoiceReads > 1,
                'AllowOnlineCreditCardPayment' => $invoiceReads > 1,
                'InvoiceLink' => $invoiceReads > 1 ? 'https://links.notification.intuit.com/example' : null,
            ]]);
        }
        if ($request->method() === 'POST' && str_contains($url, '/invoice?')) {
            return Http::response(['Invoice' => ['Id' => 'invoice-9', 'DocNumber' => 'BSF-SEP-2026']]);
        }

        return Http::response(['Fault' => ['Error' => [['Message' => 'Unexpected request']]]], 500);
    });
    $service = app(ModernForestryFundraiserQuickBooksService::class);
    expect(fn () => $service->createAndMaybeSend($package, true))->toThrow(ValidationException::class);
    Http::assertNothingSent();
    $draft = $service->createAndMaybeSend($package, false);
    expect($draft->status)->toBe('quickbooks_created')
        ->and($draft->quickbooks_sent_at)->toBeNull()
        ->and($service->verifiedPaymentLink($draft))->toBeNull();
    Mail::assertSent(ModernForestryFundraiserDraftReviewMail::class, fn ($mail): bool => $mail->hasTo('modernforestryshipping@gmail.com')
        && $mail->hasTo('johncollinsemail@gmail.com')
        && str_contains($mail->draftUrl, 'invoice%3FtxnId%3Dinvoice-9')
        && str_contains($mail->draftUrl, 'deeplinkcompanyid=realm-1'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), '/invoice?')
        && str_contains($request->url(), 'requestid=fundraiser-package-')
        && str_ends_with($request->url(), '-v1')
        && $request['AllowOnlineACHPayment'] === false
        && $request['AllowOnlineCreditCardPayment'] === false);
    $sent = $service->createAndMaybeSend($draft, true);
    expect($sent->status)->toBe('sent')->and($sent->quickbooks_invoice_id)->toBe('invoice-9')->and($sent->quickbooks_sent_at)->not->toBeNull();
    $service->createAndMaybeSend($sent, true);
    Mail::assertSent(ModernForestryFundraiserDraftReviewMail::class, 1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), 'enable-payments-v1')
        && $request['sparse'] === true
        && $request['SyncToken'] === '0'
        && $request['AllowOnlineACHPayment'] === true
        && $request['AllowOnlineCreditCardPayment'] === true);
    Http::assertSentCount(9);
});

test('fundraiser QuickBooks writes stop before invoice creation for a different company or connector owner', function (): void {
    config()->set('services.quickbooks.api_base', 'https://quickbooks.test');
    config()->set('services.quickbooks.fundraiser_writes_enabled', true);
    config()->set('services.quickbooks.fundraiser_send_to', 'info@theforestrystudio.com');
    $tenant = Tenant::query()->create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry']);
    $nate = User::factory()->create(['email' => 'nate@example.com']);
    $connection = IntegrationConnection::query()->create(['tenant_id' => $tenant->id, 'provider' => 'quickbooks', 'external_account_id' => 'fingerprint', 'external_account_secret' => 'collins-realm', 'status' => 'connected', 'access_token' => 'token', 'connected_by_user_id' => $nate->id]);
    $package = ModernForestryFundraiserInvoicePackage::query()->create(['tenant_id' => $tenant->id, 'package_reference' => 'BSF-SEP-2026', 'status' => 'review_required', 'delivery_status' => 'not_sent', 'tracking_status' => 'not_available', 'payer_name' => 'Modern Forestry', 'payer_email' => 'info@theforestrystudio.com', 'notification_email' => 'info@theforestrystudio.com', 'currency' => 'usd', 'payment_terms_days' => 14, 'invoice_date' => today(), 'due_date' => today()->addDays(14), 'subtotal_cents' => 1000, 'discount_cents' => 0, 'shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 1000, 'order_ids' => [], 'invoice_lines' => [], 'prepared_at' => now()]);
    Http::fake(['*' => Http::response(['QueryResponse' => ['CompanyInfo' => [['CompanyName' => 'Collins Upstate Electric', 'Email' => ['Address' => 'nate@example.com']]]]])]);

    expect(fn () => app(ModernForestryFundraiserQuickBooksService::class)->createAndMaybeSend($package, false))
        ->toThrow(ValidationException::class);
    Http::assertNothingSent();

    $john = User::factory()->create(['email' => 'johncollinsemail@gmail.com']);
    $connection->forceFill(['connected_by_user_id' => $john->id])->save();
    expect(fn () => app(ModernForestryFundraiserQuickBooksService::class)->createAndMaybeSend($package, false))
        ->toThrow(ValidationException::class);
    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
});

test('the monthly command packages only the prior calendar month on the first and reuses its package', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'America/New_York'));
    config()->set('services.quickbooks.fundraiser_writes_enabled', false);

    $tenant = Tenant::query()->create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry']);
    app(ModernForestryFundraiserInvoiceSettingsService::class)->saveForTenant($tenant->id, [
        'fundraiser_name' => 'Bed Sheet Fundraiser',
        'invoice_payer_name' => 'Dan Arnoldussen',
        'invoice_payer_email' => 'info@bedsheetfundraising.com',
        'invoice_cadence' => 'monthly_first_day',
        'payment_terms_days' => 14,
    ]);

    foreach (['2026-09-30 18:00:00' => 'sep-1', '2026-10-01 00:15:00' => 'oct-1'] as $sourceDate => $externalId) {
        ModernForestryFundraiserOrder::query()->create([
            'tenant_id' => $tenant->id,
            'source' => 'zapier',
            'external_order_id' => $externalId,
            'order_reference' => $externalId,
            'recipient_name' => 'Example Customer',
            'shipping_address' => [],
            'currency' => 'usd',
            'subtotal_cents' => 1000,
            'discount_cents' => 0,
            'shipping_cents' => 500,
            'tax_cents' => 0,
            'total_cents' => 1500,
            'status' => 'approved',
            'fingerprint' => str_repeat($externalId === 'sep-1' ? 'a' : 'b', 64),
            'line_items' => [['description' => 'Candle', 'quantity' => 1, 'unit_amount_cents' => 1000, 'line_total_cents' => 1000]],
            'source_created_at' => CarbonImmutable::parse($sourceDate, 'America/New_York'),
            'received_at' => now(),
        ]);
    }

    $this->artisan('modern-forestry:prepare-fundraiser-monthly-packages')->assertSuccessful();
    $this->artisan('modern-forestry:prepare-fundraiser-monthly-packages')->assertSuccessful();

    $package = ModernForestryFundraiserInvoicePackage::query()->sole();
    expect($package->package_reference)->toBe('BSF-SEP-2026')
        ->and($package->total_cents)->toBe(1500)
        ->and($package->delivery_status)->toBe('not_sent')
        ->and(ModernForestryFundraiserOrder::query()->where('external_order_id', 'sep-1')->value('status'))->toBe('packaged')
        ->and(ModernForestryFundraiserOrder::query()->where('external_order_id', 'oct-1')->value('status'))->toBe('approved');
});
