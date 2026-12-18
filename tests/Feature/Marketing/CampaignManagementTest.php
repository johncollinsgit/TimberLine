<?php

use App\Models\MarketingCampaign;
use App\Models\MarketingGroup;
use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketing\MarketingSmsExecutionService;

beforeEach(function () {
    $this->tenant = Tenant::create(['name' => 'Forest', 'slug' => 'forest']);
    $this->other = Tenant::create(['name' => 'Another shop', 'slug' => 'another-shop']);
    $this->actor = User::factory()->create(['role' => 'marketing_manager', 'email_verified_at' => now()]);
    $this->actor->tenants()->attach($this->tenant);
    $this->actingAs($this->actor);
    $this->campaign = MarketingCampaign::create([
        'tenant_id' => $this->tenant->id, 'name' => 'Easley studio sale', 'status' => 'draft', 'channel' => 'sms',
    ]);
    $this->group = MarketingGroup::create(['name' => 'Local subscribers']);
    $this->campaign->groups()->attach($this->group);
    $this->version = $this->campaign->variants()->create([
        'name' => 'Original', 'status' => 'active', 'message_text' => 'Join us at the studio on Saturday.',
    ]);
    $this->person = MarketingProfile::create([
        'tenant_id' => $this->tenant->id, 'first_name' => 'Alex', 'last_name' => 'Sample', 'phone' => '+15550000001',
    ]);
    $this->group->profiles()->attach($this->person);
    $this->recipient = $this->campaign->recipients()->create([
        'marketing_profile_id' => $this->person->id, 'variant_id' => $this->version->id,
        'channel' => 'sms', 'status' => 'queued_for_approval',
    ]);
    $this->detail = route('marketing.campaigns.show', $this->campaign);
});

test('managers can find campaigns by group, view members, and start a draft with that group', function () {
    $private = MarketingGroup::create(['name' => 'Private group']);
    $private->profiles()->attach(MarketingProfile::create(['tenant_id' => $this->other->id, 'first_name' => 'Private member']));
    $this->get(route('marketing.campaigns', ['search' => 'local', 'status' => 'draft']))
        ->assertOk()->assertSeeText('Local subscribers')->assertSeeText('Easley studio sale')->assertDontSeeText('Unlinked');
    $this->get(route('marketing.campaigns', ['channel' => 'email']))->assertDontSeeText('Easley studio sale');
    $this->get(route('marketing.groups'))->assertOk()->assertSeeText('Local subscribers')->assertDontSeeText('Private group');
    $this->get(route('marketing.groups.show', $private))->assertNotFound();
    $this->get(route('marketing.groups.show', [$this->group, 'campaign' => $this->campaign->id]))
        ->assertOk()->assertSeeText('Alex Sample')->assertSeeText('Back to Easley studio sale')->assertDontSeeText('Private member');
    $this->get(route('marketing.campaigns.create', ['group_id' => $this->group->id]))
        ->assertOk()->assertSee('name="group_ids[]" value="'.$this->group->id.'" checked', false);
});

test('recipients past the old two hundred row limit are searchable and pageable', function () {
    foreach (range(1, 200) as $i) {
        $person = MarketingProfile::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Visitor'.$i]);
        $this->campaign->recipients()->create(['marketing_profile_id' => $person->id, 'channel' => 'sms', 'status' => 'queued_for_approval']);
    }
    $this->get($this->detail.'?recipients_page=5')->assertOk()->assertSeeText('Visitor200');
    $this->get($this->detail.'?recipient=Visitor200&recipient_status=queued_for_approval')
        ->assertOk()->assertSeeText('Visitor200')->assertDontSeeText('Alex Sample');
});

test('a review is specific to the message and pending recipients, and approval never dispatches', function () {
    $this->mock(MarketingSmsExecutionService::class)->shouldNotReceive('sendApprovedForCampaign');
    $approve = route('marketing.campaigns.approve-batch', $this->campaign);
    $draft = $this->get($this->detail)->assertOk()->assertSeeText('Join us at the studio on Saturday.');
    $token = $draft->viewData('pendingBatch')['signature'];
    $this->post($approve, ['review' => $token])->assertSessionHasErrors('confirm');
    $this->version->update(['message_text' => 'Changed message']);
    $this->post($approve, ['review' => $token, 'confirm' => 1])->assertSessionHasErrors('review');
    expect($this->recipient->refresh()->approved_at)->toBeNull();
    $token = $this->get($this->detail)->viewData('pendingBatch')['signature'];
    $this->post($approve, ['review' => $token, 'confirm' => 1])->assertRedirect($this->detail);
    expect($this->recipient->refresh()->status)->toBe('approved')
        ->and($this->recipient->approved_by)->toBe($this->actor->id)
        ->and($this->recipient->sent_at)->toBeNull()
        ->and($this->recipient->approvals()->count())->toBe(1);
    $this->post($approve, ['review' => $token, 'confirm' => 1])->assertSessionHasErrors('review');
});

