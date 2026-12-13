<?php

use App\Models\TeamOperationAttempt;
use App\Models\TeamOperationRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Support/TeamStudioFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['team_work.enabled' => true, 'team_work.premium_enabled' => true, 'team_operations.enabled' => true]);
    [$this->tenant, $this->owner] = teamWorkspace();
    $this->area = studioArea($this->tenant);
    $this->event = TeamOperationRecord::create(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'area_id' => $this->area->id, 'kind' => 'event',
        'title' => 'Fictional Winter Show', 'source_key' => hash('sha256', Str::uuid()), 'status' => 'accepted', 'version' => 1, 'starts_on' => '2026-12-12',
        'ends_on' => '2026-12-13', 'data' => ['address' => '10 Winter Ave']]);
    $this->member = teamMember($this->tenant, 'member');
    DB::table('team_area_members')->insert(['id' => Str::uuid(), 'tenant_id' => $this->tenant->id, 'area_id' => $this->area->id, 'user_id' => $this->member->id, 'role' => 'editor']);
    $this->scope = '?tenant='.$this->tenant->slug.'&area='.$this->area->id;
    $this->url = '/team/events/'.$this->event->id.'/day'.$this->scope;
    $this->check = ['action' => 'check', 'request_id' => (string) Str::uuid(), 'event_version' => 1, 'revision' => 0, 'step' => 'setup', 'done' => true];
});

test('a handoff is shared and retryable but cannot overwrite a newer decision', function () {
    $headers = ['Idempotency-Key' => $this->check['request_id']];
    $this->actingAs($this->member)->postJson($this->url, $this->check)->assertUnprocessable();
    $this->postJson($this->url, $this->check, $headers)->assertOk()->assertJsonPath('steps.setup.done', true);
    $this->actingAs($this->owner)->getJson($this->url)->assertOk()->assertJsonPath('steps.setup.author', $this->member->name);
    $id = (string) Str::uuid();
    $undo = ['request_id' => $id, 'done' => false] + $this->check;
    $this->postJson($this->url, $undo, ['Idempotency-Key' => $id])->assertConflict();
    $this->postJson($this->url, ['revision' => 1] + $undo, ['Idempotency-Key' => $id])->assertOk()->assertJsonPath('steps.setup.done', false);
    $this->actingAs($this->member)->postJson($this->url, $this->check, $headers)->assertOk()->assertJsonPath('revision', 2)->assertJsonPath('steps.setup.done', false);
    $this->postJson($this->url, ['step' => 'return'] + $this->check, $headers)->assertConflict();
    expect(TeamOperationAttempt::where('kind', 'event.day')->count())->toBe(2);
    expect($this->event->fresh()->version)->toBe(1);
    Http::assertNothingSent();
});

test('only managers can plan, and feedback stays encrypted inside the event', function () {
    $id = (string) Str::uuid();
    $plan = ['request_id' => $id, 'event_version' => 1, 'revision' => 0, 'action' => 'plan', 'plan' => ['pickup' => 'Sat 7am', 'packages' => 'Gate 4']];
    $headers = ['Idempotency-Key' => $id];
    $this->actingAs($this->member)->postJson($this->url, $plan, $headers)->assertForbidden();
    $this->actingAs($this->owner)->postJson($this->url, ['plan' => ['payment' => 'paid']] + $plan, $headers)->assertUnprocessable();
    $this->postJson($this->url, $plan, $headers)->assertOk()->assertJsonPath('plan.packages', 'Gate 4');
    $feedback = ['request_id' => (string) Str::uuid(), 'action' => 'feedback', 'text' => 'Bring extra signs', 'event_version' => 1, 'revision' => 1];
    $this->actingAs($this->member)->postJson($this->url, $feedback, ['Idempotency-Key' => $feedback['request_id']])->assertOk()->assertJsonPath('feedback.0.mine', true);
    $this->actingAs($this->owner)->getJson($this->url)->assertOk()->assertJsonPath('feedback.0.text', $feedback['text']);
    expect(DB::table('team_operation_attempts')->where('request_id', $feedback['request_id'])->value('payload'))->not->toContain($feedback['text']);
    DB::table('team_area_members')->where('user_id', $this->member->id)->delete();
    $this->actingAs($this->member)->getJson($this->url)->assertForbidden();
    $this->postJson($this->url, $feedback, ['Idempotency-Key' => $feedback['request_id']])->assertForbidden();
    $this->actingAs($this->owner)->getJson(str_replace($this->area->id, Str::uuid(), $this->url))->assertNotFound();
    Http::assertNothingSent();
});

test('the admin list includes unlinked events and excludes other workspaces and viewers', function () {
    $url = '/team/booth-sales'.$this->scope;
    $this->actingAs($this->owner)->getJson($url.'&event_scope=all')->assertOk()
        ->assertJsonCount(1, 'items')->assertJsonPath('items.0.pay_linked', false)->assertJsonMissingPath('items.0.sales');
    $this->getJson($url.'&event_scope=window&calendar_from=2026-12-12&calendar_to=2026-12-12')->assertOk()->assertJsonPath('items.0.id', $this->event->id);
    $this->actingAs($this->member)->getJson($url.'&event_scope=all')->assertForbidden();
    [$other, $owner] = teamWorkspace();
    $this->actingAs($owner)->getJson(str_replace($this->tenant->slug, $other->slug, $this->url))->assertNotFound();
});

test('event coordinators see shared progress and can pass on a handoff without seeing sales', function () {
    DB::table('team_area_members')->where('user_id', $this->member->id)->update(['role' => 'coordinator']);
    $check = ['request_id' => (string) Str::uuid(), 'event_version' => 1, 'revision' => 0, 'action' => 'check', 'step' => 'pickup', 'done' => true];
    $this->actingAs($this->owner)->postJson($this->url, $check, ['Idempotency-Key' => $check['request_id']])->assertOk();
    $this->actingAs($this->member)->getJson($this->url)->assertOk()->assertJsonPath('steps.pickup.done', true)->assertJsonPath('can_write', true)->assertJsonPath('can_plan', false);
    $setup = array_replace($check, ['request_id' => (string) Str::uuid(), 'revision' => 1, 'step' => 'setup']);
    $this->postJson($this->url, $setup, ['Idempotency-Key' => $setup['request_id']])->assertOk();
    $this->getJson('/team/booth-sales'.$this->scope.'&event_scope=all')->assertForbidden();
    $this->actingAs($this->owner)->getJson($this->url)->assertOk()->assertJsonPath('steps.setup.done', true);
});
