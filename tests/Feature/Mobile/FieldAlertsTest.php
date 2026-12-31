<?php

use App\Jobs\SendFieldWebPush;
use App\Models\EverbranchMobilePushDevice;
use App\Models\FieldServiceJob;
use App\Models\FieldServiceJobNotification;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantMemberPreference;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\FieldService\FieldServiceAccessService;
use App\Services\FieldService\FieldServiceJobNotificationService;
use App\Services\FieldService\TeamCommunicationService;
use App\Services\Mobile\FieldWebPush;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\VAPID;

beforeEach(function () {
    Queue::fake();
    $pair = VAPID::createVapidKeys();
    config(['field_push.public_key' => $pair['publicKey'], 'field_push.private_key' => $pair['privateKey'], 'field_push.subject' => 'mailto:crew@example.test']);
    $this->tenant = Tenant::create(['slug' => 'collins-electric', 'name' => 'Crew']);
    TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'field_service', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'entitlement_source' => 'test']);
    [$this->user, $this->other] = User::factory()->count(2)->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->tenant->users()->attach([$this->user->id, $this->other->id], ['role' => 'member', 'membership_active' => true]);
    $this->base = '/api/mobile/v1/workspaces/collins-electric/field-service';
    $this->url = $this->base.'/web/push';
    $token = $this->user->createToken('Field', ['mobile:read', 'mobile:write'], now()->addDays(30));
    $this->withToken($token->plainTextToken);
    $this->subscription = ['endpoint' => 'https://web.push.apple.com/test-subscription', 'keys' => ['auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), 'p256dh' => VAPID::createVapidKeys()['publicKey']]];
    $this->push = new class(app(FieldServiceAccessService::class)) extends FieldWebPush
    {
        public array $sent = [];

        public int $code = 201;

        protected function send(array $details, array $message): MessageSentReport
        {
            $this->sent[] = $message;

            return new MessageSentReport(new Request('POST', $details['endpoint']), new Response($this->code), $this->code === 201);
        }
    };
    app()->instance(FieldWebPush::class, $this->push);
});

it('returns stored alert defaults on the first read and keeps explicit opt-outs', function () {
    $url = $this->base.'/preferences';
    $first = $this->getJson($url)->assertOk()
        ->assertJsonPath('preferences.push_enabled', true)
        ->assertJsonPath('preferences.team_message_notifications', true)
        ->assertJsonPath('preferences.upcoming_job_notifications', true)
        ->json('preferences');
    expect($this->getJson($url)->assertOk()->json('preferences'))->toBe($first);

    $this->patchJson($url, ['team_message_notifications' => false, 'push_enabled' => false])->assertOk();
    $this->getJson($url)->assertOk()
        ->assertJsonPath('preferences.team_message_notifications', false)
        ->assertJsonPath('preferences.push_enabled', false);
});

it('includes server defaults in the first preference update without overriding a mute', function () {
    $this->patchJson($this->base.'/preferences', ['team_message_notifications' => false])
        ->assertOk()
        ->assertJsonPath('preferences.team_message_notifications', false)
        ->assertJsonPath('preferences.upcoming_job_notifications', true)
        ->assertJsonPath('preferences.push_enabled', true);
});

it('validates browser subscriptions, owns endpoints and can test and disconnect just this phone', function () {
    $bad = $this->subscription;
    $bad['endpoint'] = 'https://example.test/elsewhere';
    $this->putJson($this->url, ['subscription' => $bad])->assertUnprocessable();
    $this->putJson($this->url, ['subscription' => $this->subscription])->assertOk();
    $this->putJson($this->url, ['subscription' => $this->subscription])->assertOk();
    $endpoint = ['endpoint' => $this->subscription['endpoint']];
    $this->postJson($this->url.'/status', $endpoint)->assertOk()->assertJsonPath('registered', true);
    $this->postJson($this->url.'/test', $endpoint)->assertJsonPath('accepted', true);
    $device = EverbranchMobilePushDevice::sole();
    expect($device->getRawOriginal('device_token'))->not->toContain($endpoint['endpoint']);
    expect(EverbranchMobilePushDevice::nativeApps()->count())->toBe(0);
    $this->deleteJson($this->url, $endpoint)->assertOk();
    $this->postJson($this->url.'/status', $endpoint)->assertJsonPath('registered', false);
    $this->postJson($this->url.'/test', $endpoint)->assertStatus(409);
    config(['field_push.private_key' => null]);
    $this->postJson($this->url.'/status', $endpoint)->assertJsonPath('public_key', null);
});

