<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleState;
use App\Models\User;
use App\Services\Marketing\Messaging\TenantMessagingAccountResolver;
use App\Services\Marketing\Messaging\TenantMessagingGateway;
use App\Services\Soccer\SoccerStore;
use App\Services\Soccer\WrenOrganizerConsent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['soccer.enabled' => true, 'watershed.enabled' => true, 'watershed.leaders' => ['organizer@example.test', 'other@example.test']]);
    $this->wren = Tenant::create(['name' => 'Wren', 'slug' => 'wren-family-soccer']);
    TenantAccessProfile::create(['tenant_id' => $this->wren->id, 'plan_key' => 'starter', 'operating_mode' => 'direct', 'metadata' => ['workspace_focus' => 'soccer']]);
    TenantModuleState::create(['tenant_id' => $this->wren->id, 'module_key' => 'soccer', 'enabled_override' => true]);
    $this->leader = User::factory()->create(['email' => 'organizer@example.test', 'is_active' => true, 'approved_at' => now()]);
    $this->leader->tenants()->attach($this->wren, ['role' => 'admin', 'membership_active' => true]);
    $this->scope = ['tenant' => $this->wren->slug];
    $this->url = route('community.organizer-texts.show', $this->scope);
    $this->phone = '+12025550121';
    $this->store = app(SoccerStore::class);
    $this->store->saveSettings($this->wren->id, ['roster_signup_sms_phone' => $this->phone]);
    $this->family = $this->store->insert('families', $this->wren->id, ['email' => $this->leader->email,
        'verified_at' => now(), 'profile' => $this->store->encrypt(['phone' => $this->phone])]);
    $this->form = ['mobile' => '(202) 555-0121', 'consent' => '1', 'version' => WrenOrganizerConsent::VERSION];
    $this->sender = $this->mock(TenantMessagingAccountResolver::class);
    $this->sender->shouldReceive('resolveWrenSignupSms')->andReturn(['sender' => 'fixture-fingerprint'])->byDefault();
    $this->gateway = $this->mock(TenantMessagingGateway::class);
});

it('provides a read-only public preview and an initially unchecked private opt-in', function () {
    $preview = route('community.organizer-texts.example');
    $this->get($preview)->assertOk()->assertSeeText(WrenOrganizerConsent::TEXT)->assertSeeText('read-only example')
        ->assertSeeText(WrenOrganizerConsent::CONFIRMATION)->assertSeeText('immediately send a confirmation text')
        ->assertSee(config('soccer.origin').'/privacy')->assertSee(config('soccer.origin').'/terms')->assertSeeText('Organizer SMS terms')
        ->assertSee($preview.'#sms-privacy')->assertSee($preview.'#sms-terms')->assertSeeText('Privacy policy for organizer signup texts')
        ->assertSeeText('Carriers are not liable for any delayed or undelivered messages.')
        ->assertSee('<strong>Reply STOP to unsubscribe or HELP for help.</strong>', false)
        ->assertSee('/community-assets/organizer-opt-in-example.png')->assertSee('/community-assets/organizer-confirmation-example.png')
        ->assertDontSee('<form', false)->assertDontSee('checked')->assertDontSee($this->phone)->assertDontSee($this->leader->email);
    foreach (['organizer-opt-in-example.png', 'organizer-confirmation-example.png'] as $image) {
        expect(getimagesize(public_path('community-assets/'.$image))['mime'])->toBe('image/png');
    }
    $this->post($preview, $this->form)->assertMethodNotAllowed();
    $this->get($this->url)->assertRedirect()->assertSessionHas('url.intended', $this->url);
    $this->post($this->url, $this->form)->assertRedirect();
    $this->actingAs($this->leader)->get(route('community.home', $this->scope))->assertSee($this->url);
    $page = $this->get($this->url)->assertOk()->assertSeeText(WrenOrganizerConsent::TEXT)
        ->assertDontSee('checked')->assertSee('id="opt-in-action" type="submit" disabled', false)->assertDontSee($this->phone);
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect(DB::table('wren_organizer_sms_consents')->count())->toBe(0);
});

