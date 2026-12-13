<?php

use App\Models\User;

test('the platform promo route retains its product tour and acquisition links', function (): void {
    $cacheTag = (string) config('everbranch.brand_assets.cache_tag');

    $this->get('http://theeverbranch.com/platform/promo')
        ->assertOk()
        ->assertSee('class="fb-public-body eb-studio-body"', false)
        ->assertSeeText('Pricing')
        ->assertSeeText('Get Started with Everbranch')
        ->assertSeeText('Explore preview')
        ->assertSeeText('Exit preview')
        ->assertDontSee('data-ask-everbranch-open', false)
        ->assertDontSeeText('Your business,')
        ->assertDontSeeText('A little more room to grow')
        ->assertSeeText('How it works')
        ->assertSeeText('Who it helps')
        ->assertSeeText('Customer Loop')
        ->assertSeeText('Keep the connection.')
        ->assertSeeText('Plan your Customer Loop')
        ->assertSeeText('Contact')
        ->assertSee('data-studio-story', false)
        ->assertSee('data-studio-film', false)
        ->assertDontSee('data-industry-demo', false)
        ->assertSee('data-industry-option="retail"', false)
        ->assertSee('data-industry-option="field"', false)
        ->assertSee('data-industry-option="projects"', false)
        ->assertSee('data-industry-option="studio"', false)
        ->assertSee('data-industry-option="practice"', false)
        ->assertSee('data-industry-option="community"', false)
        ->assertSee('guide-retail.webp', false)
        ->assertSee('everbranch-industry-field-service-exterior.jpg', false)
        ->assertSee('everbranch-hvac-electrical-field.jpg', false)
        ->assertSee('guide-studios.webp', false)
        ->assertSee('data-studio-hero-slide', false)
        ->assertSee('guide-studios.webp', false)
        ->assertSee('data-studio-hero-slide', false)
        ->assertSeeText('Start free trial')
        ->assertSeeText('14 days to explore. No card. No automatic charge.')
        ->assertSeeText('See the Everbranch story')
        ->assertSee('id="interactive-demo"', false)
        ->assertSeeText('Open the interactive demo')
        ->assertSeeText('No sign-up. Fictional data and changes saved in your browser.')
        ->assertSee('https://teams-demo.theeverbranch.com/#property', false)
        ->assertSee('https://teams-demo.theeverbranch.com/#trades', false)
        ->assertSee('https://teams-demo.theeverbranch.com/#makers', false)
        ->assertSee('https://teams-demo.theeverbranch.com/#campus', false)
        ->assertSee('everbranch-interactive-demo.png', false)
        ->assertSee('everbranch-story.mp4', false)
        ->assertSee('v=20260810-systems', false)
        ->assertSeeText('retail, wholesale, and field service')
        ->assertSeeText('Log in')
        ->assertSee('brand/watercolor-home/everbranch-lockup.svg?v='.$cacheTag, false)
        ->assertSee('brand/everbranch-mark.svg?v='.$cacheTag, false)
        ->assertSee(route('platform.plans'), false)
        ->assertSee(route('platform.modules.explore'), false)
        ->assertSee(route('platform.start'), false)
        ->assertDontSee('data-public-tabs', false)
        ->assertDontSee('data-public-tab-trigger', false)
        ->assertDontSeeText('Forestry Backstage')
        ->assertDontSeeText('Backstage')
        ->assertDontSeeText('Welcome back');
});

test('the private surprise story is available only from its direct noindex link', function (): void {
    $this->get('http://theeverbranch.com/story/field-notes-7c8b')
        ->assertOk()
        ->assertSee('noindex, nofollow, noarchive', false)
        ->assertSee('everbranch-story-rickroll-intro.mp4', false)
        ->assertSee('data-rickroll-intro controls playsinline', false)
        ->assertSeeText('Start the story with sound')
        ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&amp;mute=0', false)
        ->assertSeeText('Turn sound on')
        ->assertSeeText('The video switches after four seconds.');

    $this->get('http://theeverbranch.com/')
        ->assertOk()
        ->assertDontSee('field-notes-7c8b', false);
});