it('delivers an unread direct message only to the current allowed recipient and honors mute and revocation', function () {
    $this->putJson($this->url, ['subscription' => $this->subscription])->assertOk();
    $service = app(TeamCommunicationService::class);
    $channel = $service->directChannel($this->tenant, $this->other, $this->user);
    $message = $service->post($this->tenant, $this->other, $channel, 'Private chat', (string) Str::uuid());
    Queue::assertPushed(SendFieldWebPush::class, fn ($job) => $job->kind === 'message' && $job->eventId === $message->id);
    $device = EverbranchMobilePushDevice::sole();
    (new SendFieldWebPush('message', $message->id))->handle($this->push);
    Queue::assertPushed(SendFieldWebPush::class, fn ($job) => $job->deviceId === $device->id);
    $send = fn () => $this->push->deliver($device, $this->tenant, 'message', $message->id);
    expect($send())->toBe('accepted');
    expect($this->push->sent[0]['id'])->toBe($channel->id)
        ->and(json_encode($this->push->sent))->not->toContain('Private chat');
    $channel->members()->updateExistingPivot($this->user->id, ['muted_at' => now()]);
    expect($send())->toBe('suppressed');
    $channel->members()->updateExistingPivot($this->user->id, ['muted_at' => null]);
    TenantMemberPreference::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->user->id, 'push_enabled' => true, 'team_message_notifications' => false]);
    expect($send())->toBe('suppressed');
    TenantMemberPreference::query()->where('user_id', $this->user->id)->update(['team_message_notifications' => true]);
    $this->user->tokens()->delete();
    expect($send())->toBe('suppressed')->and($this->push->sent)->toHaveCount(1);
});

it('sends material alerts without a native device, suppresses foreign and read events and retires expired subscriptions', function () {
    $this->putJson($this->url, ['subscription' => $this->subscription])->assertOk();
    $device = EverbranchMobilePushDevice::sole();
    $job = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Private job', 'status' => 'open']);
    $notify = fn () => app(FieldServiceJobNotificationService::class)->notifyJobEvent($job, $this->other, 'material_requested', 'Private material', 'material-requested:1', [$this->user->id]);
    $notify();
    $notify();
    Queue::assertPushed(SendFieldWebPush::class, 1);
    $alert = FieldServiceJobNotification::sole();
    $send = fn () => $this->push->deliver($device, $this->tenant, 'alert', $alert->id);
    expect($send())->toBe('accepted')->and(json_encode($this->push->sent))->not->toContain('Private');
    $foreign = Tenant::create(['slug' => 'foreign-work', 'name' => 'Other']);
    expect($this->push->deliver($device, $foreign, 'alert', $alert->id))->toBe('suppressed');
    $this->push->code = 503;
    expect($send())->toBe('retry');
    $this->push->code = 410;
    expect($send())->toBe('expired')->and($device->fresh()->notifications_enabled)->toBeFalse();
    $this->postJson($this->base.'/notifications/'.$alert->id.'/read')->assertOk();
    expect($send())->toBe('suppressed');
});

it('separates only unassigned unscheduled imports before pagination and keeps the old list intact', function () {
    $new = fn ($title, $source = null, $lead = null) => FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => $title, 'status' => 'open', 'external_source' => $source, 'operational_status' => 'needs_details', 'assigned_user_id' => $lead]);
    $new('Daily');
    $new('Scheduled crew', 'quickbooks_reviewed', $this->user->id);
    $new('Imported proposal', 'quickbooks_reviewed');
    $url = $this->base.'?view=list&bucket=current&filter=active';
    $this->getJson($url)->assertOk()->assertJsonCount(3, 'jobs');
    $this->getJson($url.'&queue=field')->assertOk()->assertJsonCount(2, 'jobs')->assertJsonPath('counts.imports', 1)->assertJsonMissing(['title' => 'Imported proposal']);
    $this->getJson($url.'&queue=imports')->assertOk()->assertJsonCount(1, 'jobs')->assertJsonPath('jobs.0.title', 'Imported proposal');
    expect(DB::table('field_service_jobs')->where('tenant_id', $this->tenant->id)->count())->toBe(3);
});

