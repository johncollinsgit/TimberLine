<?php

// Anonymous engagement only. Never load or write an account session during navigation.
\Illuminate\Support\Facades\Route::post('/marketplace/engagement', \App\Http\Controllers\Marketplace\PageClickController::class)
    ->middleware(['throttle:150,1,mm-click', 'signed:relative'])->name('marketplace.measure');

\Illuminate\Support\Facades\Route::post('/pos/square/webhook', \App\Http\Controllers\PosSquareWebhookController::class)
    ->middleware('throttle:300,1')->name('pos.square.webhook');

\Illuminate\Support\Facades\Route::post('/team/operations/push/{connection}', \App\Http\Controllers\TeamOperationsPushController::class)->whereUuid('connection')->middleware('throttle:120,1')->name('team.operations.push');

use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\Integrations\LevelFoundationsTranscriptionController;
use App\Http\Controllers\Mobile\EverbranchMobileAssetUploadController;
use App\Http\Controllers\Mobile\EverbranchMobileAuthController;
use App\Http\Controllers\Mobile\EverbranchMobileClassSchedulingController;
use App\Http\Controllers\Mobile\EverbranchMobileController;
use App\Http\Controllers\Mobile\EverbranchMobileDispatchController;
use App\Http\Controllers\Mobile\EverbranchMobileEmployeeController;
use App\Http\Controllers\Mobile\EverbranchMobileEstimatorController;
use App\Http\Controllers\Mobile\EverbranchMobileFieldServiceController;
use App\Http\Controllers\Mobile\EverbranchMobileInvoiceController;
use App\Http\Controllers\Mobile\EverbranchMobileLandlordController;
use App\Http\Controllers\Mobile\EverbranchMobileMaterialEvidenceController;
use App\Http\Controllers\Mobile\EverbranchMobileTeamController;
use App\Http\Controllers\Mobile\EverbranchMobileTimeClockController;
use App\Http\Controllers\Mobile\EverbranchMobileTimeHoursController;
use App\Http\Controllers\Mobile\EverbranchMobileVoiceController;
use App\Http\Controllers\Mobile\EverbranchMobileWorkCandidateController;
use App\Http\Controllers\Mobile\EverbranchMobileWorkforceController;
use Illuminate\Support\Facades\Route;

