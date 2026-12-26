<?php

use App\Mail\MarketplaceMakerInvitation;
use App\Mail\MarketplaceSignupInvitation;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MakerWelcome;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'welcome.test', 'marketplace.profile' => 'markets',
        'marketplace.basket_design_preview' => true, 'marketplace-mail.signin_from_address' => 'login@welcome.test',
        'mail.default' => 'array']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $tenant = Tenant::create(['name' => 'Practice', 'slug' => 'welcome-practice']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'welcome.test', 'name' => 'Test marketplace', 'verified_at' => now()]);
    $this->withoutVite();
    $this->owner = Identity::create(['email' => 'owner@welcome.test', 'active' => true]);
    $maker = Maker::create(['slug' => 'john-collins-moloul', 'name' => 'John Collins', 'city' => 'Greenville', 'story' => 'Local maker', 'status' => 'approved']);
    $this->ownerRole = Membership::create(['maker_id' => $maker->id, 'identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
    Storage::fake('marketplace_video')->put('welcome.mp4', 'movie');
    $this->clip = MakerVideo::create(['id' => MakerWelcome::VIDEO, 'status' => 'approved', 'maker_id' => $maker->id,
        'format' => 'short', 'title' => 'Welcome to Markets & Makers', 'duration' => 46.6, 'publish_at' => now(),
        'revision' => MakerWelcome::REVISION, 'source_type' => 'video/mp4', 'source_path' => 'original.mp4', 'render_path' => 'welcome.mp4']);
    $this->url = 'https://welcome.test';
});

it('shows the reviewed clip on maker signup, the owning profile and the invitation only', function () {
    $link = MakerWelcome::link($this->clip);
    $post = CommunityEntry::create(['identity_id' => $this->owner->id, 'request_key' => (string) Str::uuid(), 'actor_kind' => 'customer',
        'public_name' => 'John Collins', 'body' => 'Come find us between Saturdays.', 'status' => 'published', 'published_at' => now(),
        'story_context' => ['format' => 'welcome', 'video_ref' => $this->clip->id.':'.$this->clip->revision]]);
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->owner->id, 'public_name' => 'John Collins',
        'discoverable' => true, 'spotlight_id' => $post->id, 'cover_subject' => 'ridge']);
    $profile = $this->url.'/community/network/profiles/person/'.$this->owner->id;
    $this->get($profile)->assertOk()->assertSee('fetchpriority="high"', false)->assertSee('Pinned')->assertSee($link)->assertSee('data-film');
    $this->get($this->url.'/join/maker')->assertOk()->assertSee($link)->assertSee('welcome.js');
    $this->get($this->url.'/join/maker?via=invite')->assertOk()->assertSee($link);
    $this->get($this->url.'/sell')->assertOk()->assertSee($link)->assertSeeText('Become a Maker');
    $this->get($this->url.'/join/shopper')->assertOk()->assertDontSee($link);
    $claim = $this->url.'/claim/example';
    Mail::mailer('array')->to('example@welcome.test')->send(new MarketplaceMakerInvitation('Fern & Clay', $claim));
    $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    expect($mail->getHtmlBody())->toContain($link, $claim, 'Watch John')->not->toContain('<video')
        ->and($mail->getTextBody())->toContain($link, $claim);
    $this->ownerRole->update(['active' => false]);
    $this->get($profile)->assertOk()->assertDontSee($link);
    $this->ownerRole->update(['active' => true]);
    $post->update(['status' => 'withdrawn']);
    $this->get($profile)->assertOk()->assertDontSee($link);
});