it('can start and finish an original photo after browsing a gallery and still throttles repeated starts', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    config(['filesystems.workspace_asset_disk' => 'local']);
    $job = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Crew upload', 'status' => 'open', 'assigned_user_id' => $this->user->id, 'operational_status' => 'scheduled', 'scheduled_for' => now()]);
    $file = Illuminate\Http\UploadedFile::fake()->image('panel.jpg', 640, 480);
    $bytes = file_get_contents($file->getRealPath());
    $path = $this->base.'/uploads';
    for ($i = 0; $i < 32; $i++) {
        $this->getJson($this->base.'/web/job-order')->assertOk();
    }
    $data = ['file_name' => 'panel.jpg', 'mime_type' => 'image/jpeg', 'file_size' => strlen($bytes), 'job_id' => $job->id];
    $this->withHeader('Idempotency-Key', (string) Str::uuid());
    $upload = $this->postJson($path.'/initialize', $data)->assertCreated()->json();
    $chunk = ['token' => $upload['token'], 'offset' => 0, 'contents_base64' => base64_encode($bytes), 'checksum_sha256' => hash('sha256', $bytes)];
    $this->putJson($path.'/'.$upload['upload_id'].'/chunks/0', $chunk)->assertOk();
    $asset = $this->postJson($path.'/complete', ['token' => $upload['token'], 'checksum_sha256' => $chunk['checksum_sha256']])->assertCreated()->json('asset_id');
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('today_jobs.0.cover_photo.id', $asset);
    $job->forceFill(['scheduled_for' => null])->save();
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('recent_jobs.0.cover_photo.id', $asset);
    App\Models\WorkspaceAsset::findOrFail($asset)->update(['visibility' => 'owner']);
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonCount(0, 'recent_jobs');
    $this->withHeader('Idempotency-Key', (string) Str::uuid());
    for ($i = 1; $i < 30; $i++) {
        $this->postJson($path.'/initialize', $data)->assertSuccessful();
    }
    $this->postJson($path.'/initialize', $data)->assertTooManyRequests();
});

it('counts beyond the first page and resolves an older material without reading it or crossing accounts', function () {
    $job = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Panel', 'status' => 'open']);
    $data = ['tenant_id' => $this->tenant->id, 'user_id' => $this->user->id, 'channel' => 'in_app',
        'field_service_job_id' => $job->id, 'event_type' => 'material_requested', 'status' => 'delivered', 'sent_at' => now()];
    $old = FieldServiceJobNotification::create($data + ['event_key' => 'material-requested:17']);
    for ($i = 1; $i <= 100; $i++) {
        FieldServiceJobNotification::create($data + ['event_key' => 'other:'.$i]);
    }
    $foreign = FieldServiceJobNotification::create(['user_id' => $this->other->id, 'event_key' => 'other-account'] + $data);
    $url = $this->base.'/notifications';
    $cursor = $this->getJson($url)->assertOk()->assertJsonPath('unread', 101)->assertJsonCount(100, 'notifications')->json('next_cursor');
    $this->getJson($url.'?before_id='.$cursor.'&unread_only=1')->assertOk()->assertJsonCount(1, 'notifications')->assertJsonPath('notifications.0.destination.material_id', 17);
    $this->getJson($url.'?alert_id='.$old->id)->assertOk()->assertJsonPath('notifications.0.destination.tab', 'materials')->assertJsonPath('notifications.0.read', false);
    $this->getJson($url.'?alert_id='.$foreign->id)->assertOk()->assertJsonCount(0, 'notifications');
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('counts.unread', 101);
});

it('registers using the installed web cookie and suppresses delivery after sign out', function () {
    $this->user->forceFill(['password' => bcrypt('sample-field-123')])->save();
    $this->withoutHeader('Authorization')->withHeaders(['X-Everbranch-Field-Web' => '1', 'Origin' => 'http://localhost']);
    $response = $this->postJson('/api/mobile/v1/auth/password', ['email' => $this->user->email, 'password' => 'sample-field-123']);
    $response->assertOk()->assertJsonPath('access_token', 'field-cookie-session');
    $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'everbranch_field_session');
    $this->withCredentials()->withUnencryptedCookie('everbranch_field_session', $cookie->getValue());
    Illuminate\Support\Facades\Auth::forgetGuards();
    $this->putJson($this->url, ['subscription' => $this->subscription])->assertOk();
    $this->postJson($this->url.'/status', ['endpoint' => $this->subscription['endpoint']])->assertJsonPath('registered', true);
    $device = EverbranchMobilePushDevice::sole();
    $this->postJson('/api/mobile/v1/auth/logout')->assertOk();
    Illuminate\Support\Facades\Auth::forgetGuards();
    $this->postJson($this->url.'/status')->assertUnauthorized();
    expect($this->push->deliver($device, $this->tenant, 'test', 0))->toBe('suppressed');
});

