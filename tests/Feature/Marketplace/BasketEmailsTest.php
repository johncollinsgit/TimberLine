<?php

use App\Mail\MarketplaceMakerInvitation;
use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.basket_design_preview' => true, 'mail.default' => 'array',
        'marketplace.host' => 'marketsandmakers.test', 'marketplace-mail.signin_from_address' => 'login@marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    $this->capture = function (string $name, string $html): void {
        expect($html)->toContain('Maker &amp; Basket', 'Powered by Everbranch', 'width=device-width')
            ->not->toContain('Markets &amp; Makers', 'script>', 'makerandbasket.com');
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/mail-'.$name.'.html', preg_replace('~src="cid:[^"]+"~',
                'src="/images/marketplace/basket/basket-mail.png"', $html));
        }
    };
});

it('uses one working account action for each signed link and renders a readable text alternative', function (string $kind) {
    $url = 'https://marketsandmakers.test/preview/'.$kind;
    $mail = $kind === 'invitation' ? new MarketplaceMakerInvitation('Meadow Ceramics', $url) : new MarketplaceSignInMail($url, $kind === 'reset');
    Mail::mailer('array')->to('sample@example.test')->send($mail);
    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    $html = $message->getHtmlBody();
    ($this->capture)($kind, $html);
    expect($message->getFrom()[0]->getName())->toBe('Maker & Basket')
        ->and($message->getFrom()[0]->getAddress())->toBe('login@marketsandmakers.test')
        ->and($message->getSubject())->toContain('Maker & Basket')
        ->and($message->getTextBody())->toContain('Maker & Basket', $url)
        ->and(substr_count($html, $url))->toBe(1)
        ->and($html)->toContain('clicktracking="off"', $kind === 'invitation' ? 'Meadow Ceramics' : '15 minutes')
        ->and($message->getAttachments())->toHaveCount(1);
    Http::assertNothingSent();
})->with(['invitation', 'signin', 'reset']);

it('gives account and invitation messages an embedded Markets & Makers banner', function () {
    config(['marketplace.profile' => 'markets']);
    $url = 'https://marketsandmakers.test/secure/example';
    foreach ([new MarketplaceSignInMail($url), new MarketplaceSignInMail($url, true), new MarketplaceMakerInvitation('Fern & Clay', $url)] as $letter) {
        Mail::mailer('array')->to('sample@example.test')->send($letter);
        $email = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        expect($email->getHtmlBody())->toContain('alt="Markets &amp; Makers"', 'class="mail-landscape"', 'clicktracking="off"')
            ->and(substr_count($email->getHtmlBody(), $url))->toBe(1)
            ->and(collect($email->getAttachments())->map(fn ($image) => $image->getFilename())->all())->toBe(['wordmark-mail.png', 'blue-ridge-email.jpg']);
    }
    Http::assertNothingSent();
});

it('preserves event links, unsubscribe actions and maker information on the new letterhead', function () {
    $market = new Market(['name' => 'Spring Market', 'address' => 'Main Street, Easley', 'slug' => 'spring-market',
        'starts_at' => '2027-04-10 14:00:00', 'ends_at' => '2027-04-10 18:00:00', 'timezone' => 'America/New_York']);
    $unsubscribe = 'https://marketsandmakers.test/account/alerts/manage';
    $url = 'https://marketsandmakers.test/markets/spring-market';
    $maker = new Maker(['name' => 'Meadow Ceramics']);
    $groups = collect([collect([(object) ['name' => $market->name, 'starts_at' => $market->starts_at, 'slug' => $market->slug,
        'address' => $market->address, 'timezone' => $market->timezone, 'maker_name' => $maker->name, 'booth' => 'B4']])]);
    $examples = [
        'marketplace-going-reminder' => ['when' => $market->pickupWindow()],
        'marketplace-application-update' => ['maker' => $maker, 'status' => 'Approved'],
        'marketplace-event-digest' => compact('groups'),
        'market-mondays' => ['features' => [], 'area' => 'SC', 'markets' => [$market]],
    ];
    foreach ($examples as $kind => $fields) {
        $html = view('emails.'.$kind, $fields + compact('market', 'unsubscribe', 'url'))->render();
        ($this->capture)($kind, $html);
        expect($html)->toContain($unsubscribe, 'Spring Market', '/images/marketplace/basket/basket-mail.png');
        if ($kind === 'marketplace-event-digest') {
            expect($html)->toContain('Meadow Ceramics', 'Booth B4');
        }
    }
    ($this->capture)('date-change', view('emails.basket-date-change', compact('url', 'unsubscribe')
        + ['notice' => 'Spring Market opens at 11 am.'])->render());
    ($this->capture)('booth', view('emails.basket-booth', compact('market', 'url')
        + ['subject' => 'Your market checklist', 'items' => ['Booth confirmation'], 'due' => 'Mon, Apr 5',
            'vendor' => (object) ['maker_id' => 1]])->render());

    config(['marketplace.profile' => 'markets']);
    $examples['basket-date-change'] = ['notice' => 'Spring Market opens at 11 am.'];
    $examples['basket-booth'] = ['subject' => 'Your market checklist', 'items' => ['Booth confirmation'],
        'due' => 'Mon, Apr 5', 'vendor' => (object) ['maker_id' => 1]];
    foreach ($examples as $kind => $fields) {
        $html = view('emails.'.$kind, $fields + compact('market', 'unsubscribe', 'url'))->render();
        expect($html)->toContain('https://marketsandmakers.test/images/marketplace/tent/wordmark-mail.png',
            'https://marketsandmakers.test/images/marketplace/welcome/blue-ridge-email.jpg',
            'Powered by Everbranch', 'class="receipt-button"')->not->toContain('cid:', 'Maker &amp; Basket');
        if ($kind !== 'basket-booth') {
            expect($html)->toContain($unsubscribe);
        }
    }
    Http::assertNothingSent();
});