it('pauses enrollment while the sender is awaiting carrier approval', function () {
    $this->sender->shouldReceive('resolveWrenSignupSms')->andReturnNull();
    $this->gateway->shouldNotReceive('sendWrenSignupSms');
    $this->actingAs($this->leader)->get($this->url)->assertOk()
        ->assertSeeText('Organizer text enrollment is paused')->assertDontSee('id="organizer-opt-in"', false);
    $this->post($this->url, $this->form)->assertRedirect($this->url);
    expect(DB::table('wren_organizer_sms_consents')->count())->toBe(0);
    Http::assertNothingSent();
});

it('only accepts current affirmative consent and keeps a private versioned record including withdrawal', function () {
    $this->gateway->shouldReceive('sendWrenSignupSms')->once()
        ->with($this->wren->id, $this->phone, WrenOrganizerConsent::CONFIRMATION, Mockery::type('string'), 'fixture-fingerprint')
        ->andReturn(['success' => true, 'provider_message_id' => 'SM'.str_repeat('a', 32)]);
    $this->actingAs($this->leader);
    foreach ([['consent' => '0'], ['version' => 'old'], ['mobile' => '+12025550125']] as $invalid) {
        $this->post($this->url, [...$this->form, ...$invalid])->assertRedirect($this->url)->assertSessionHasErrors(array_key_first($invalid))
            ->assertSessionMissing('_old_input.mobile');
    }
    expect(DB::table('wren_organizer_sms_consents')->count())->toBe(0);
    $this->post($this->url, $this->form)->assertRedirect($this->url);
    $this->post($this->url, $this->form)->assertRedirect($this->url);
    $record = DB::table('wren_organizer_sms_consents')->sole();
    expect($record->evidence)->not->toContain($this->phone, 'community_form')
        ->and($this->store->decrypt($record->evidence))->toMatchArray(['tenant_id' => $this->wren->id, 'user_id' => $this->leader->id,
            'phone' => $this->phone, 'action' => 'grant', 'text' => WrenOrganizerConsent::TEXT, 'version' => WrenOrganizerConsent::VERSION,
            'source' => 'community_form', 'actor_user_id' => $this->leader->id])->toHaveKey('recorded_at');
    $this->get($this->url)->assertSeeText('You’re opted in')->assertSeeText('Your confirmation text was accepted for sending.')
        ->assertSeeText(WrenOrganizerConsent::CONFIRMATION)->assertDontSee($this->phone);
    $this->delete($this->url)->assertRedirect($this->url);
    $this->delete($this->url)->assertRedirect($this->url);
    expect(DB::table('wren_organizer_sms_consents')->count())->toBe(2)
        ->and(app(WrenOrganizerConsent::class)->activeRevision($this->wren->id, $this->phone))->toBeNull();
    Http::assertNothingSent();
});

it('describes incomplete confirmations and allows the organizer to withdraw', function (array $result, string $heading) {
    $this->gateway->shouldReceive('sendWrenSignupSms')->once()->andReturn($result);
    $this->actingAs($this->leader)->post($this->url, $this->form)->assertRedirect($this->url);
    $this->get($this->url)->assertSeeText($heading)->assertSeeText('Withdraw opt-in')->assertDontSeeText('You’re opted in')
        ->assertDontSeeText('Your confirmation text was accepted for sending.');
    $this->delete($this->url)->assertRedirect($this->url);
    $this->get($this->url)->assertSee('id="organizer-opt-in"', false)->assertDontSeeText('Withdraw opt-in');
    Http::assertNothingSent();
})->with([
    'rate limited' => [['success' => false, 'error_code' => '20429'], 'Confirmation pending'],
    'no receipt' => [['success' => false], 'Confirmation status is unknown'],
    'invalid recipient' => [['success' => false, 'error_code' => '21211'], 'Confirmation could not be sent'],
]);

it('requires a unique verified family match and current access to both programs', function () {
    $other = User::factory()->create(['email' => 'other@example.test', 'is_active' => true, 'approved_at' => now()]);
    $other->tenants()->attach($this->wren, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($other)->get($this->url)->assertForbidden();
    $this->post($this->url, $this->form)->assertForbidden();
    $this->get(route('community.home', $this->scope))->assertOk()->assertDontSee($this->url);
    $this->store->insert('families', $this->wren->id, ['email' => $other->email, 'verified_at' => now(),
        'profile' => $this->store->encrypt(['phone' => $this->phone])]);
    $this->actingAs($this->leader)->post($this->url, $this->form)->assertForbidden();
    expect(DB::table('wren_organizer_sms_consents')->count())->toBe(0);
});