it('invites one recipient to the matching signup form without granting access', function (string $role, string $heading, string $action) {
    config(['marketplace-mail.order_reply_to' => 'help@welcome.test']);
    $url = $this->url.'/join/'.$role.'?via=invite';
    $welcome = MakerWelcome::link($this->clip);
    Mail::mailer('array')->to('sample@welcome.test')->send(new MarketplaceSignupInvitation($role));
    $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    $html = $mail->getHtmlBody();
    expect($mail->getSubject())->toContain('Markets & Makers')
        ->and($mail->getFrom()[0]->getAddress())->toBe('login@welcome.test')
        ->and($mail->getReplyTo()[0]->getAddress())->toBe('help@welcome.test')
        ->and($mail->getTo())->toHaveCount(1)
        ->and($mail->getAttachments())->toHaveCount(3)
        ->and($mail->getHeaders()->get('X-SMTPAPI')->getBodyAsString())->toContain('"enable":0')
        ->and($html)->toContain('href="'.$url.'"', 'clicktracking="off"', $welcome, $action, 'Powered by Everbranch')
        ->not->toContain('token=', '/claim/', '<video')
        ->and(substr_count($html, '/join/'))->toBe(1)
        ->and($mail->getTextBody())->toContain('Markets & Makers', $url, $welcome, $action)
        ->not->toContain('&amp;');
    $this->get($url)->assertOk()->assertSeeText($heading);
    expect(Identity::whereEmail('sample@welcome.test')->exists())->toBeFalse();
})->with([
    ['maker', 'Start your maker page', 'Start my maker page'],
    ['organizer', 'Organize a market', 'Set up my market'],
]);

it('omits a withdrawn welcome and respects the alternate brand on general invitations', function () {
    $this->clip->update(['status' => 'draft']);
    foreach (['markets' => 'Markets & Makers', 'basket' => 'Maker & Basket'] as $profile => $name) {
        config(['marketplace.profile' => $profile]);
        Mail::mailer('array')->to('sample@welcome.test')->send(new MarketplaceSignupInvitation('maker'));
        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        expect($mail->getSubject())->toContain($name)
            ->and($mail->getTextBody())->toContain($name)->not->toContain('/watch/')
            ->and($mail->getHtmlBody())->not->toContain('Watch John', '/watch/');
    }
});

it('rejects other destinations before issuing a signup invitation', function () {
    new MarketplaceSignupInvitation('shopper');
})->throws(InvalidArgumentException::class);

it('previews by default and never sends an invitation without a confirmed single active inbox', function () {
    $command = 'marketplace:invitation-preview';
    $test = ['role' => 'organizer', '--send-test' => true];
    $this->artisan($command, ['role' => 'maker'])->expectsOutputToContain('/join/maker?via=invite')->assertSuccessful();
    $this->artisan($command, ['role' => 'shopper'])->assertExitCode(2);
    $this->artisan($command, $test + ['--no-interaction' => true])->assertFailed();
    foreach (['unlisted@welcome.test', 'owner@welcome.test,other@welcome.test'] as $bad) {
        $this->artisan($command, $test)->expectsQuestion('Your test inbox', $bad)->assertExitCode(2);
    }
    $confirm = 'Send one invitation to owner@welcome.test?';
    $this->artisan($command, $test)->expectsQuestion('Your test inbox', $this->owner->email)
        ->expectsConfirmation($confirm, 'no')->assertSuccessful();
    $transport = Mail::mailer('array')->getSymfonyTransport();
    expect($transport->messages())->toBeEmpty();
    $this->artisan($command, $test)->expectsQuestion('Your test inbox', $this->owner->email)
        ->expectsConfirmation($confirm, 'yes')->assertSuccessful();
    $email = $transport->messages()->sole()->getOriginalMessage();
    expect($email->getTo()[0]->getAddress())->toBe($this->owner->email)
        ->and($email->getHtmlBody())->toContain('/join/organizer?via=invite');
});

it('never promotes an edited, missing, unpublished or off-brand film', function () {
    expect(MakerWelcome::clip()?->id)->toBe($this->clip->id);
    $this->clip->update(['revision' => 2]);
    $this->get($this->url.'/join/maker')->assertOk()->assertDontSee('data-film');
    $this->clip->update(['revision' => 1, 'status' => 'draft']);
    expect(MakerWelcome::clip())->toBeNull();
    $this->clip->update(['status' => 'approved']);
    config(['marketplace.profile' => 'basket']);
    expect(MakerWelcome::clip())->toBeNull();
    config(['marketplace.profile' => 'markets']);
    Storage::disk('marketplace_video')->delete('welcome.mp4');
    expect(MakerWelcome::clip())->toBeNull();
});