Route::post('/integrations/level-foundations/transcriptions', [LevelFoundationsTranscriptionController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('integrations.level-foundations.transcriptions.store');

Route::prefix('mobile/v1')->name('mobile.v1.')->group(function (): void {
    Route::get('/auth/teams-availability', \App\Http\Controllers\Mobile\TeamsMobileAvailabilityController::class)
        ->middleware('throttle:30,1')
        ->name('auth.teams-availability');
    Route::post('/auth/password', [EverbranchMobileAuthController::class, 'password'])
        ->middleware('throttle:5,1')
        ->name('auth.password');
    Route::post('/auth/exchange', [EverbranchMobileAuthController::class, 'exchange'])
        ->middleware('throttle:20,1')
        ->name('auth.exchange');
    Route::get('/asset-previews/{tenant}/{asset}', [EverbranchMobileFieldServiceController::class, 'signedAssetPreview'])
        ->middleware(['signed', 'throttle:600,1'])
        ->whereNumber('asset')
        ->name('asset-previews.show');

    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function (): void {
        Route::post('/auth/refresh', [EverbranchMobileAuthController::class, 'refresh'])->middleware('abilities:mobile:read')->name('auth.refresh');
        Route::post('/auth/logout', [EverbranchMobileAuthController::class, 'logout'])->middleware('abilities:mobile:read')->name('auth.logout');
        Route::get('/auth/sessions', [EverbranchMobileAuthController::class, 'sessions'])->middleware('abilities:mobile:read')->name('auth.sessions');
        Route::delete('/auth/sessions/{token}', [EverbranchMobileAuthController::class, 'revokeSession'])
            ->middleware('abilities:mobile:write')
            ->whereNumber('token')
            ->name('auth.sessions.revoke');

        Route::get('/workspaces', [EverbranchMobileController::class, 'workspaces'])->middleware('abilities:mobile:read')->name('workspaces');
        Route::get('/teams/workspaces', \App\Http\Controllers\Mobile\TeamsMobileWorkspacesController::class)
            ->middleware([\App\Http\Middleware\EnsureTeamWorkMobileEnabled::class, 'abilities:mobile:read'])->name('teams.workspaces');
        Route::get('/account/preferences', [EverbranchMobileController::class, 'preferences'])->middleware('abilities:mobile:read')->name('account.preferences');
        Route::patch('/account/preferences', [EverbranchMobileController::class, 'updatePreferences'])->middleware('abilities:mobile:write')->name('account.preferences.update');
        Route::post('/account/push-device', [EverbranchMobileController::class, 'registerPushDevice'])->middleware('abilities:mobile:write')->name('account.push-device.register');
        Route::delete('/account/push-device', [EverbranchMobileController::class, 'unregisterPushDevice'])->middleware('abilities:mobile:write')->name('account.push-device.unregister');
        Route::post('/employee-invitations/accept', [EverbranchMobileEmployeeController::class, 'accept'])->middleware(['abilities:mobile:write', 'throttle:20,1'])->name('employee-invitations.accept');

        Route::prefix('/landlord')->group(function (): void {
            Route::get('/bootstrap', [EverbranchMobileLandlordController::class, 'bootstrap'])->middleware('abilities:mobile:read')->name('landlord.bootstrap');
            Route::get('/tenants', [EverbranchMobileLandlordController::class, 'tenants'])->middleware('abilities:mobile:read')->name('landlord.tenants');
            Route::get('/tenants/{tenant}', [EverbranchMobileLandlordController::class, 'tenant'])->middleware('abilities:mobile:read')->whereNumber('tenant')->name('landlord.tenants.show');
            Route::patch('/access-requests/{accessRequest}', [EverbranchMobileLandlordController::class, 'decideAccess'])->middleware(['abilities:mobile:write', 'throttle:20,1'])->whereNumber('accessRequest')->name('landlord.access.decide');
            Route::patch('/support/{inquiry}', [EverbranchMobileLandlordController::class, 'updateInquiry'])->middleware(['abilities:mobile:write', 'throttle:30,1'])->whereNumber('inquiry')->name('landlord.support.update');
            Route::get('/tickets', [EverbranchMobileLandlordController::class, 'tickets'])->middleware('abilities:mobile:read')->name('landlord.tickets');
            Route::get('/tickets/{ticket}', [EverbranchMobileLandlordController::class, 'ticket'])->middleware('abilities:mobile:read')->whereNumber('ticket')->name('landlord.tickets.show');
            Route::patch('/tickets/{ticket}', [EverbranchMobileLandlordController::class, 'triageTicket'])->middleware(['abilities:mobile:write', 'throttle:60,1'])->whereNumber('ticket')->name('landlord.tickets.triage');
            Route::post('/tickets/{ticket}/reply', [EverbranchMobileLandlordController::class, 'replyTicket'])->middleware(['abilities:mobile:write', 'throttle:60,1'])->whereNumber('ticket')->name('landlord.tickets.reply');
        });

        Route::prefix('/workspaces/{tenant}')
            ->middleware('mobile.tenant')
            ->group(function (): void {
                require __DIR__.'/payments-mobile.php';
                Route::get('/bootstrap', [EverbranchMobileController::class, 'bootstrap'])->middleware('abilities:mobile:read')->name('workspace.bootstrap');
                Route::patch('/branding', [EverbranchMobileController::class, 'updateBranding'])->middleware(['abilities:mobile:write', 'throttle:20,1'])->name('workspace.branding.update');
                Route::get('/support-tickets', [EverbranchMobileController::class, 'supportTickets'])->middleware('abilities:mobile:read')->name('workspace.support.index');
                Route::post('/support-tickets', [EverbranchMobileController::class, 'createSupportTicket'])->middleware(['abilities:mobile:write', 'throttle:20,1'])->name('workspace.support.create');
                Route::get('/support-tickets/{ticket}', [EverbranchMobileController::class, 'supportTicket'])->middleware('abilities:mobile:read')->whereNumber('ticket')->name('workspace.support.show');
                Route::post('/support-tickets/{ticket}/reply', [EverbranchMobileController::class, 'replySupportTicket'])->middleware(['abilities:mobile:write', 'throttle:60,1'])->whereNumber('ticket')->name('workspace.support.reply');
                Route::post('/bud/questions', [EverbranchMobileController::class, 'askBud'])->middleware(['abilities:mobile:write', 'throttle:30,1'])->name('workspace.bud.questions.store');
                Route::get('/search', [EverbranchMobileController::class, 'search'])->middleware('abilities:mobile:read')->name('workspace.search');
                Route::post('/search/navigation', [EverbranchMobileController::class, 'navigateSearch'])->middleware('abilities:mobile:read')->name('workspace.search.navigate');
                Route::get('/customers', [EverbranchMobileController::class, 'customers'])->middleware('abilities:mobile:read')->name('workspace.customers');
                Route::post('/customers', [EverbranchMobileController::class, 'storeCustomer'])->middleware(['abilities:mobile:write', 'throttle:30,1'])->name('workspace.customers.store');
                Route::get('/customers/{customer}', [EverbranchMobileController::class, 'customer'])->middleware('abilities:mobile:read')->whereNumber('customer')->name('workspace.customers.show');
                Route::patch('/customers/{customer}', [EverbranchMobileController::class, 'updateCustomer'])->middleware(['abilities:mobile:write', 'throttle:30,1'])->whereNumber('customer')->name('workspace.customers.update');
                Route::delete('/customers/{customer}', [EverbranchMobileController::class, 'destroyCustomer'])->middleware(['abilities:mobile:write', 'throttle:20,1'])->whereNumber('customer')->name('workspace.customers.destroy');
                Route::get('/work', [EverbranchMobileController::class, 'work'])->middleware('abilities:mobile:read')->name('workspace.work');
                Route::get('/work/{kind}/{resource}', [EverbranchMobileController::class, 'workDetail'])->middleware('abilities:mobile:read')->whereIn('kind', ['orders', 'jobs', 'clients'])->whereNumber('resource')->name('workspace.work.show');
                Route::get('/field-service', [EverbranchMobileFieldServiceController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.field-service.index');
                Route::get('/field-service/invoices', [EverbranchMobileInvoiceController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.field-service.invoices.index');
                Route::post('/field-service/invoices/preview', \App\Http\Controllers\Mobile\EverbranchMobileInvoicePreviewController::class)
                    ->middleware(['module:field_service', 'abilities:mobile:write', 'throttle:20,1'])->name('workspace.field-service.invoices.preview');
                Route::get('/field-service/address-suggestions', [EverbranchMobileInvoiceController::class, 'addressSuggestions'])->middleware(['abilities:mobile:read', 'throttle:30,1,field-address:'])->name('workspace.field-service.address-suggestions');
                Route::get('/class-scheduling', [EverbranchMobileClassSchedulingController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.class-scheduling.index');
                Route::get('/class-scheduling/classes/{scheduledClass}', [EverbranchMobileClassSchedulingController::class, 'show'])->middleware('abilities:mobile:read')->whereNumber('scheduledClass')->name('workspace.class-scheduling.show');
                Route::post('/class-scheduling/enrollments/{enrollment}/reminders', [EverbranchMobileClassSchedulingController::class, 'storeReminder'])->middleware(['abilities:mobile:write', 'throttle:30,1'])->whereNumber('enrollment')->name('workspace.class-scheduling.reminders.store');
                Route::prefix('ai-assistant')->name('workspace.ai-assistant.')->group(function (): void {
                    Route::get('/commitments', [\App\Http\Controllers\AiCommitmentController::class, 'index'])->middleware('abilities:mobile:read')->name('commitments.index');
                    Route::get('/commitments/sources', [\App\Http\Controllers\AiCommitmentController::class, 'sources'])->middleware('abilities:mobile:read')->name('commitments.sources');
                    Route::post('/commitments', [\App\Http\Controllers\AiCommitmentController::class, 'propose'])->middleware(['abilities:mobile:write', 'throttle:20,1,ai-commitments:'])->name('commitments.propose');
                    Route::post('/phone/practice', [\App\Http\Controllers\AiPhonePracticeController::class, 'run'])->middleware(['abilities:mobile:read', 'throttle:10,1,ai-phone-practice:'])->name('phone.practice');
                    Route::get('/attention', [\App\Http\Controllers\AiAttentionController::class, 'index'])->middleware('abilities:mobile:read')->name('attention.index');
                    Route::post('/attention/{item}', [\App\Http\Controllers\AiAttentionController::class, 'update'])->whereNumber('item')->middleware(['abilities:mobile:write', 'throttle:30,1,ai-attention:'])->name('attention.update');
                    Route::get('/', [AiAssistantController::class, 'session'])->middleware('abilities:mobile:read')->name('session');
                    Route::post('/reports', [\App\Http\Controllers\AiReportController::class, 'store'])->middleware(['abilities:mobile:write', 'throttle:5,1,ai-reports:'])->name('reports.store');
                    Route::get('/reports/{report}', [\App\Http\Controllers\AiReportController::class, 'show'])->middleware('abilities:mobile:read')->whereUuid('report')->name('reports.show');
                    Route::post('/conversations', [AiAssistantController::class, 'start'])->middleware(['abilities:mobile:write', 'throttle:20,1,ai-start:'])->name('start');
                    Route::delete('/conversations/{conversation}', [AiAssistantController::class, 'deleteConversation'])->middleware('abilities:mobile:write')->whereNumber('conversation')->name('delete');
                    Route::post('/actions', [AiAssistantController::class, 'propose'])->middleware('abilities:mobile:write')->name('propose');
                    Route::post('/conversations/{conversation}/messages', [AiAssistantController::class, 'ask'])->middleware(['abilities:mobile:write', 'throttle:20,1,ai-ask:'])->whereNumber('conversation')->name('ask');
                    Route::post('/memories', [AiAssistantController::class, 'memory'])->middleware('abilities:mobile:write')->name('memory');
                    Route::delete('/memories/{memory}', [AiAssistantController::class, 'forget'])->middleware('abilities:mobile:write')->whereNumber('memory')->name('forget');
                    Route::post('/actions/{action}/decision', [AiAssistantController::class, 'decide'])->middleware('abilities:mobile:write')->whereNumber('action')->name('decide');
                    Route::post('/actions/{action}/undo', [AiAssistantController::class, 'undo'])->middleware('abilities:mobile:write')->whereNumber('action')->name('undo');
                });
                Route::post('/field-service/web/push/status', [\App\Http\Controllers\Mobile\FieldWebController::class, 'pushStatus'])->middleware('abilities:mobile:read');
                Route::put('/field-service/web/push', [\App\Http\Controllers\Mobile\FieldWebController::class, 'setPush'])->middleware(['abilities:mobile:write', 'throttle:12,1,field-web-push:']);
                Route::delete('/field-service/web/push', [\App\Http\Controllers\Mobile\FieldWebController::class, 'disablePush'])->middleware('abilities:mobile:write');
                Route::post('/field-service/web/push/test', [\App\Http\Controllers\Mobile\FieldWebController::class, 'testPush'])->middleware(['abilities:mobile:write', 'throttle:3,1,field-web-test:']);
                Route::post('/field-service/web/photo-links', [\App\Http\Controllers\Mobile\FieldWebController::class, 'linkPhoto'])->middleware('abilities:mobile:write');
                Route::get('/field-service/web/job-order', [\App\Http\Controllers\Mobile\FieldWebController::class, 'order'])->middleware('abilities:mobile:read');
                Route::get('/field-service/web/materials', [\App\Http\Controllers\Mobile\FieldWebController::class, 'materials'])->middleware('abilities:mobile:read');
                Route::put('/field-service/web/job-order', [\App\Http\Controllers\Mobile\FieldWebController::class, 'saveOrder'])->middleware('abilities:mobile:write');
                Route::post('/field-service/web/assistant', [\App\Http\Controllers\Mobile\FieldWebController::class, 'assistant'])->middleware(['abilities:mobile:write', 'throttle:10,1,field-crew-assistant:']);
                Route::post('/field-service/web/invoice-draft-assistant', [\App\Http\Controllers\Mobile\FieldWebController::class, 'invoiceDraftAssistant'])->middleware(['abilities:mobile:write', 'throttle:10,1,field-invoice-draft:']);
                Route::post('/field-service/web/assistant/live', [\App\Http\Controllers\Mobile\FieldWebController::class, 'liveAssistant'])->middleware(['abilities:mobile:write', 'throttle:10,1,field-crew-live:']);
                Route::post('/field-service/web/assistant/live-invoice-draft', [\App\Http\Controllers\Mobile\FieldWebController::class, 'liveInvoiceDraftAssistant'])->middleware(['abilities:mobile:write', 'throttle:10,1,field-invoice-live:']);
                Route::post('/field-service/web/assistant/live/close', [\App\Http\Controllers\Mobile\FieldWebController::class, 'closeLiveAssistant'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-crew-live-close:']);
                Route::get('/field-service/my-day', [EverbranchMobileFieldServiceController::class, 'myDay'])->middleware('abilities:mobile:read')->name('workspace.field-service.my-day');
                Route::get('/field-service/tasks', [EverbranchMobileFieldServiceController::class, 'tasks'])->middleware('abilities:mobile:read')->name('workspace.field-service.tasks.index');
                Route::get('/field-service/clock/current', [EverbranchMobileTimeClockController::class, 'current'])->middleware('abilities:mobile:read')->name('workspace.field-service.clock.current');
                Route::get('/field-service/clock/history', [EverbranchMobileTimeClockController::class, 'history'])->middleware('abilities:mobile:read')->name('workspace.field-service.clock.history');
                Route::post('/field-service/clock/start', [EverbranchMobileTimeClockController::class, 'start'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-clock:'])->name('workspace.field-service.clock.start');
                Route::post('/field-service/clock/pause', [EverbranchMobileTimeClockController::class, 'pause'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-clock:'])->name('workspace.field-service.clock.pause');
                Route::post('/field-service/clock/resume', [EverbranchMobileTimeClockController::class, 'resume'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-clock:'])->name('workspace.field-service.clock.resume');
                Route::post('/field-service/clock/stop', [EverbranchMobileTimeClockController::class, 'stop'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-clock:'])->name('workspace.field-service.clock.stop');
                Route::get('/field-service/shifts', [EverbranchMobileWorkforceController::class, 'shifts'])->middleware('abilities:mobile:read')->name('workspace.field-service.shifts.index');
                Route::get('/field-service/time-clock-hours', [EverbranchMobileTimeHoursController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.field-service.time-clock-hours.index');
                Route::get('/field-service/dispatch', [EverbranchMobileDispatchController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.field-service.dispatch.index');
                Route::post('/field-service/dispatch/status', [EverbranchMobileDispatchController::class, 'updateStatus'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-dispatch-status:'])->name('workspace.field-service.dispatch.status');
                Route::post('/field-service/voice/transcriptions', [EverbranchMobileVoiceController::class, 'store'])->middleware(['abilities:mobile:write', 'throttle:20,1,field-voice:'])->name('workspace.field-service.voice.transcriptions.store');
                Route::patch('/field-service/time-clock-hours/{source}/{entry}', [EverbranchMobileTimeHoursController::class, 'update'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-hours-edit:'])->whereIn('source', ['timer', 'manual'])->whereNumber('entry')->name('workspace.field-service.time-clock-hours.update');
                Route::post('/field-service/timecard-change-requests', [EverbranchMobileWorkforceController::class, 'requestCorrection'])->middleware(['abilities:mobile:write', 'throttle:20,1,field-hours-correction:'])->name('workspace.field-service.timecard-change-requests.store');
                Route::get('/field-service/location-policy', [EverbranchMobileWorkforceController::class, 'locationPolicy'])->middleware('abilities:mobile:read')->name('workspace.field-service.location-policy.show');
                Route::post('/field-service/location-policy/accept', [EverbranchMobileWorkforceController::class, 'acceptLocationPolicy'])->middleware(['abilities:mobile:write', 'throttle:10,1,field-location-consent:'])->name('workspace.field-service.location-policy.accept');
                Route::post('/field-service/location-points', [EverbranchMobileWorkforceController::class, 'storeLocation'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-location-points:'])->name('workspace.field-service.location-points.store');
                Route::get('/field-service/crew-map', [EverbranchMobileWorkforceController::class, 'crewMap'])->middleware(['abilities:mobile:read', 'throttle:120,1,field-map:'])->name('workspace.field-service.crew-map.index');
                Route::get('/field-service/channels', [EverbranchMobileTeamController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.field-service.channels.index');
                Route::get('/field-service/work-candidates', [EverbranchMobileWorkCandidateController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.field-service.work-candidates.index');
                Route::post('/field-service/work-candidates/{candidate}/review', [EverbranchMobileWorkCandidateController::class, 'review'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-candidate:'])->whereNumber('candidate')->name('workspace.field-service.work-candidates.review');
                Route::get('/field-service/job-drafts', [EverbranchMobileWorkCandidateController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.field-service.job-drafts.index');
                Route::get('/field-service/job-drafts/{draft}', [EverbranchMobileWorkCandidateController::class, 'show'])->middleware('abilities:mobile:read')->whereNumber('draft')->name('workspace.field-service.job-drafts.show');
                Route::patch('/field-service/job-drafts/{draft}', [EverbranchMobileWorkCandidateController::class, 'update'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-draft:'])->whereNumber('draft')->name('workspace.field-service.job-drafts.update');
                Route::post('/field-service/job-drafts/{draft}/publish', [EverbranchMobileWorkCandidateController::class, 'publish'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-draft:'])->whereNumber('draft')->name('workspace.field-service.job-drafts.publish');
                Route::post('/field-service/job-drafts/{draft}/link', [EverbranchMobileWorkCandidateController::class, 'link'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-draft:'])->whereNumber('draft')->name('workspace.field-service.job-drafts.link');
                Route::delete('/field-service/job-drafts/{draft}', [EverbranchMobileWorkCandidateController::class, 'destroy'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-draft:'])->whereNumber('draft')->name('workspace.field-service.job-drafts.archive');
                Route::post('/field-service/job-drafts/{draft}/restore', [EverbranchMobileWorkCandidateController::class, 'restore'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-draft:'])->whereNumber('draft')->name('workspace.field-service.job-drafts.restore');
                // Ordinary app reads and chunks must not spend the per-file upload budgets.
                Route::post('/field-service/uploads/initialize', [EverbranchMobileAssetUploadController::class, 'initialize'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-upload-initialize:'])->name('workspace.field-service.uploads.initialize');
                Route::put('/field-service/uploads/{uploadId}/chunks/{index}', [EverbranchMobileAssetUploadController::class, 'chunk'])->withoutMiddleware('throttle:120,1')->middleware(['abilities:mobile:write', 'throttle:600,1,field-upload-chunk:'])->whereNumber('uploadId')->whereNumber('index')->name('workspace.field-service.uploads.chunks.store');
                Route::delete('/field-service/uploads/{uploadId}', [EverbranchMobileAssetUploadController::class, 'cancel'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-upload-cancel:'])->whereNumber('uploadId')->name('workspace.field-service.uploads.cancel');
                Route::post('/field-service/uploads/complete', [EverbranchMobileAssetUploadController::class, 'complete'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-upload-complete:'])->name('workspace.field-service.uploads.complete');
                Route::post('/field-service/channels/job', [EverbranchMobileTeamController::class, 'createJobChannel'])->middleware('abilities:mobile:write')->name('workspace.field-service.channels.job');
                Route::post('/field-service/channels/direct', [EverbranchMobileTeamController::class, 'createDirectChannel'])->middleware('abilities:mobile:write')->name('workspace.field-service.channels.direct');
                Route::post('/field-service/channels/group', [EverbranchMobileTeamController::class, 'createGroupChannel'])->middleware(['abilities:mobile:write', 'throttle:20,1,field-message-group:'])->name('workspace.field-service.channels.group');
                Route::get('/field-service/channels/{channel}', [EverbranchMobileTeamController::class, 'show'])->middleware('abilities:mobile:read')->whereNumber('channel')->name('workspace.field-service.channels.show');
                // Polls, previews and individual chunks must not count as file starts or message sends.
                Route::post('/field-service/channels/{channel}/messages', [EverbranchMobileTeamController::class, 'store'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-message-send:'])->whereNumber('channel')->name('workspace.field-service.channels.messages.store');
                Route::post('/field-service/channels/{channel}/attachments/initialize', [\App\Http\Controllers\Mobile\EverbranchMobileTeamAttachmentController::class, 'initialize'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-message-start:'])->whereNumber('channel');
                Route::post('/field-service/channels/{channel}/attachments/{attachment}/chunks', [\App\Http\Controllers\Mobile\EverbranchMobileTeamAttachmentController::class, 'chunk'])->withoutMiddleware('throttle:120,1')->middleware(['abilities:mobile:write', 'throttle:600,1,field-message-chunk:'])->whereNumber(['channel', 'attachment']);
                Route::post('/field-service/channels/{channel}/attachments/{attachment}/complete', [\App\Http\Controllers\Mobile\EverbranchMobileTeamAttachmentController::class, 'complete'])->middleware('abilities:mobile:write')->whereNumber(['channel', 'attachment']);
                Route::delete('/field-service/channels/{channel}/attachments/{attachment}', [\App\Http\Controllers\Mobile\EverbranchMobileTeamAttachmentController::class, 'cancel'])->middleware('abilities:mobile:write')->whereNumber(['channel', 'attachment']);
                Route::get('/field-service/channels/{channel}/attachments/{attachment}', [\App\Http\Controllers\Mobile\EverbranchMobileTeamAttachmentController::class, 'download'])->withoutMiddleware('throttle:120,1')->middleware(['abilities:mobile:read', 'throttle:120,1,field-media-read:'])->whereNumber(['channel', 'attachment']);
                Route::post('/field-service/channels/{channel}/unread', [EverbranchMobileTeamController::class, 'markUnread'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-message-unread:'])->whereNumber('channel')->name('workspace.field-service.channels.unread');
                Route::post('/field-service/jobs', [EverbranchMobileFieldServiceController::class, 'storeJob'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-job-create:'])->name('workspace.field-service.jobs.store');
                Route::patch('/field-service/invoices/{invoice}/job', [EverbranchMobileInvoiceController::class, 'attach'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-invoice-link:'])->whereNumber('invoice')->name('workspace.field-service.invoices.attach');
                Route::get('/field-service/team', [EverbranchMobileFieldServiceController::class, 'team'])->middleware('abilities:mobile:read')->name('workspace.field-service.team');
                Route::get('/field-service/recycle-bin', [EverbranchMobileFieldServiceController::class, 'recycleBin'])->middleware('abilities:mobile:read')->name('workspace.field-service.recycle-bin');
                Route::post('/field-service/jobs/{job}/restore', [EverbranchMobileFieldServiceController::class, 'restoreJob'])->middleware('abilities:mobile:write')->whereNumber('job')->name('workspace.field-service.jobs.restore');
                Route::get('/employees', [EverbranchMobileEmployeeController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.employees.index');
                Route::post('/employees/invitations', [EverbranchMobileEmployeeController::class, 'invite'])->middleware(['abilities:mobile:write', 'throttle:20,1'])->name('workspace.employees.invitations.store');
                Route::post('/employees/invitations/{invitation}/resend', [EverbranchMobileEmployeeController::class, 'resend'])->middleware(['abilities:mobile:write', 'throttle:20,1'])->whereNumber('invitation')->name('workspace.employees.invitations.resend');
                Route::delete('/employees/invitations/{invitation}', [EverbranchMobileEmployeeController::class, 'revoke'])->middleware('abilities:mobile:write')->whereNumber('invitation')->name('workspace.employees.invitations.revoke');
                Route::patch('/employees/{employee}', [EverbranchMobileEmployeeController::class, 'update'])->middleware('abilities:mobile:write')->whereNumber('employee')->name('workspace.employees.update');
                Route::get('/field-service/preferences', [EverbranchMobileFieldServiceController::class, 'preferences'])->middleware('abilities:mobile:read')->name('workspace.field-service.preferences');
                Route::patch('/field-service/preferences', [EverbranchMobileFieldServiceController::class, 'updatePreferences'])->middleware('abilities:mobile:write')->name('workspace.field-service.preferences.update');
                Route::get('/field-service/jobs/{job}', [EverbranchMobileFieldServiceController::class, 'show'])->middleware('abilities:mobile:read')->whereNumber('job')->name('workspace.field-service.jobs.show');
                Route::get('/field-service/jobs/{job}/hours', [EverbranchMobileTimeHoursController::class, 'job'])->middleware('abilities:mobile:read')->whereNumber('job')->name('workspace.field-service.jobs.hours');
                Route::patch('/field-service/jobs/{job}', [EverbranchMobileFieldServiceController::class, 'updateJob'])->middleware('abilities:mobile:write')->whereNumber('job')->name('workspace.field-service.jobs.update');
                Route::delete('/field-service/jobs/{job}', [EverbranchMobileFieldServiceController::class, 'archiveJob'])->middleware('abilities:mobile:write')->whereNumber('job')->name('workspace.field-service.jobs.archive');
                Route::post('/field-service/jobs/{job}/transitions', [EverbranchMobileFieldServiceController::class, 'transitionJob'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-job-status:'])->whereNumber('job')->name('workspace.field-service.jobs.transitions');
                Route::post('/field-service/jobs/{job}/comments', [EverbranchMobileFieldServiceController::class, 'comment'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-job-comment:'])->whereNumber('job')->name('workspace.field-service.jobs.comments');
                Route::delete('/field-service/jobs/{job}/comments/{note}', [EverbranchMobileFieldServiceController::class, 'destroyComment'])->middleware('abilities:mobile:write')->whereNumber('job')->whereNumber('note')->name('workspace.field-service.jobs.comments.destroy');
                // Mobile delivers large photo walk-throughs serially, one
                // compressed photo at a time. Allow a 400-photo job plus
                // transient retries without rate-limiting a valid upload.
                Route::post('/field-service/jobs/{job}/photos', [EverbranchMobileFieldServiceController::class, 'uploadPhotos'])->withoutMiddleware('throttle:120,1')->middleware(['abilities:mobile:write', 'throttle:600,1,field-job-photo:'])->whereNumber('job')->name('workspace.field-service.jobs.photos');
                Route::post('/field-service/jobs/{job}/photos/payload', [EverbranchMobileFieldServiceController::class, 'uploadPhotoPayload'])->withoutMiddleware('throttle:120,1')->middleware(['abilities:mobile:write', 'throttle:600,1,field-job-photo:'])->whereNumber('job')->name('workspace.field-service.jobs.photos.payload');
                Route::post('/field-service/jobs/{job}/files', [EverbranchMobileFieldServiceController::class, 'uploadFiles'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-file:'])->whereNumber('job')->name('workspace.field-service.jobs.files');
                Route::post('/field-service/jobs/{job}/files/payload', [EverbranchMobileFieldServiceController::class, 'uploadFilePayload'])->middleware(['abilities:mobile:write', 'throttle:12,1,field-file-payload:'])->whereNumber('job')->name('workspace.field-service.jobs.files.payload');
                Route::post('/field-service/jobs/{job}/plans', [EverbranchMobileFieldServiceController::class, 'uploadPlans'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-plan:'])->whereNumber('job')->name('workspace.field-service.jobs.plans');
                Route::post('/field-service/jobs/{job}/tasks', [EverbranchMobileFieldServiceController::class, 'storeTask'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-task:'])->whereNumber('job')->name('workspace.field-service.jobs.tasks');
                Route::patch('/field-service/jobs/{job}/tasks/{task}', [EverbranchMobileFieldServiceController::class, 'updateTask'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-task:'])->whereNumber('job')->whereNumber('task')->name('workspace.field-service.jobs.tasks.update');
                Route::post('/field-service/jobs/{job}/tasks/{task}/photos', [EverbranchMobileFieldServiceController::class, 'uploadTaskPhotos'])->withoutMiddleware('throttle:120,1')->middleware(['abilities:mobile:write', 'throttle:600,1,field-job-photo:'])->whereNumber('job')->whereNumber('task')->name('workspace.field-service.jobs.tasks.photos');
                Route::post('/field-service/jobs/{job}/tasks/{task}/photos/payload', [EverbranchMobileFieldServiceController::class, 'uploadTaskPhotoPayload'])->withoutMiddleware('throttle:120,1')->middleware(['abilities:mobile:write', 'throttle:600,1,field-job-photo:'])->whereNumber('job')->whereNumber('task')->name('workspace.field-service.jobs.tasks.photos.payload');
                Route::post('/field-service/jobs/{job}/tasks/{task}/handoff', [EverbranchMobileFieldServiceController::class, 'handoffTask'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-task:'])->whereNumber('job')->whereNumber('task')->name('workspace.field-service.jobs.tasks.handoff');
                Route::post('/field-service/jobs/{job}/tasks/{task}/send-to-office', [EverbranchMobileFieldServiceController::class, 'sendTaskToOffice'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-task:'])->whereNumber('job')->whereNumber('task')->name('workspace.field-service.jobs.tasks.send-to-office');
                Route::post('/field-service/jobs/{job}/materials/requests', [EverbranchMobileFieldServiceController::class, 'storeMaterialRequest'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-material-request:'])->whereNumber('job')->name('workspace.field-service.jobs.materials.requests.store');
                Route::post('/field-service/jobs/{job}/materials/{material}/comments', [EverbranchMobileMaterialEvidenceController::class, 'storeComment'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-material-comment:'])->whereNumber(['job', 'material'])->name('workspace.field-service.jobs.materials.comments.store');
                Route::post('/field-service/jobs/{job}/materials/{material}/photos', [EverbranchMobileMaterialEvidenceController::class, 'storePhotos'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-material-photo:'])->whereNumber(['job', 'material'])->name('workspace.field-service.jobs.materials.photos.store');
                Route::post('/field-service/jobs/{job}/materials/{material}/photos/payload', [EverbranchMobileMaterialEvidenceController::class, 'storePhotoPayload'])->middleware(['abilities:mobile:write', 'throttle:30,1,field-material-photo:'])->whereNumber(['job', 'material'])->name('workspace.field-service.jobs.materials.photos.payload');
                Route::patch('/field-service/jobs/{job}/materials/{material}', [EverbranchMobileFieldServiceController::class, 'updateMaterial'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-material-edit:'])->whereNumber('job')->whereNumber('material')->name('workspace.field-service.jobs.materials.update');
                Route::delete('/field-service/jobs/{job}/materials/{material}', [EverbranchMobileFieldServiceController::class, 'destroyMaterial'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-material-edit:'])->whereNumber('job')->whereNumber('material')->name('workspace.field-service.jobs.materials.destroy');
                Route::get('/field-service/assets/{asset}', [EverbranchMobileFieldServiceController::class, 'downloadAsset'])->withoutMiddleware('throttle:120,1')->middleware(['abilities:mobile:read', 'throttle:120,1,field-media-read:'])->whereNumber('asset')->name('workspace.field-service.assets.show');
                Route::get('/field-service/assets/{asset}/preview-url', [EverbranchMobileFieldServiceController::class, 'previewAssetUrl'])->middleware('abilities:mobile:read')->whereNumber('asset')->name('workspace.field-service.assets.preview-url');
                Route::post('/field-service/jobs/{job}/assets/bulk-delete', [EverbranchMobileFieldServiceController::class, 'destroyJobAssets'])->middleware(['abilities:mobile:write', 'throttle:60,1,field-asset-remove:'])->whereNumber('job')->name('workspace.field-service.jobs.assets.bulk-destroy');
                Route::delete('/field-service/jobs/{job}/assets/{asset}', [EverbranchMobileFieldServiceController::class, 'destroyJobAsset'])->middleware('abilities:mobile:write')->whereNumber('job')->whereNumber('asset')->name('workspace.field-service.jobs.assets.destroy');
                Route::get('/field-service/notifications', [EverbranchMobileFieldServiceController::class, 'notifications'])->middleware('abilities:mobile:read')->name('workspace.field-service.notifications.index');
                Route::post('/field-service/notifications/read-all', [EverbranchMobileFieldServiceController::class, 'readAllNotifications'])->middleware('abilities:mobile:write')->name('workspace.field-service.notifications.read-all');
                Route::post('/field-service/notifications/{notification}/read', [EverbranchMobileFieldServiceController::class, 'readNotification'])->middleware('abilities:mobile:write')->whereNumber('notification')->name('workspace.field-service.notifications.read');
                Route::get('/estimator', [EverbranchMobileEstimatorController::class, 'index'])->middleware('abilities:mobile:read')->name('workspace.estimator.index');
                Route::post('/estimator/drafts', [EverbranchMobileEstimatorController::class, 'store'])->middleware('abilities:mobile:write')->name('workspace.estimator.drafts.store');
                Route::get('/estimator/drafts/{estimate}', [EverbranchMobileEstimatorController::class, 'show'])->middleware('abilities:mobile:read')->whereNumber('estimate')->name('workspace.estimator.drafts.show');
                Route::patch('/estimator/drafts/{estimate}', [EverbranchMobileEstimatorController::class, 'update'])->middleware('abilities:mobile:write')->whereNumber('estimate')->name('workspace.estimator.drafts.update');
                Route::post('/estimator/drafts/{estimate}/duplicate', [EverbranchMobileEstimatorController::class, 'duplicate'])->middleware('abilities:mobile:write')->whereNumber('estimate')->name('workspace.estimator.drafts.duplicate');
                Route::post('/estimator/candidates/{candidate}/approve', [EverbranchMobileEstimatorController::class, 'approveCandidate'])->middleware('abilities:mobile:write')->whereNumber('candidate')->name('workspace.estimator.candidates.approve');
                Route::get('/messaging/conversations', [EverbranchMobileController::class, 'conversations'])->middleware('abilities:mobile:read')->name('workspace.messaging.conversations');
                Route::get('/messaging/conversations/{conversation}', [EverbranchMobileController::class, 'conversation'])->middleware('abilities:mobile:read')->whereNumber('conversation')->name('workspace.messaging.conversations.show');
                Route::get('/messaging/customers', [EverbranchMobileController::class, 'messageCustomers'])->middleware('abilities:mobile:read')->name('workspace.messaging.customers');
                Route::post('/messaging/conversations', [EverbranchMobileController::class, 'composeMessage'])->middleware(['abilities:mobile:write', 'throttle:30,1'])->name('workspace.messaging.compose');
                Route::post('/messaging/conversations/{conversation}/reply', [EverbranchMobileController::class, 'replyMessage'])->middleware(['abilities:mobile:write', 'throttle:60,1'])->whereNumber('conversation')->name('workspace.messaging.reply');
                Route::patch('/messaging/conversations/{conversation}', [EverbranchMobileController::class, 'conversationAction'])->middleware(['abilities:mobile:write', 'throttle:60,1'])->whereNumber('conversation')->name('workspace.messaging.action');
                Route::get('/modules/{moduleKey}', [EverbranchMobileController::class, 'moduleScreen'])
                    ->middleware('abilities:mobile:read')
                    ->name('workspace.modules.show');
                Route::post('/modules/{moduleKey}/actions/{actionKey}', [EverbranchMobileController::class, 'moduleAction'])
                    ->middleware(['abilities:mobile:write', 'throttle:30,1,mobile-module-action:'])
                    ->name('workspace.modules.action');
                Route::get('/branches/{moduleKey}', [EverbranchMobileController::class, 'moduleScreen'])
                    ->middleware('abilities:mobile:read')
                    ->name('workspace.branches.show');
                Route::post('/branches/{moduleKey}/actions/{actionKey}', [EverbranchMobileController::class, 'moduleAction'])
                    ->middleware(['abilities:mobile:write', 'throttle:30,1,mobile-module-action:'])
                    ->name('workspace.branches.action');
                Route::get('/branches', [EverbranchMobileController::class, 'branches'])->middleware('abilities:mobile:read')->name('workspace.branches');
                Route::post('/branches/{moduleKey}/request', [EverbranchMobileController::class, 'requestBranch'])
                    ->middleware(['abilities:mobile:write', 'throttle:20,1'])
                    ->name('workspace.branches.request');
                Route::post('/branches/{moduleKey}/billing-handoff', [EverbranchMobileController::class, 'billingHandoff'])
                    ->middleware(['abilities:mobile:write', 'throttle:10,1'])
                    ->name('workspace.branches.billing');
            });
    });
});

Route::post('/trajectory/webhooks/plaid', [\App\Http\Controllers\Trajectory\WebhookController::class, 'plaid'])->middleware('throttle:120,1');
Route::post('/trajectory/webhooks/sms', [\App\Http\Controllers\Trajectory\WebhookController::class, 'sms'])->middleware('throttle:60,1');

// Pinned public content and inquiry endpoints; no client-selected tenant or site.
Route::get('/connected-website/carolina-barrel/content', [\App\Http\Controllers\ConnectedWebsiteController::class, 'content']);
Route::post('/connected-website/carolina-barrel/inquiries', [\App\Http\Controllers\ConnectedWebsiteController::class, 'inquire'])->middleware('throttle:20,1');

// Public renderer uses a server-only HMAC bridge; families never get tenant membership.
\Illuminate\Support\Facades\Route::match(['get', 'post'], '/soccer/portal/{action}', [\App\Http\Controllers\Soccer\SoccerPortalController::class, 'handle'])->middleware([\App\Http\Middleware\Soccer\VerifySoccerBridge::class, 'throttle:600,1']);
\Illuminate\Support\Facades\Route::get('/soccer/content', fn (\Illuminate\Http\Request $r) => response()->json(app(\App\Services\Soccer\SoccerWebsiteService::class)->publicContent($r->query('preview')))->header('Cache-Control', 'private, no-store'));
\Illuminate\Support\Facades\Route::post('/soccer/stripe', [\App\Http\Controllers\Soccer\SoccerWebhookController::class, 'stripe']);
\Illuminate\Support\Facades\Route::post('/soccer/paypal', \App\Http\Controllers\Soccer\SoccerPayPalWebhookController::class)->middleware('throttle:600,1');
\Illuminate\Support\Facades\Route::post('/soccer/sms', [\App\Http\Controllers\Soccer\SoccerWebhookController::class, 'sms']);

\Illuminate\Support\Facades\Route::get('/soccer/release-data/{id}', function (\Illuminate\Http\Request $r, string $id) {
    $t = \App\Models\Tenant::where('slug', config('soccer.tenant_slug'))->firstOrFail();
    $u = \App\Models\User::findOrFail($r->query('actor'));
    abort_unless(app(\App\Services\Soccer\SoccerAccess::class)->admin($t, $u), 403);
    $store = app(\App\Services\Soccer\SoccerStore::class);
    $release = $store->row('releases', $t->id, $id);
    $player = $release->player_id ? $store->row('players', $t->id, $release->player_id) : null;

    return response()->json(['playerName' => $player?->name ?? ($store->decrypt($release->answers)['child1Name'] ?? 'Player'), 'answers' => $store->decrypt($release->answers), 'season_key' => $release->season_key, 'signed_at' => $release->signed_at])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
})->middleware('signed:relative')->name('soccer.release-data');

require __DIR__.'/team-mobile.php';

Route::match(['get', 'post'], '/watershed/portal/{action}', [\App\Http\Controllers\Watershed\WatershedPortalController::class, 'handle'])->middleware([\App\Http\Middleware\Watershed\VerifyWatershedBridge::class, 'throttle:120,1']);

Route::get('/watershed/release-data/{id}', function (\Illuminate\Http\Request $r, string $id) {
    abort_unless(config('watershed.enabled'), 404);
    $tenant = \App\Models\Tenant::where('slug', config('watershed.tenant_slug'))->firstOrFail();
    $actor = \App\Models\User::findOrFail($r->query('actor'));
    $access = app(\App\Services\Soccer\SoccerAccess::class);
    abort_unless($actor->hasVerifiedEmail() && in_array(strtolower($actor->email), config('watershed.leaders'), true) && $access->enabled($tenant) && $access->admin($tenant, $actor), 403);

    return app(\App\Services\Watershed\WatershedReleaseExport::class)->response(app(\App\Services\Watershed\WatershedStore::class)->row('releases', $tenant->id, $id));
})->middleware(['signed:relative', 'throttle:60,1'])->name('watershed.release-data');