test('login route renders the dedicated light auth shell', function (): void {
    $cacheTag = (string) config('everbranch.brand_assets.cache_tag');

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('class="fb-auth-body antialiased eb-auth-theme"', false)
        ->assertSee('brand/everbranch-auth.svg?v='.$cacheTag, false)
        ->assertSeeText('Welcome back');
});

test('authenticated users are still redirected away from the public home route', function (): void {
    $user = User::factory()->create([
        'role' => 'admin',
    ]);

    // Memberless users are guided to create a workspace; either way they never see public home.
    $this->actingAs($user)
        ->get('http://theeverbranch.com/')
        ->assertRedirect(route('workspace.first-login', absolute: false));
});

test('guests can explore camp and business demos and open their login from the public home', function (): void {
    $this->get('https://theeverbranch.com/')
        ->assertOk()
        ->assertViewIs('platform.watercolor-home')
        ->assertSeeText('A companion for your business')
        ->assertSee('src="/brand/watercolor-home/everbranch-lockup.svg"', false)
        ->assertSee('href="/platform/start">Get Started with Everbranch', false)
        ->assertSee('href="#explore">Explore preview', false)
        ->assertSee('href="#opening">Exit preview', false)
        ->assertSeeText('Interactive preview')
        ->assertSeeText('Browse Branches')->assertSeeText('Try a sample candle sale')
        ->assertSeeText('Some of the businesses using Everbranch')
        ->assertSee('href="#audiences-field">Service businesses</a>', false)
        ->assertSeeText('Everbranch Service')
        ->assertSee('href="https://carolinabarrelcompany.com/products/lift-barrel"', false)
        ->assertSee('href="https://marketsandmakers.com/makers"', false)
        ->assertSee('href="#demo-field"', false)
        ->assertSee('href="#demo-makers"', false)
        ->assertSee('href="#demo-camp"', false)
        ->assertSee('href="https://theeverbranch.com/login"', false)
        ->assertSee('href="/platform/plans"', false)
        ->assertSee('href="/platform/contact"', false)
        ->assertSee('href="/privacy"', false)
        ->assertSee('href="/terms"', false);
});

test('the public homepage link preview uses the companion title and landscape image', function (): void {
    $image = '/brand/watercolor-home/everbranch-share-companion.jpg';
    $this->get('https://theeverbranch.com/')
        ->assertOk()
        ->assertSee('<meta property="og:title" content="The perfect companion for your business">', false)
        ->assertSee('<meta name="twitter:title" content="The perfect companion for your business">', false)
        ->assertSee('<meta property="og:image" content="https://theeverbranch.com'.$image.'">', false)
        ->assertSee('<meta name="twitter:image" content="https://theeverbranch.com'.$image.'">', false);

    $dimensions = getimagesize(public_path(ltrim($image, '/')));
    expect($dimensions)->not->toBeFalse()
        ->and([$dimensions[0], $dimensions[1]])->toBe([1200, 630]);
});

test('public industry example pages remain isolated from tenant and Shopify surfaces', function (string $discipline, string $business): void {
    $this->get(route('platform.industry-demo', ['discipline' => $discipline]))
        ->assertOk()
        ->assertSee('data-industry-page', false)
        ->assertSee('data-industry-key="'.$discipline.'"', false)
        ->assertSee('brand/watercolor-home/everbranch-lockup.svg', false)
        ->assertSeeText('Preview')
        ->assertSeeText($business)
        ->assertSeeText('Exit preview')
        ->assertSeeText('Change business type')
        ->assertSeeText('Operations workspace')
        ->assertSeeText('This is a sample business. Requests and replies stay in this preview.')
        ->assertSeeText('Get Started with Everbranch')
        ->assertSee(route('platform.start'), false)
        ->assertSee(route('platform.promo').'#industries', false)
        ->assertDontSee('shopify.app', false)
        ->assertDontSee('tenant.access', false);
})->with([
    ['retail', 'Juniper & Wick'],
    ['field', 'Current & Air'],
    ['projects', 'Northline Build'],
    ['studio', 'Field Notes Studio'],
    ['practice', 'Hearth & Hall'],
    ['community', 'Common Ground'],
]);