it('does not send to a user removed from the workspace or for a channel that has been read', function () {
    $this->putJson($this->url, ['subscription' => $this->subscription])->assertOk();
    $service = app(TeamCommunicationService::class);
    $channel = $service->directChannel($this->tenant, $this->other, $this->user);
    $message = $service->post($this->tenant, $this->other, $channel, 'Sample', (string) Str::uuid());
    $device = EverbranchMobilePushDevice::sole();
    $channel->members()->updateExistingPivot($this->user->id, ['last_read_at' => now()->addSecond()]);
    $send = fn () => $this->push->deliver($device, $this->tenant, 'message', $message->id);
    expect($send())->toBe('suppressed');
    $channel->members()->updateExistingPivot($this->user->id, ['last_read_at' => null]);
    $this->tenant->users()->updateExistingPivot($this->user->id, ['membership_active' => false]);
    expect($send())->toBe('suppressed')->and($this->push->sent)->toBeEmpty();
});

it('keeps browsing, photo previews and chunk transfers out of the message send and attachment start limits', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $room = app(TeamCommunicationService::class)->directChannel($this->tenant, $this->user, $this->other);
    $channel = $this->base.'/channels/'.$room->id;
    for ($i = 0; $i < 32; $i++) {
        $this->getJson($channel)->assertOk();
    }
    $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR6kAAAAASUVORK5CYII=');
    $data = ['file_name' => 'Photo.png', 'mime_type' => 'image/png', 'file_size' => strlen($bytes), 'client_uuid' => (string) Str::uuid()];
    $upload = $this->postJson($channel.'/attachments/initialize', $data)->assertCreated()->json();
    $endpoint = $channel.'/attachments/'.$upload['upload_id'];
    // Small chunks simulate the request count of several full-size photos.
    foreach (str_split($bytes, 2) as $index => $part) {
        $this->postJson($endpoint.'/chunks', ['token' => $upload['token'], 'offset' => $index * 2, 'contents_base64' => base64_encode($part), 'checksum_sha256' => hash('sha256', $part)])->assertOk();
    }
    $this->postJson($endpoint.'/complete', ['token' => $upload['token'], 'checksum_sha256' => hash('sha256', $bytes)])->assertOk();
    $this->postJson($channel.'/messages', ['client_uuid' => (string) Str::uuid(), 'attachment_ids' => [$upload['upload_id']]])->assertCreated();
    $this->get($endpoint)->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($bytes);
    for ($i = 1; $i < 30; $i++) {
        $this->postJson($channel.'/attachments/initialize', $data)->assertCreated();
    }
    $this->postJson($channel.'/attachments/initialize', $data)->assertTooManyRequests()->assertHeader('Retry-After');
    $this->postJson($channel.'/messages', ['client_uuid' => (string) Str::uuid(), 'body' => 'Still here'])->assertCreated();
});

