<?php

use App\Models\OperatorAlertLog;
use App\Models\ServiceInquiry;
use App\Models\User;
use App\Services\Marketing\TwilioProviderClient;

beforeEach(function (): void {
    $this->withoutVite();
});

test('evergrove public host renders the services site', function (): void {
    config()->set('evergrove.hosts', ['evergrovesoftware.com', 'www.evergrovesoftware.com']);
    $shareImage = 'brand/evergrove-share-watercolor-v1.png';
    $shareUrl = 'http://evergrovesoftware.com/'.$shareImage.'?v='.config('evergrove.brand_assets.cache_tag');
    $imageSize = getimagesize(public_path($shareImage));

    expect($imageSize)->not->toBeFalse()
        ->and($imageSize[0])->toBe(1200)
        ->and($imageSize[1])->toBe(630)
        ->and(hash_file('sha256', public_path('og-image.png')))->toBe(hash_file('sha256', public_path($shareImage)));

    $this->get('http://evergrovesoftware.com/')
        ->assertOk()
        ->assertSeeText('Evergrove')
        ->assertSee('brand/evergrove-logo.png?v=eg3', false)
        ->assertSee('<meta property="og:image" content="'.$shareUrl.'">', false)
        ->assertSee('<meta name="twitter:image" content="'.$shareUrl.'">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
        ->assertSee('<meta property="og:image:width" content="1200">', false)
        ->assertSee('<meta property="og:image:height" content="630">', false)
        ->assertSeeText('We build websites')
        ->assertSeeText('that grow with you.')
        ->assertSeeText('Talk to John')
        ->assertSeeText('What brings you by?')
        ->assertSeeTextInOrder(['Website management', 'Media & 3D modeling', 'Custom software', 'Everbranch', 'Everbranch Enterprise', 'Device repair', 'Our work in action'])
        ->assertSee('href="/services/website"', false)
        ->assertSee('href="/tools/project-estimate"', false)
        ->assertSee('href="https://marketsandmakers.com/"', false)
        ->assertSee('href="/services/media#barrel"', false)
        ->assertSeeText('Everbranch Simple')
        ->assertSeeText('$499 one-time')
        ->assertSeeText('$299/month')
        ->assertSeeText('Additional text, email, and AI usage fees may apply.')
        ->assertDontSeeText('$199/mo')
        ->assertDontSeeText('Less Problems. More peace. The one place to run your business.');
});

test('evergrove service pages present the selected offer on the public host', function (string $slug, string $heading): void {
    $this->get('https://evergrovesoftware.com/services/'.$slug)
        ->assertOk()
        ->assertViewIs('evergrove.service')
        ->assertSeeText($heading)
        ->assertSee('href="/book"', false)
        ->assertSee('href="/#work"', false)
        ->assertSee('action="/services/inquiries"', false);
})->with([
    ['website', 'We’ll run your website.'],
    ['media', 'Show your product in motion.'],
    ['software', 'What are you still doing by hand?'],
    ['everbranch', 'What is Everbranch?'],
    ['enterprise', 'Your university’s custom operating system.'],
    ['repair', 'What’s wrong with your device?'],
    ['pricing', 'Plans & pricing'],
    ['tools', 'Planning tools'],
]);

test('evergrove keeps the public rates, portfolio and media available', function (): void {
    $this->get('https://evergrovesoftware.com/services/pricing')->assertOk()
        ->assertSeeText('$798')
        ->assertSeeText('$1,495')
        ->assertSeeText('$350')
        ->assertSeeText('$199')
        ->assertSeeText('$99')
        ->assertSeeText('Everbranch Enterprise')
        ->assertDontSeeText('Astra');

    $this->get('https://evergrovesoftware.com/services/media')->assertOk()
        ->assertSee('id="barrel"', false)
        ->assertSeeText('Open door')->assertSeeText('Raise barrel');
    $portfolio = collect(config('evergrove_site.portfolio'));
    expect($portfolio->whereNotNull('site'))->toHaveCount(11)
        ->and($portfolio->whereNotNull('demo'))->toHaveCount(8);
    foreach (['signature.mp4', 'barrel.glb', 'forest-concept.mp4', 'wren-concept.mp4'] as $asset) {
        expect(public_path('brand/evergrove-site/'.$asset))->toBeFile();
    }
    $this->get('https://evergrovesoftware.com/services/unknown')->assertNotFound();
    $this->get('https://theeverbranch.com/services/media')->assertNotFound();
});

test('evergrove confirms a reviewed note only after saving it in the landlord queue', function (): void {
    $url = 'https://evergrovesoftware.com/services/inquiries';
    $fields = [
        'name' => 'Shop owner',
        'email' => 'shop@example.com',
        'source_page' => 'evergrove/site',
        'calculator_payload' => json_encode(['tool' => 'project_estimate', 'inputs' => ['service' => 'model']]),
    ];
    $this->postJson($url, $fields)->assertJsonValidationErrors('pain_point');
    $fields['pain_point'] = 'A 3D product model for our shop.';
    $this->postJson($url, $fields + ['contact_fax' => 'spam'])->assertJsonValidationErrors('contact_fax');
    $this->postJson($url, $fields)->assertCreated()->assertExactJson(['saved' => true]);
    $note = ServiceInquiry::query()->sole();
    expect($note->source_page)->toBe('evergrove/site')
        ->and($note->pain_point)->toBe($fields['pain_point'])
        ->and($note->calculator_payload['inputs']['service'])->toBe('model');
});

test('maker and basket media referrals keep the regular inquiry review and record a source only', function (): void {
    $url = 'https://evergrovesoftware.com/services/';
    $source = 'evergrove/media/maker-and-basket';
    $this->get($url.'media?via=maker-and-basket')->assertOk()->assertSee('id="cost-media"', false)
        ->assertSeeText('Custom promo short')->assertSeeText('$199')->assertSeeText('Three shorts')->assertSeeText('$499')
        ->assertSee('name="source_page" value="'.$source.'"', false);
    $this->get($url.'media')->assertOk()->assertDontSee($source);
    $this->get($url.'website?via=maker-and-basket')->assertOk()->assertDontSee($source);
    $this->assertDatabaseCount('service_inquiries', 0);

    $fields = ['name' => 'Example shop', 'email' => 'shop@example.test', 'source_page' => $source];
    $this->postJson($url.'inquiries', $fields)->assertJsonValidationErrors('pain_point');
    $this->postJson($url.'inquiries', $fields + ['pain_point' => 'Custom promo short · $199 flat'])
        ->assertCreated()->assertExactJson(['saved' => true]);
    $note = ServiceInquiry::sole();
    expect($note->status)->toBe('new')->and($note->source_page)->toBe($source)
        ->and($note->pain_point)->toBe('Custom promo short · $199 flat');
});

test('everbranch public host keeps the everbranch product surface', function (): void {
    $this->get('http://theeverbranch.com/')
        ->assertOk()
        ->assertViewIs('platform.watercolor-home')
        ->assertSeeText('Your business, all in one place.')
        ->assertDontSeeText('Project estimator')
        ->assertDontSeeText('Website and software project estimate');
});

test('everbranch contact page stores messages in the landlord queue', function (): void {
    $this->get('http://theeverbranch.com/platform/contact')
        ->assertOk()
        ->assertSeeText('Let’s talk.')
        ->assertSee('name="source_page" value="everbranch_contact"', false)
        ->assertSeeText('Send message');

    $this->from('http://theeverbranch.com/platform/contact')
        ->post('/services/inquiries', [
            'name' => 'Shop Owner',
            'email' => 'owner@example.com',
            'company' => 'Owner Co',
            'current_tools' => 'texts and spreadsheets',
            'pain_point' => 'Customer follow-ups disappear.',
            'source_page' => 'everbranch_contact',
        ])
        ->assertRedirect('http://theeverbranch.com/platform/contact');

    $inquiry = ServiceInquiry::query()->firstOrFail();

    expect($inquiry->email)->toBe('owner@example.com')
        ->and($inquiry->source_page)->toBe('everbranch_contact')
        ->and($inquiry->pain_point)->toBe('Customer follow-ups disappear.');
});

test('everbranch walkthrough requests send one production safe operator text without creating demo access', function (): void {
    config()->set('everbranch.operator_alert_sms_enabled', true);
    config()->set('everbranch.operator_alert_phone', '+1 (555) 010-0101');

    $twilio = \Mockery::mock(TwilioProviderClient::class);
    $twilio->shouldReceive('sendSms')
        ->once()
        ->with(
            '15550100101',
            'Everbranch: New meeting request from Ridge Workshop.',
            \Mockery::on(fn (array $options): bool => ($options['source_type'] ?? null) === 'operator_alert')
        )
        ->andReturn(['success' => true, 'provider' => 'twilio', 'error_code' => null]);
    app()->instance(TwilioProviderClient::class, $twilio);

    $this->get('http://theeverbranch.com/platform/contact?intent=walkthrough')
        ->assertOk()
        ->assertSeeText('Let’s take a look.')
        ->assertSee('name="source_page" value="everbranch_walkthrough"', false)
        ->assertSeeText('Request a meeting');

    $this->from('http://theeverbranch.com/platform/contact?intent=walkthrough')
        ->post('http://theeverbranch.com/services/inquiries', [
            'name' => 'Riley Morgan',
            'email' => 'owner@ridgeworkshop.co',
            'company' => 'Ridge Workshop',
            'pain_point' => 'We want to connect store orders to the team calendar.',
            'source_page' => 'everbranch_walkthrough',
        ])
        ->assertRedirect('http://theeverbranch.com/platform/contact?intent=walkthrough');

    expect(ServiceInquiry::query()->where('source_page', 'everbranch_walkthrough')->count())->toBe(1)
        ->and(User::query()->where('email', 'owner@ridgeworkshop.co')->exists())->toBeFalse()
        ->and(OperatorAlertLog::query()
            ->where('event_key', 'service_inquiry.created')
            ->value('status'))->toBe('sent');
});

test('authenticated users still see evergrove surface on evergrove public host', function (): void {
    config()->set('evergrove.hosts', ['evergrovesoftware.com', 'www.evergrovesoftware.com']);

    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get('http://evergrovesoftware.com/')
        ->assertOk()
        ->assertSee('brand/evergrove-logo.png?v=eg3', false)
        ->assertSeeText('that grow with you.')
        ->assertDontSeeText('Less Problems. More peace. The one place to run your business.');
});

test('app host sends guests toward login while lander redirects home', function (): void {
    $this->get('http://app.theeverbranch.com/')
        ->assertRedirect(route('login', absolute: false));

    $this->get('http://evergrovesoftware.com/lander')
        ->assertRedirect('/')
        ->assertStatus(301);
});

test('evergrove calculator pages render by tool path', function (): void {
    $this->get('http://evergrovesoftware.com/tools/project-estimate')
        ->assertOk()
        ->assertSee('brand/evergrove-logo.png?v=eg3', false)
        ->assertSeeText('Project estimator')
        ->assertSee('data-tool-key="project_estimate"', false)
        ->assertSeeText('Your estimate')
        ->assertSeeText('3D product modeling')
        ->assertSeeText('On-site shorts')
        ->assertSeeText('Everbranch Enterprise')
        ->assertSeeText('Device repair')
        ->assertDontSeeText('Example Tool');

    $this->get('http://evergrovesoftware.com/tools/ai-roi')
        ->assertOk()
        ->assertSeeText('AI opportunity ROI calculator')
        ->assertSee('data-tool-key="ai_roi"', false);

    $this->get('http://evergrovesoftware.com/tools/automation-savings')
        ->assertOk()
        ->assertSeeText('Automation savings calculator')
        ->assertSee('data-tool-key="automation_savings"', false);
});

test('service inquiry submission stores calculator planning payload', function (): void {
    $payload = [
        'tool' => 'ai_roi',
        'inputs' => ['hours' => '10', 'hourly' => '60'],
        'low' => 900,
        'high' => 1600,
        'note' => 'Monthly planning value after estimated tool cost.',
    ];

    $this->from('http://evergrovesoftware.com/tools/ai-roi')
        ->post('/services/inquiries', [
            'name' => 'Sarah Owner',
            'email' => 'sarah@example.com',
            'company' => 'Acme Services',
            'website' => 'https://acme.example.com',
            'business_size' => '6_20',
            'current_tools' => 'Shopify, spreadsheets, email',
            'pain_point' => 'We retype orders into three places.',
            'timeline' => '30_days',
            'budget_range' => '7500_15000',
            'source_page' => 'ai_roi',
            'calculator_payload' => json_encode($payload),
        ])
        ->assertRedirect('http://evergrovesoftware.com/tools/ai-roi');

    $inquiry = ServiceInquiry::query()->firstOrFail();

    expect($inquiry->email)->toBe('sarah@example.com')
        ->and($inquiry->status)->toBe('new')
        ->and($inquiry->source_page)->toBe('ai_roi')
        ->and((array) $inquiry->calculator_payload)->toMatchArray($payload);
});

test('landlord operator can review service messages', function (): void {
    ServiceInquiry::query()->create([
        'name' => 'Lead One',
        'email' => 'lead@example.com',
        'company' => 'Lead Co',
        'pain_point' => 'Need an AI workflow.',
        'calculator_payload' => ['tool' => 'automation_savings', 'low' => 1200, 'high' => 2400],
        'source_page' => 'automation_savings',
        'status' => 'new',
    ]);

    $admin = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('landlord.service-inquiries.index'))
        ->assertOk()
        ->assertSeeText('Messages & Inquiries')
        ->assertSeeText('Lead One')
        ->assertSeeText('automation_savings');

    $this->actingAs($admin)
        ->get(route('landlord.messages.index'))
        ->assertOk()
        ->assertSeeText('Messages & Inquiries');
});

test('evergrove policy pages retain service navigation and support', function (): void {
    foreach (['privacy', 'terms', 'sms-terms', 'support'] as $page) {
        $this->get('http://evergrovesoftware.com/'.$page)->assertOk()
            ->assertSee('href="/tools/project-estimate"', false)
            ->assertSee('href="/support"', false);
    }
    $this->get('http://evergrovesoftware.com/support')->assertSeeText('Start a new request');
});
