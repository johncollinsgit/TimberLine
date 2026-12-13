<?php

use App\Http\Controllers\Mobile\EverbranchMobileTeamWorkController;
use App\Http\Middleware\EnsureTeamWorkMobileEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile/v1/workspaces/{tenant}/team-work')->name('mobile.v1.team-work.')
    ->middleware(['auth:sanctum', 'mobile.tenant', EnsureTeamWorkMobileEnabled::class, \App\Http\Middleware\EnsureTeamWorkViewer::class, 'throttle:120,1'])
    ->group(function (): void {
        Route::middleware('abilities:mobile:read')->group(function (): void {
            Route::get('/event-performance', \App\Http\Controllers\TeamEventPerformanceController::class)->name('event-performance');
            Route::get('/setup', \App\Http\Controllers\TeamSetupController::class)->defaults('action', 'status')->name('setup');
            Route::get('/customers/events', \App\Http\Controllers\TeamCustomerLookupController::class)->defaults('action', 'events')->name('customers.events');
            Route::get('/customers/{profile}', \App\Http\Controllers\TeamCustomerLookupController::class)->whereNumber('profile')->defaults('action', 'detail')->name('customers.detail');
            Route::get('/customers', \App\Http\Controllers\TeamCustomerLookupController::class)->name('customers.search');
            Route::get('/events/{event}/customer-value', \App\Http\Controllers\TeamCustomerEventValueController::class)->whereUuid('event')->name('events.customer-value');
            Route::get('/events/{id}/confirmed-sales', \App\Http\Controllers\TeamConfirmedEventSalesController::class)->whereUuid('id')->name('events.confirmed-sales');
            Route::get('/events/{id}/profitability', \App\Http\Controllers\TeamEventProfitabilityController::class)->whereUuid('id')->name('events.profitability');
            Route::get('/events/{id}/intelligence', \App\Http\Controllers\TeamEventIntelligenceController::class)->whereUuid('id')->name('events.intelligence');
            Route::get('/events/{id}/day', [\App\Http\Controllers\TeamEventDayController::class, 'day'])->whereUuid('id')->name('events.day');
            Route::get('/booth-sales', [\App\Http\Controllers\TeamEventDayController::class, 'booths'])->name('booth-sales');
            Route::get('/events/{id}/essentials', \App\Http\Controllers\TeamEventEssentialsController::class)->whereUuid('id')->name('events.essentials');
            foreach (['areas', 'records', 'prefill'] as $action) {
                Route::get('/operations/'.$action, \App\Http\Controllers\Mobile\TeamsCompanionController::class)->defaults('action', $action)->name('operations.'.$action);
            }
            Route::get('/operations/records/{id}', \App\Http\Controllers\Mobile\TeamsCompanionController::class)->whereUuid('id')->defaults('action', 'record')->name('operations.record');
            foreach (['weather', 'sales'] as $action) {
                Route::get('/events/{id}/'.$action, \App\Http\Controllers\Mobile\TeamsCompanionController::class)->whereUuid('id')->defaults('action', $action)->name('events.'.$action);
            }
            Route::get('/offline-lease', \App\Http\Controllers\Mobile\TeamsCompanionController::class)->defaults('action', 'lease')->name('lease');
            Route::get('/events/my-tasks', \App\Http\Controllers\TeamEventTasksController::class)->name('events.my-tasks');
            Route::get('/events/asana/tasks/{id}/{kind?}', \App\Http\Controllers\TeamEventTasksController::class)->where('id', '[0-9]+')->where('kind', 'task|stories|subtasks|attachments')->defaults('action', 'detail')->name('events.source');
            Route::get('/studio/preset', \App\Http\Controllers\TeamStudioController::class)->defaults('action', 'preset')->name('studio.preset');
            Route::get('/studio', \App\Http\Controllers\TeamStudioController::class)->name('studio');
            Route::get('/', [EverbranchMobileTeamWorkController::class, 'data'])->name('data');
            Route::get('/projects/{id}/overview', [EverbranchMobileTeamWorkController::class, 'overview'])->whereUuid('id')->name('projects.overview');
            Route::get('/projects/{id}', [EverbranchMobileTeamWorkController::class, 'project'])->whereUuid('id')->name('projects.show');
            Route::get('/projects/{id}/templates/{template}', [EverbranchMobileTeamWorkController::class, 'template'])->whereUuid(['id', 'template'])->name('templates.show');
            Route::get('/tasks/{id}', [EverbranchMobileTeamWorkController::class, 'task'])->whereUuid('id')->name('tasks.show');
            Route::get('/inbox', [EverbranchMobileTeamWorkController::class, 'inbox'])->name('inbox');
            Route::get('/tasks/{task}/files', [EverbranchMobileTeamWorkController::class, 'taskFiles'])->whereUuid('task')->name('files.index');
            Route::get('/files/{upload}/download', [EverbranchMobileTeamWorkController::class, 'downloadFile'])->whereUuid('upload')->name('files.download');
            Route::get('/tasks/{id}/field-jobs', [EverbranchMobileTeamWorkController::class, 'linkedJobs'])->whereUuid('id')->name('field-links.jobs');
            Route::get('/field-jobs/{job}/tasks', [EverbranchMobileTeamWorkController::class, 'linkedTasks'])->whereNumber('job')->name('field-links.tasks');
        });
        Route::middleware('abilities:mobile:write')->group(function (): void {
            Route::post('/setup/draft', \App\Http\Controllers\TeamSetupController::class)->defaults('action', 'draft')->name('setup.draft');
            Route::post('/setup/finish', \App\Http\Controllers\TeamSetupController::class)->defaults('action', 'finish')->name('setup.finish');
            Route::post('/events/{id}/day', [\App\Http\Controllers\TeamEventDayController::class, 'day'])->whereUuid('id')->name('events.day.save');
            Route::post('/events/{id}/travel', \App\Http\Controllers\TeamEventEssentialsController::class)->whereUuid('id')->name('events.travel');
            Route::post('/operations/records/{id}/review', \App\Http\Controllers\Mobile\TeamsCompanionController::class)->whereUuid('id')->defaults('action', 'review')->name('operations.record.review');
            Route::post('/operations/areas', \App\Http\Controllers\Mobile\TeamsCompanionController::class)->defaults('action', 'areas')->name('operations.areas.create');
            foreach (['definition', 'draft', 'preview', 'create', 'budget', 'mapping', 'commerce'] as $action) {
                Route::post('/studio/'.$action, \App\Http\Controllers\TeamStudioController::class)->defaults('action', $action)->name('studio.'.$action);
            }
            Route::post('/events/asana/changes', \App\Http\Controllers\TeamEventTasksController::class)->defaults('action', 'prepare')->name('events.changes');
            foreach (['dispatch', 'reconcile'] as $action) {
                Route::post('/events/asana/changes/{id}/'.$action, \App\Http\Controllers\TeamEventTasksController::class)->whereUuid('id')->defaults('action', $action)->name('events.'.$action);
            }
            Route::post('/commands', [EverbranchMobileTeamWorkController::class, 'command'])->name('commands');
            Route::post('/inbox/{id}', [EverbranchMobileTeamWorkController::class, 'updateInbox'])->whereUuid('id')->name('inbox.update');
            Route::post('/tasks/{task}/files', [EverbranchMobileTeamWorkController::class, 'beginFile'])->whereUuid('task')->name('files.begin');
            Route::put('/files/{upload}/chunks/{index}', [EverbranchMobileTeamWorkController::class, 'chunkFile'])->whereUuid('upload')->whereNumber('index')->name('files.chunk');
            Route::post('/files/{upload}/complete', [EverbranchMobileTeamWorkController::class, 'completeFile'])->whereUuid('upload')->name('files.complete');
            Route::delete('/files/{upload}', [EverbranchMobileTeamWorkController::class, 'cancelFile'])->whereUuid('upload')->name('files.cancel');
            Route::post('/tasks/{id}/field-jobs/{job}', [EverbranchMobileTeamWorkController::class, 'linkJob'])->whereUuid('id')->whereNumber('job')->name('field-links.link');
        });
    });