test('a reviewed send passes only approved recipients to the established executor', function () {
    $this->recipient->update(['status' => 'approved']);
    $scheduled = MarketingProfile::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Scheduled']);
    $this->campaign->recipients()->create(['marketing_profile_id' => $scheduled->id, 'channel' => 'sms', 'status' => 'scheduled']);
    $send = route('marketing.campaigns.send-approved-sms', $this->campaign);
    $batch = $this->get($this->detail)->assertOk()->viewData('approvedBatch');
    $this->mock(MarketingSmsExecutionService::class)->shouldReceive('sendApprovedForCampaign')
        ->once()->withArgs(fn ($campaign, $options) => $campaign->is($this->campaign)
            && $options['recipient_ids'] === [$this->recipient->id] && $options['dry_run'] && $options['limit'] === 1)
        ->andReturn(['processed' => 1, 'sent' => 0, 'failed' => 0, 'skipped' => 0]);
    $this->post($send, ['review' => $batch['signature'], 'dry_run' => 1])->assertSessionHasErrors('confirm');
    $this->post($send, ['review' => $batch['signature'], 'dry_run' => 1, 'confirm' => 1])->assertRedirect($this->detail);
    $this->recipient->update(['status' => 'sent']);
    $this->post($send, ['review' => $batch['signature'], 'dry_run' => 1, 'confirm' => 1])->assertSessionHasErrors('review');
});

test('email preview is isolated and preserves the campaign subject', function () {
    $this->campaign->update(['channel' => 'email', 'message_subject' => 'Studio invitation', 'message_html' => '<b>Welcome</b>']);
    $this->get($this->detail)->assertOk()->assertSeeText('Studio invitation')
        ->assertSee('sandbox=""', false)->assertSee('&lt;b&gt;Welcome&lt;/b&gt;', false)->assertDontSee('<b>Welcome</b>', false);
});

test('batch approval preserves per-recipient email design checks and rolls back a partial approval', function () {
    $this->campaign->update(['channel' => 'email', 'message_html' => '<p>Studio day</p>']);
    $design = ['html_sha256' => hash('sha256', $this->campaign->message_html)];
    $this->recipient->update(['channel' => 'email', 'recommendation_snapshot' => ['email_design' => $design]]);
    $second = MarketingProfile::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Second']);
    $recipient = $this->campaign->recipients()->create([
        'marketing_profile_id' => $second->id, 'variant_id' => $this->version->id,
        'channel' => 'email', 'status' => 'queued_for_approval',
    ]);
    $foreign = MarketingProfile::create(['tenant_id' => $this->other->id, 'first_name' => 'Foreign']);
    $excluded = $this->campaign->recipients()->create([
        'marketing_profile_id' => $foreign->id, 'channel' => 'email', 'status' => 'queued_for_approval',
    ]);
    $approve = route('marketing.campaigns.approve-batch', $this->campaign);
    $token = $this->get($this->detail)->assertOk()->assertDontSeeText('Foreign')->viewData('pendingBatch')['signature'];
    $this->post($approve, ['review' => $token, 'confirm' => 1])->assertSessionHasErrors();
    expect($this->recipient->refresh()->approved_at)->toBeNull()
        ->and($this->recipient->approvals()->count())->toBe(0);
    $recipient->update(['recommendation_snapshot' => ['email_design' => $design]]);
    $token = $this->get($this->detail)->viewData('pendingBatch')['signature'];
    $this->post($approve, ['review' => $token, 'confirm' => 1])->assertRedirect($this->detail);
    expect($this->recipient->refresh()->recommendation_snapshot['email_design_approval'])->toEqual($design)
        ->and($recipient->refresh()->status)->toBe('approved')
        ->and($excluded->refresh()->status)->toBe('queued_for_approval');
});