it('previews a web upload on its job note and refuses unrelated or already linked photos', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    config(['filesystems.workspace_asset_disk' => 'local']);
    $job = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Kitchen', 'status' => 'open', 'assigned_user_id' => $this->user->id]);
    $other = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Panel', 'status' => 'open', 'assigned_user_id' => $this->user->id]);
    $file = Illuminate\Http\UploadedFile::fake()->image('panel.jpg', 640, 480);
    $bytes = file_get_contents($file->getRealPath());
    $path = $this->base.'/uploads';
    $data = ['file_name' => 'Photo.jpg', 'mime_type' => 'image/jpeg', 'file_size' => strlen($bytes), 'job_id' => $job->id];
    $this->withHeader('Idempotency-Key', (string) Str::uuid());
    $upload = $this->postJson($path.'/initialize', $data)->assertCreated()->json();
    $chunk = ['token' => $upload['token'], 'offset' => 0, 'contents_base64' => base64_encode($bytes), 'checksum_sha256' => hash('sha256', $bytes)];
    $this->putJson($path.'/'.$upload['upload_id'].'/chunks/0', $chunk)->assertOk();
    $id = $this->postJson($path.'/complete', ['token' => $upload['token'], 'checksum_sha256' => $chunk['checksum_sha256']])->assertCreated()->json('asset_id');
    $asset = App\Models\WorkspaceAsset::findOrFail($id);
    $jobUrl = $this->base.'/jobs/'.$job->id;
    for ($i = 0; $i < 32; $i++) {
        $this->getJson($this->base.'/web/job-order')->assertOk();
    }
    $this->postJson($jobUrl.'/materials/requests', ['name' => 'Switch'])->assertCreated();
    $note = ['attachment_asset_ids' => [$id]];
    $this->postJson($this->base.'/jobs/'.$other->id.'/comments', $note)->assertUnprocessable();
    $asset->update(['uploaded_by_user_id' => $this->other->id]);
    $this->postJson($jobUrl.'/comments', $note)->assertUnprocessable();
    $asset->update(['uploaded_by_user_id' => $this->user->id, 'visibility' => 'owner']);
    $this->postJson($jobUrl.'/comments', $note)->assertUnprocessable();
    $asset->update(['visibility' => 'team']);
    $this->postJson($jobUrl.'/comments', $note)->assertCreated()->assertJsonPath('attachments.0.id', $id);
    $this->postJson($jobUrl.'/comments', $note)->assertUnprocessable();
    $this->getJson($jobUrl)->assertOk()->assertJsonCount(1, 'job.activity')->assertJsonPath('job.activity.0.attachments.0.id', $id);
    $this->get($this->base.'/assets/'.$id.'?thumbnail=1')->assertOk();
});

it('keeps the document and photo library usable after browsing without bypassing the shared action limit', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    config(['filesystems.workspace_asset_disk' => 'local']);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'documents', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'entitlement_source' => 'test']);
    for ($i = 0; $i < 32; $i++) {
        $this->getJson($this->base.'/web/job-order')->assertOk();
    }
    $base = '/api/mobile/v1/workspaces/collins-electric';
    $url = $base.'/modules/documents/actions/upload_assets';
    $photo = Illuminate\Http\UploadedFile::fake()->image('Photo.jpg', 640, 480);
    $id = $this->post($url, ['files' => [$photo]], ['Accept' => 'application/json'])->assertCreated()->json('resource_ids.0');
    $this->getJson($base.'/modules/documents')->assertOk()->assertJsonPath('screen.sections.0.items.0.id', (string) $id);
    $this->get($this->base.'/assets/'.$id.'?thumbnail=1')->assertOk();
    for ($i = 1; $i < 30; $i++) {
        $this->postJson($url)->assertUnprocessable();
    }
    $this->postJson($base.'/branches/documents/actions/upload_assets')->assertTooManyRequests();
});

it('lets a crew member clock in, take a break and finish after browsing and polling messages', function () {
    $job = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Site check', 'status' => 'open', 'operational_status' => 'active', 'assigned_user_id' => $this->user->id]);
    $room = app(TeamCommunicationService::class)->directChannel($this->tenant, $this->user, $this->other);
    for ($i = 0; $i < 61; $i++) {
        $this->getJson($this->base.'/channels/'.$room->id)->assertOk();
    }
    $clock = $this->base.'/clock';
    $this->postJson($clock.'/start', ['job_id' => $job->id, 'client_uuid' => (string) Str::uuid()])->assertCreated()->assertJsonPath('timer.status', 'running');
    $this->postJson($clock.'/pause', ['client_uuid' => (string) Str::uuid()])->assertOk()->assertJsonPath('timer.status', 'paused');
    $this->postJson($clock.'/resume', ['client_uuid' => (string) Str::uuid()])->assertOk()->assertJsonPath('timer.status', 'running');
    $this->postJson($clock.'/stop', ['client_uuid' => (string) Str::uuid()])->assertOk()->assertJsonPath('timer.status', 'submitted');
    $this->postJson($this->base.'/channels/'.$room->id.'/unread')->assertOk();
    $this->postJson($this->base.'/jobs/'.$job->id.'/materials/requests', ['name' => 'Cover'])->assertCreated();
});

it('still throttles clock changes together without blocking the crew from viewing their timer', function () {
    $clock = $this->base.'/clock';
    for ($i = 0; $i < 60; $i++) {
        $this->postJson($clock.'/pause', ['client_uuid' => 'invalid'])->assertUnprocessable();
    }
    $this->postJson($clock.'/start', ['client_uuid' => (string) Str::uuid()])->assertTooManyRequests()->assertHeader('Retry-After');
    $this->getJson($clock.'/current')->assertOk()->assertJsonPath('timer', null);
});
