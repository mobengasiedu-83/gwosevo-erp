<?php

use App\Http\Controllers\Admin\AdministrationController;
use App\Http\Controllers\Admin\ReferenceTransferController;
use App\Http\Controllers\AdvertisingController;
use App\Http\Controllers\AnalyticsReportsController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttributionController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\CalendarSyncController;
use App\Http\Controllers\Commercial\CommercialController;
use App\Http\Controllers\ConnectorReportingController;
use App\Http\Controllers\ContactCentreController;
use App\Http\Controllers\CRM\LeadAssignmentRulesController;
use App\Http\Controllers\CRM\LeadNotificationController;
use App\Http\Controllers\CrmWorkspaceController;
use App\Http\Controllers\CustomerExperienceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DigitalAnalyticsController;
use App\Http\Controllers\ExecutiveIntelligenceController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GroupOverviewController;
use App\Http\Controllers\HrController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\KnowledgeController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MarketingInsightsController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\ProcurementController;
use App\Http\Controllers\ProjectsController;
use App\Http\Controllers\ProjectWorkspaceController;
use App\Http\Controllers\RecruitmentController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\Sales\OpportunityController;
use App\Http\Controllers\Sales\SalesNotificationController;
use App\Http\Controllers\SearchPerformanceController;
use App\Http\Controllers\SecurityCentreController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\SocialMediaController;
use App\Http\Controllers\Support\TicketController;
use App\Http\Controllers\UserManualController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\AdministrationAccess;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));
Route::get('/legal/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/legal/terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/support/submit/{organization:code}', [TicketController::class, 'portalForm'])->name('support.portal.create');
Route::post('/support/submit/{organization:code}', [TicketController::class, 'portalCreate'])->middleware('throttle:10,1')->name('support.portal.store');
Route::get('/support/portal/{token}', [TicketController::class, 'portalShow'])->where('token', '[A-Za-z0-9]{64}')->name('support.portal.show');
Route::post('/support/portal/{token}/replies', [TicketController::class, 'portalReply'])->middleware('throttle:10,1')->where('token', '[A-Za-z0-9]{64}')->name('support.portal.reply');
Route::post('/support/portal/{token}/satisfaction', [TicketController::class, 'satisfaction'])->middleware('throttle:5,1')->where('token', '[A-Za-z0-9]{64}')->name('support.portal.satisfaction');
Route::get('/support/portal/{token}/attachments/{attachment}', [TicketController::class, 'portalAttachment'])->where('token', '[A-Za-z0-9]{64}')->whereNumber('attachment')->name('support.portal.attachments.show');
Route::get('/landing/{slug}', [MarketingController::class, 'publicLanding'])->where('slug', '[A-Za-z0-9-]+')->name('marketing.landing.show');
Route::post('/landing/{slug}/leads', [MarketingController::class, 'publicLead'])->middleware('throttle:10,1')->where('slug', '[A-Za-z0-9-]+')->name('marketing.landing.leads.store');
Route::get('/careers/{slug}', [RecruitmentController::class, 'careerShow'])->where('slug', '[A-Za-z0-9-]+')->name('careers.show');
Route::post('/careers/{slug}/applications', [RecruitmentController::class, 'apply'])->middleware('throttle:5,1')->where('slug', '[A-Za-z0-9-]+')->name('careers.apply');
Route::get('/candidate-assessments/{token}', [RecruitmentController::class, 'candidateAssessmentShow'])->where('token', '[A-Za-z0-9]{64}')->name('candidate-assessments.show');
Route::post('/candidate-assessments/{token}', [RecruitmentController::class, 'candidateAssessmentSubmit'])->middleware('throttle:5,1')->where('token', '[A-Za-z0-9]{64}')->name('candidate-assessments.submit');
Route::get('/candidate-offers/{token}', [RecruitmentController::class, 'candidateOfferShow'])->where('token', '[A-Za-z0-9]{64}')->name('candidate-offers.show');
Route::post('/candidate-offers/{token}', [RecruitmentController::class, 'candidateOfferRespond'])->middleware('throttle:5,1')->where('token', '[A-Za-z0-9]{64}')->name('candidate-offers.respond');
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:6,1');
});
Route::middleware('auth')->group(function () {
    Route::match(['get', 'post'], '/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/user-manual', UserManualController::class)->name('user-manual');
    Route::get('/user-manual/images/{filename}', [UserManualController::class, 'image'])
        ->where('filename', '[A-Za-z0-9_-]+\.svg')
        ->name('user-manual.image');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::put('/workspace/dashboard-preferences', [WorkspaceController::class, 'dashboardPreferencesUpdate'])->name('workspace.dashboard.preferences');
    Route::prefix('workspace')->name('workspace.')->group(function () {
        Route::get('/tasks', [WorkspaceController::class, 'tasks'])->name('tasks.index');
        Route::post('/tasks', [WorkspaceController::class, 'taskStore'])->name('tasks.store');
        Route::put('/tasks/{task}', [WorkspaceController::class, 'taskUpdate'])->whereNumber('task')->name('tasks.update');
        Route::post('/tasks/{task}/comments', [WorkspaceController::class, 'taskComment'])->whereNumber('task')->name('tasks.comments.store');
        Route::get('/approvals', [WorkspaceController::class, 'approvals'])->name('approvals.index');
        Route::get('/calendar', [WorkspaceController::class, 'calendar'])->name('calendar.index');
        Route::post('/calendar', [WorkspaceController::class, 'calendarStore'])->name('calendar.store');
        Route::put('/calendar/{event}', [WorkspaceController::class, 'calendarUpdate'])->whereNumber('event')->name('calendar.update');
        Route::delete('/calendar/{event}', [WorkspaceController::class, 'calendarDestroy'])->whereNumber('event')->name('calendar.destroy');
        Route::post('/calendar/connect/{provider}', [CalendarSyncController::class, 'connect'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:6,1')->name('calendar.connect');
        Route::get('/calendar/callback/{provider}', [CalendarSyncController::class, 'callback'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:12,1')->name('calendar.callback');
        Route::post('/calendar/connections/{connection}/sync', [CalendarSyncController::class, 'sync'])->whereNumber('connection')->middleware('throttle:4,1')->name('calendar.sync');
        Route::delete('/calendar/connections/{connection}', [CalendarSyncController::class, 'disconnect'])->whereNumber('connection')->name('calendar.disconnect');
        Route::get('/notifications', [WorkspaceController::class, 'notifications'])->name('notifications.index');
        Route::get('/notifications/feed', [WorkspaceController::class, 'notificationFeed'])->name('notifications.feed');
        Route::post('/notifications/{notification}/read', [WorkspaceController::class, 'notificationRead'])->name('notifications.read');
        Route::delete('/notifications/{notification}', [WorkspaceController::class, 'notificationArchive'])->name('notifications.archive');
        Route::post('/notifications/preferences', [WorkspaceController::class, 'notificationPreferences'])->name('notifications.preferences');
        Route::get('/profile', [WorkspaceController::class, 'profile'])->name('profile.edit');
        Route::put('/profile', [WorkspaceController::class, 'profileUpdate'])->name('profile.update');
    });
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportsController::class, 'index'])->name('index');
        Route::get('/sections/{section}', [ReportsController::class, 'section'])->whereIn('section', ['executive', 'custom', 'scheduled', 'exports'])->name('sections');
        Route::post('/custom', [ReportsController::class, 'store'])->name('custom.store');
        Route::get('/custom/{report}', [ReportsController::class, 'run'])->whereNumber('report')->name('run');
        Route::get('/custom/{report}/export', [ReportsController::class, 'export'])->whereNumber('report')->name('export');
        Route::post('/kpis', [ReportsController::class, 'storeKpi'])->name('kpis.store');
        Route::delete('/kpis/{kpi}', [ReportsController::class, 'deleteKpi'])->whereNumber('kpi')->name('kpis.delete');
        Route::post('/schedules', [ReportsController::class, 'storeSchedule'])->name('schedules.store');
        Route::delete('/schedules/{schedule}', [ReportsController::class, 'deleteSchedule'])->whereNumber('schedule')->name('schedules.delete');
    });
    Route::get('/overview/{group}', GroupOverviewController::class)->whereIn('group', ['commercial', 'customer-experience', 'human-resources', 'operations-projects'])->name('group-overviews.show');
    Route::prefix('automation')->name('automation.')->group(function () {
        Route::get('/', [AutomationController::class, 'index'])->name('index');
        Route::post('/notifications/{notification}/read', [AutomationController::class, 'markRead'])->name('notifications.read');
        Route::post('/workflows', [AutomationController::class, 'workflowStore'])->name('workflows.store');
        Route::post('/requests', [AutomationController::class, 'requestStore'])->name('requests.store');
        Route::post('/steps/{step}/decision', [AutomationController::class, 'decide'])->whereNumber('step')->name('steps.decide');
        Route::post('/preferences', [AutomationController::class, 'preferenceSave'])->name('preferences.store');
        Route::post('/templates', [AutomationController::class, 'templateStore'])->name('templates.store');
        Route::post('/rules', [AutomationController::class, 'ruleStore'])->name('rules.store');
    });
    Route::prefix('integrations')->name('integrations.')->group(function () {
        Route::get('/', [IntegrationController::class, 'index'])->name('index');
        Route::get('/{section}', [IntegrationController::class, 'section'])
            ->whereIn('section', ['status', 'connectors', 'registry', 'api-tokens', 'health'])
            ->name('sections');
        Route::put('/connectors/{provider}/{connectionId}/status', [IntegrationController::class, 'connectionStatus'])
            ->whereIn('provider', ['google_analytics', 'google_search_console', 'hubspot', 'facebook_lead_ads', 'google_ads_lead_forms', 'whatsapp_business', 'linkedin_lead_gen', 'snapchat_lead_ads', 'marketing_platform'])
            ->whereNumber('connectionId')
            ->name('connections.status');
        Route::put('/calendar/{provider}/application', [IntegrationController::class, 'calendarAppUpdate'])->whereIn('provider', ['google', 'microsoft'])->name('calendar.application.update');
        Route::put('/sharepoint/application', [IntegrationController::class, 'microsoftGraphAppUpdate'])->name('sharepoint.application.update');
        Route::put('/google-analytics/application', [IntegrationController::class, 'googleAnalyticsAppUpdate'])->name('google-analytics.application.update');
        Route::put('/google-analytics/connection', [IntegrationController::class, 'googleAnalyticsConnectionUpdate'])->name('google-analytics.connection.update');
        Route::post('/google-analytics/connect', [IntegrationController::class, 'googleAnalyticsOAuthStart'])->middleware('throttle:6,1')->name('google-analytics.connect');
        Route::get('/google-analytics/callback', [IntegrationController::class, 'googleAnalyticsOAuthCallback'])->middleware('throttle:12,1')->name('google-analytics.callback');
        Route::post('/google-analytics/report/{connectionId}', [IntegrationController::class, 'googleAnalyticsReport'])->whereNumber('connectionId')->middleware('throttle:6,1')->name('google-analytics.report');
        Route::delete('/google-analytics/connection/{connectionId}', [IntegrationController::class, 'googleAnalyticsDisconnect'])->whereNumber('connectionId')->name('google-analytics.disconnect');
        Route::put('/google-search-console/site', [IntegrationController::class, 'googleSearchConsoleSiteStore'])->name('google-search-console.site.store');
        Route::post('/google-search-console/connect', [IntegrationController::class, 'googleSearchConsoleOAuthStart'])->middleware('throttle:6,1')->name('google-search-console.connect');
        Route::get('/google-search-console/callback', [IntegrationController::class, 'googleSearchConsoleOAuthCallback'])->middleware('throttle:12,1')->name('google-search-console.callback');
        Route::post('/google-search-console/site/{siteId}/verify', [IntegrationController::class, 'googleSearchConsoleVerify'])->whereNumber('siteId')->middleware('throttle:12,1')->name('google-search-console.verify');
        Route::delete('/google-search-console/site/{siteId}', [IntegrationController::class, 'googleSearchConsoleDisconnect'])->whereNumber('siteId')->name('google-search-console.disconnect');
        Route::put('/marketing-platforms', [IntegrationController::class, 'marketingPlatformStore'])->middleware('throttle:20,1')->name('marketing-platforms.store');
        Route::put('/marketing-platforms/{connectionId}/credentials', [IntegrationController::class, 'marketingPlatformCredentialsUpdate'])->whereNumber('connectionId')->name('marketing-platforms.credentials.update');
        Route::post('/marketing-platforms/{connectionId}/check', [IntegrationController::class, 'marketingPlatformCheck'])->whereNumber('connectionId')->middleware('throttle:12,1')->name('marketing-platforms.check');
        Route::delete('/marketing-platforms/{connectionId}', [IntegrationController::class, 'marketingPlatformDestroy'])->whereNumber('connectionId')->name('marketing-platforms.destroy');
        Route::put('/hubspot/application', [IntegrationController::class, 'hubSpotAppUpdate'])->name('hubspot.application.update');
        Route::post('/hubspot/connect', [IntegrationController::class, 'hubSpotOAuthStart'])->middleware('throttle:6,1')->name('hubspot.connect');
        Route::get('/hubspot/callback', [IntegrationController::class, 'hubSpotOAuthCallback'])->middleware('throttle:12,1')->name('hubspot.callback');
        Route::post('/hubspot/import/{connectionId}', [IntegrationController::class, 'hubSpotImport'])->whereNumber('connectionId')->middleware('throttle:6,1')->name('hubspot.import');
        Route::delete('/hubspot/connection/{connectionId}', [IntegrationController::class, 'hubSpotDisconnect'])->whereNumber('connectionId')->name('hubspot.disconnect');
        Route::post('/registry', [IntegrationController::class, 'store'])->name('registry.store');
        Route::put('/registry/{registry}/status', [IntegrationController::class, 'status'])->whereNumber('registry')->name('registry.status');
        Route::post('/health-check', [IntegrationController::class, 'health'])->middleware('throttle:6,1')->name('health');
        Route::post('/api-tokens', [IntegrationController::class, 'tokenStore'])->middleware('throttle:6,1')->name('tokens.store');
        Route::delete('/api-tokens/{token}', [IntegrationController::class, 'tokenRevoke'])->whereNumber('token')->name('tokens.revoke');
    });
    Route::prefix('security-centre')->name('security-center.')->group(function () {
        Route::get('/', [SecurityCentreController::class, 'index'])->name('index');
        Route::post('/incidents', [SecurityCentreController::class, 'incidentStore'])->middleware('throttle:10,1')->name('incidents.store');
        Route::put('/incidents/{incident}', [SecurityCentreController::class, 'incidentUpdate'])->whereNumber('incident')->name('incidents.update');
        Route::post('/backups', [SecurityCentreController::class, 'backupStore'])->middleware('throttle:10,1')->name('backups.store');
        Route::put('/backups/{backup}/restore-test', [SecurityCentreController::class, 'backupVerify'])->whereNumber('backup')->name('backups.verify');
        Route::put('/retention/{policy}', [SecurityCentreController::class, 'retentionUpdate'])->whereNumber('policy')->name('retention.update');
        Route::put('/classifications/{classification}', [SecurityCentreController::class, 'classificationUpdate'])->whereNumber('classification')->name('classifications.update');
        Route::post('/rotations', [SecurityCentreController::class, 'rotationStore'])->middleware('throttle:10,1')->name('rotations.store');
        Route::put('/recovery-plan', [SecurityCentreController::class, 'recoveryPlanSave'])->name('recovery-plan.update');
    });
    Route::prefix('knowledge')->name('knowledge.')->group(function () {
        Route::get('/', [KnowledgeController::class, 'index'])->name('index');
        Route::get('/sections/{section}', [KnowledgeController::class, 'section'])->whereIn('section', ['documents', 'ai-search', 'sources'])->name('sections');
        Route::get('/analytics', [KnowledgeController::class, 'analytics'])->name('analytics');
        Route::get('/articles/{article}', [KnowledgeController::class, 'show'])->whereNumber('article')->name('articles.show');
        Route::post('/spaces', [KnowledgeController::class, 'createSpace'])->name('spaces.store');
        Route::post('/microsoft-365', [KnowledgeController::class, 'saveSync'])->name('microsoft-365.store');
        Route::post('/microsoft-365/{connection}/sync', [KnowledgeController::class, 'syncMicrosoft'])->whereNumber('connection')->middleware('throttle:5,1')->name('microsoft-365.sync');
        Route::get('/microsoft-365/{connection}/browse', [KnowledgeController::class, 'browseMicrosoft'])->whereNumber('connection')->middleware('throttle:60,1')->name('microsoft-365.browse');
        Route::get('/microsoft-365/{connection}/download', [KnowledgeController::class, 'downloadMicrosoft'])->whereNumber('connection')->middleware('throttle:30,1')->name('microsoft-365.download');
        Route::post('/categories', [KnowledgeController::class, 'createCategory'])->name('categories.store');
        Route::post('/articles', [KnowledgeController::class, 'createArticle'])->name('articles.store');
        Route::put('/articles/{article}', [KnowledgeController::class, 'updateArticle'])->whereNumber('article')->name('articles.update');
        Route::post('/articles/{article}/documents', [KnowledgeController::class, 'upload'])->whereNumber('article')->name('articles.documents.store');
        Route::get('/documents/{document}', [KnowledgeController::class, 'download'])->whereNumber('document')->name('documents.download');
        Route::post('/articles/{article}/submit', [KnowledgeController::class, 'submit'])->whereNumber('article')->name('articles.submit');
        Route::post('/articles/{article}/review', [KnowledgeController::class, 'review'])->whereNumber('article')->name('articles.review');
        Route::post('/articles/{article}/publish', [KnowledgeController::class, 'publish'])->whereNumber('article')->name('articles.publish');
        Route::post('/articles/{article}/archive', [KnowledgeController::class, 'archive'])->whereNumber('article')->name('articles.archive');
        Route::post('/articles/{article}/feedback', [KnowledgeController::class, 'feedback'])->whereNumber('article')->name('articles.feedback');
        Route::post('/ask', [KnowledgeController::class, 'ask'])->middleware('throttle:10,1')->name('ask');
    });
    Route::prefix('procurement')->name('procurement.')->group(function () {
        Route::get('/', [ProcurementController::class, 'index'])->name('index');
        Route::get('/workspace/{section}', [ProcurementController::class, 'workspace'])->whereIn('section', ['suppliers', 'requisitions', 'approvals', 'rfqs', 'comparisons', 'purchase-orders', 'goods-receipt', 'supplier-invoices', 'inventory', 'asset-register', 'assignments', 'maintenance', 'transfers-disposal', 'reports'])->name('workspace');
        Route::post('/suppliers', [ProcurementController::class, 'supplierStore'])->name('suppliers.store');
        Route::post('/requests', [ProcurementController::class, 'requestStore'])->name('requests.store');
        Route::put('/requests/{purchaseRequest}/decision', [ProcurementController::class, 'requestDecision'])->whereNumber('purchaseRequest')->name('requests.decision');
        Route::post('/purchase-orders', [ProcurementController::class, 'orderStore'])->name('orders.store');
        Route::post('/purchase-orders/{order}/receipts', [ProcurementController::class, 'receiptStore'])->whereNumber('order')->name('receipts.store');
        Route::post('/stock/items', [ProcurementController::class, 'itemStore'])->name('items.store');
        Route::post('/stock/locations', [ProcurementController::class, 'locationStore'])->name('locations.store');
        Route::post('/stock/movements', [ProcurementController::class, 'movementStore'])->name('movements.store');
        Route::post('/assets', [ProcurementController::class, 'assetStore'])->name('assets.store');
        Route::post('/asset-categories', [ProcurementController::class, 'assetCategoryStore'])->name('asset-categories.store');
        Route::post('/assignments', [ProcurementController::class, 'assignmentStore'])->name('assignments.store');
        Route::get('/custody', [ProcurementController::class, 'custodyIndex'])->name('custody.index');
        Route::post('/custody/{asset}/accept', [ProcurementController::class, 'custodyAccept'])->whereNumber('asset')->name('custody.accept');
        Route::put('/assets/{asset}', [ProcurementController::class, 'assetUpdate'])->whereNumber('asset')->name('assets.update');
        Route::post('/assets/{asset}/maintenance', [ProcurementController::class, 'maintenanceStore'])->whereNumber('asset')->name('maintenance.store');
        Route::put('/maintenance/{maintenance}/complete', [ProcurementController::class, 'maintenanceComplete'])->whereNumber('maintenance')->name('maintenance.complete');
        Route::post('/assets/{asset}/disposals', [ProcurementController::class, 'disposalStore'])->whereNumber('asset')->name('disposals.store');
        Route::put('/disposals/{disposal}/decision', [ProcurementController::class, 'disposalDecision'])->whereNumber('disposal')->name('disposals.decision');
    });
    Route::prefix('recruitment')->name('recruitment.')->group(function () {
        Route::get('/', [RecruitmentController::class, 'index'])->name('index');
        Route::get('/assessments', [RecruitmentController::class, 'index'])->name('assessments');
        Route::post('/requisitions', [RecruitmentController::class, 'requisitionStore'])->name('requisitions.store');
        Route::put('/requisitions/{requisition}/decision', [RecruitmentController::class, 'requisitionDecide'])->whereNumber('requisition')->name('requisitions.decision');
        Route::post('/vacancies', [RecruitmentController::class, 'vacancyStore'])->name('vacancies.store');
        Route::put('/vacancies/{vacancy}', [RecruitmentController::class, 'vacancyUpdate'])->whereNumber('vacancy')->name('vacancies.update');
        Route::get('/vacancies/{vacancy}', [RecruitmentController::class, 'vacancyShow'])->whereNumber('vacancy')->name('vacancies.show');
        Route::put('/applications/{application}/stage', [RecruitmentController::class, 'applicationStage'])->whereNumber('application')->name('applications.stage');
        Route::get('/applications/{application}/resume', [RecruitmentController::class, 'resume'])->whereNumber('application')->name('applications.resume');
        Route::post('/applications/{application}/interviews', [RecruitmentController::class, 'interviewStore'])->whereNumber('application')->name('interviews.store');
        Route::put('/interviews/{interview}/score', [RecruitmentController::class, 'interviewScore'])->whereNumber('interview')->name('interviews.score');
        Route::post('/assessment-templates', [RecruitmentController::class, 'templateStore'])->name('assessments.templates.store');
        Route::post('/applications/{application}/assessments', [RecruitmentController::class, 'assessmentAssign'])->whereNumber('application')->name('assessments.assign');
        Route::put('/assessments/{assignment}/score', [RecruitmentController::class, 'assessmentScore'])->whereNumber('assignment')->name('assessments.score');
        Route::get('/assessments/{assignment}/artifact', [RecruitmentController::class, 'assessmentArtifact'])->whereNumber('assignment')->name('assessments.artifact');
        Route::post('/applications/{application}/offers', [RecruitmentController::class, 'offerStore'])->whereNumber('application')->name('offers.store');
        Route::put('/offers/{offer}/approve', [RecruitmentController::class, 'offerApprove'])->whereNumber('offer')->name('offers.approve');
        Route::post('/applications/{application}/hire', [RecruitmentController::class, 'hire'])->whereNumber('application')->name('hire');
    });
    Route::prefix('performance')->name('performance.')->group(function () {
        Route::get('/', [PerformanceController::class, 'index'])->name('index');
        Route::post('/cycles', [PerformanceController::class, 'cycleStore'])->name('cycles.store');
        Route::post('/cycles/{cycle}/open', [PerformanceController::class, 'cycleOpen'])->whereNumber('cycle')->name('cycles.open');
        Route::post('/kpis', [PerformanceController::class, 'kpiStore'])->name('kpis.store');
        Route::get('/reviews/{review}', [PerformanceController::class, 'show'])->whereNumber('review')->name('reviews.show');
        Route::put('/reviews/{review}/self', [PerformanceController::class, 'selfReview'])->whereNumber('review')->name('reviews.self');
        Route::put('/reviews/{review}/manager', [PerformanceController::class, 'managerReview'])->whereNumber('review')->name('reviews.manager');
        Route::put('/reviews/{review}/calibrate', [PerformanceController::class, 'calibrate'])->whereNumber('review')->name('reviews.calibrate');
        Route::put('/reviews/{review}/approve', [PerformanceController::class, 'approve'])->whereNumber('review')->name('reviews.approve');
        Route::post('/reviews/{review}/feedback', [PerformanceController::class, 'feedbackRequest'])->whereNumber('review')->name('feedback.store');
        Route::put('/feedback/{feedback}', [PerformanceController::class, 'feedbackRespond'])->whereNumber('feedback')->name('feedback.respond');
        Route::post('/reviews/{review}/plans', [PerformanceController::class, 'planStore'])->whereNumber('review')->name('plans.store');
        Route::post('/reviews/{review}/evidence', [PerformanceController::class, 'evidenceStore'])->whereNumber('review')->name('evidence.store');
        Route::get('/evidence/{evidence}', [PerformanceController::class, 'evidenceDownload'])->whereNumber('evidence')->name('evidence.download');
    });
    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::get('/leave', [AttendanceController::class, 'index'])->name('leave');
        Route::get('/self-service', [AttendanceController::class, 'index'])->name('self-service');
        Route::post('/clock-in', [AttendanceController::class, 'clockIn'])->name('clock-in');
        Route::post('/clock-out', [AttendanceController::class, 'clockOut'])->name('clock-out');
        Route::post('/records', [AttendanceController::class, 'recordStore'])->name('records.store');
        Route::post('/shifts', [AttendanceController::class, 'shiftStore'])->name('shifts.store');
        Route::post('/leave-types', [AttendanceController::class, 'leaveTypeStore'])->name('leave-types.store');
        Route::post('/leave-balances', [AttendanceController::class, 'leaveBalanceStore'])->name('leave-balances.store');
        Route::post('/leave-requests', [AttendanceController::class, 'leaveRequestStore'])->name('leave-requests.store');
        Route::put('/leave-requests/{leaveRequest}', [AttendanceController::class, 'leaveRequestUpdate'])->whereNumber('leaveRequest')->name('leave-requests.update');
        Route::post('/holidays', [AttendanceController::class, 'holidayStore'])->name('holidays.store');
        Route::post('/timesheets', [AttendanceController::class, 'timesheetStore'])->name('timesheets.store');
        Route::put('/timesheets/{timesheet}', [AttendanceController::class, 'timesheetUpdate'])->whereNumber('timesheet')->name('timesheets.update');
    });
    Route::prefix('projects')->name('projects.')->group(function () {
        Route::get('/', [ProjectsController::class, 'index'])->name('index');
        Route::post('/', [ProjectsController::class, 'store'])->name('store');
        Route::get('/workspace/{section}', [ProjectWorkspaceController::class, 'show'])->whereIn('section', ['tasks', 'milestones', 'timesheets', 'risks', 'deliverables', 'reports'])->name('workspace');
        Route::get('/{project}', [ProjectsController::class, 'show'])->whereNumber('project')->name('show');
        Route::post('/{project}/members', [ProjectsController::class, 'memberStore'])->whereNumber('project')->name('members.store');
        Route::post('/{project}/workstreams', [ProjectsController::class, 'workstreamStore'])->whereNumber('project')->name('workstreams.store');
        Route::post('/{project}/tasks', [ProjectsController::class, 'taskStore'])->whereNumber('project')->name('tasks.store');
        Route::put('/tasks/{task}', [ProjectsController::class, 'taskUpdate'])->whereNumber('task')->name('tasks.update');
        Route::post('/tasks/{task}/dependencies', [ProjectsController::class, 'dependencyStore'])->whereNumber('task')->name('tasks.dependencies.store');
        Route::post('/tasks/{task}/approve', [ProjectsController::class, 'taskApprove'])->whereNumber('task')->name('tasks.approve');
        Route::post('/tasks/{task}/comments', [ProjectsController::class, 'commentStore'])->whereNumber('task')->name('tasks.comments.store');
        Route::post('/tasks/{task}/time', [ProjectsController::class, 'timeStore'])->whereNumber('task')->name('tasks.time.store');
        Route::post('/tasks/{task}/attachments', [ProjectsController::class, 'attachmentStore'])->whereNumber('task')->name('tasks.attachments.store');
        Route::get('/attachments/{attachment}', [ProjectsController::class, 'attachmentDownload'])->whereNumber('attachment')->name('attachments.download');
        Route::post('/{project}/milestones', [ProjectsController::class, 'milestoneStore'])->whereNumber('project')->name('milestones.store');
        Route::post('/milestones/{milestone}/approve', [ProjectsController::class, 'milestoneApprove'])->whereNumber('milestone')->name('milestones.approve');
        Route::post('/{project}/risks', [ProjectsController::class, 'riskStore'])->whereNumber('project')->name('risks.store');
    });
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('/invoices', [FinanceController::class, 'invoices'])->name('invoices.index');
        Route::get('/payments', [FinanceController::class, 'payments'])->name('payments.index');
        Route::get('/credit-notes', [FinanceController::class, 'credits'])->name('credits.index');
        Route::get('/expenses', [FinanceController::class, 'expenses'])->name('expenses.index');
        Route::get('/budgets', [FinanceController::class, 'budgets'])->name('budgets.index');
        Route::get('/tax-codes', [FinanceController::class, 'taxCodes'])->name('tax-codes.index');
        Route::get('/recurring-invoices', [FinanceController::class, 'recurring'])->name('recurring.index');
        Route::get('/approval-limits', [FinanceController::class, 'limits'])->name('limits.index');
        Route::get('/revenue', [FinanceController::class, 'revenue'])->name('revenue');
        Route::get('/receivables', [FinanceController::class, 'receivables'])->name('receivables');
        Route::get('/reports', [FinanceController::class, 'reports'])->name('reports');
        Route::get('/export', [FinanceController::class, 'export'])->name('export');
        Route::post('/invoices', [FinanceController::class, 'invoiceStore'])->name('invoices.store');
        Route::post('/invoices/{invoice}/submit', [FinanceController::class, 'invoiceSubmit'])->whereNumber('invoice')->name('invoices.submit');
        Route::post('/invoices/{invoice}/decision', [FinanceController::class, 'invoiceDecide'])->whereNumber('invoice')->name('invoices.decision');
        Route::post('/invoices/{invoice}/issue', [FinanceController::class, 'invoiceIssue'])->whereNumber('invoice')->name('invoices.issue');
        Route::post('/payments', [FinanceController::class, 'paymentStore'])->name('payments.store');
        Route::post('/payments/{payment}/reconcile', [FinanceController::class, 'paymentReconcile'])->whereNumber('payment')->name('payments.reconcile');
        Route::post('/credit-notes', [FinanceController::class, 'creditStore'])->name('credits.store');
        Route::post('/credit-notes/{credit}/decision', [FinanceController::class, 'creditDecide'])->whereNumber('credit')->name('credits.decision');
        Route::post('/expenses', [FinanceController::class, 'expenseStore'])->name('expenses.store');
        Route::post('/expenses/{expense}/decision', [FinanceController::class, 'expenseDecide'])->whereNumber('expense')->name('expenses.decision');
        Route::post('/expenses/{expense}/reimburse', [FinanceController::class, 'expenseReimburse'])->whereNumber('expense')->name('expenses.reimburse');
        Route::post('/budgets', [FinanceController::class, 'budgetStore'])->name('budgets.store');
        Route::post('/tax-codes', [FinanceController::class, 'taxStore'])->name('tax-codes.store');
        Route::post('/recurring', [FinanceController::class, 'recurringStore'])->name('recurring.store');
        Route::post('/approval-limits', [FinanceController::class, 'limitsStore'])->name('limits.store');
    });
    Route::prefix('tickets')->name('tickets.')->group(function () {
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::get('/create', [TicketController::class, 'create'])->name('create');
        Route::post('/', [TicketController::class, 'store'])->name('store');
        Route::get('/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('show');
        Route::post('/{ticket}/replies', [TicketController::class, 'reply'])->whereNumber('ticket')->name('replies.store');
        Route::put('/{ticket}/assignment', [TicketController::class, 'assign'])->whereNumber('ticket')->name('assignment.update');
        Route::put('/{ticket}/status', [TicketController::class, 'transition'])->whereNumber('ticket')->name('status.update');
        Route::get('/attachments/{attachment}', [TicketController::class, 'attachment'])->whereNumber('attachment')->name('attachments.show');
        Route::post('/categories', [TicketController::class, 'saveCategory'])->name('categories.store');
        Route::put('/categories/{category}', [TicketController::class, 'toggleCategory'])->whereNumber('category')->name('categories.update');
        Route::post('/sla-policies', [TicketController::class, 'saveSla'])->name('sla.store');
    });
    Route::prefix('customer-experience')->name('customer-experience.')->group(function () {
        Route::get('/live-monitoring', [CustomerExperienceController::class, 'liveMonitoring'])->name('live-monitoring');
        Route::get('/call-records', [CustomerExperienceController::class, 'callRecords'])->name('call-records');
        Route::get('/recordings', [CustomerExperienceController::class, 'recordings'])->name('recordings');
        Route::get('/recordings/{call}/audio', [CustomerExperienceController::class, 'playRecording'])->whereNumber('call')->middleware('throttle:30,1')->name('recordings.audio');
        Route::get('/quality-assurance', [CustomerExperienceController::class, 'qualityAssurance'])->name('quality-assurance');
        Route::get('/sla', [CustomerExperienceController::class, 'sla'])->name('sla');
        Route::get('/feedback', [CustomerExperienceController::class, 'feedback'])->name('feedback');
        Route::get('/reports', [CustomerExperienceController::class, 'reports'])->name('reports');
    });
    Route::post('/lead-notifications/{notification}/read', [LeadNotificationController::class, 'read'])->name('lead-notifications.read');
    Route::post('/sales-notifications/{notification}/read', [SalesNotificationController::class, 'read'])->name('sales-notifications.read');
    Route::prefix('contact-centre')->name('contact-centre.')->group(function () {
        Route::get('/', [ContactCentreController::class, 'index'])->name('index');
        Route::post('/calls', [ContactCentreController::class, 'storeCall'])->name('calls.store');
        Route::post('/calls/dial', [ContactCentreController::class, 'dial'])->middleware('throttle:10,1')->name('calls.dial');
        Route::put('/calls/{call}/disposition', [ContactCentreController::class, 'disposition'])->whereNumber('call')->name('calls.disposition');
        Route::post('/connections', [ContactCentreController::class, 'connect'])->name('connections.store');
        Route::put('/connections/{connection}', [ContactCentreController::class, 'updateConnection'])->whereNumber('connection')->name('connections.update');
        Route::delete('/connections/{connection}', [ContactCentreController::class, 'deleteConnection'])->whereNumber('connection')->name('connections.destroy');
        Route::post('/connections/{connection}/extensions/sync', [ContactCentreController::class, 'syncExtensions'])->whereNumber('connection')->name('connections.extensions.sync');
        Route::post('/connections/{connection}/calls/sync', [ContactCentreController::class, 'syncCallHistory'])->whereNumber('connection')->name('connections.calls.sync');
        Route::post('/connections/{connection}/activate', [ContactCentreController::class, 'activateConnection'])->whereNumber('connection')->name('connections.activate');
        Route::post('/connections/{connection}/deactivate', [ContactCentreController::class, 'deactivateConnection'])->whereNumber('connection')->name('connections.deactivate');
        Route::post('/agents', [ContactCentreController::class, 'mapAgent'])->name('agents.store');
        Route::post('/qa/forms', [ContactCentreController::class, 'formStore'])->name('qa.forms.store');
        Route::post('/calls/{call}/evaluations', [ContactCentreController::class, 'evaluate'])->whereNumber('call')->name('calls.evaluate');
        Route::get('/screen-pop', [ContactCentreController::class, 'screenPop'])->name('screen-pop');
    });
    Route::prefix('sms')->name('sms.')->group(function () {
        Route::get('/', [SmsController::class, 'index'])->name('index');
        Route::post('/templates', [SmsController::class, 'template'])->name('templates.store');
        Route::post('/consents', [SmsController::class, 'consent'])->name('consents.store');
        Route::post('/send', [SmsController::class, 'send'])->middleware('throttle:20,1')->name('send');
        Route::post('/campaigns', [SmsController::class, 'campaign'])->middleware('throttle:5,1')->name('campaigns.store');
        Route::post('/messages/{message}/retry', [SmsController::class, 'retry'])->whereNumber('message')->middleware('throttle:5,1')->name('messages.retry');
    });
    Route::prefix('marketing')->name('marketing.')->group(function () {
        Route::get('/', [MarketingController::class, 'index'])->name('index');
        Route::post('/campaigns', [MarketingController::class, 'storeCampaign'])->name('campaigns.store');
        Route::get('/campaigns/{campaign}', [MarketingController::class, 'show'])->whereNumber('campaign')->name('campaigns.show');
        Route::put('/campaigns/{campaign}', [MarketingController::class, 'updateCampaign'])->whereNumber('campaign')->name('campaigns.update');
        Route::post('/campaigns/{campaign}/tasks', [MarketingController::class, 'task'])->whereNumber('campaign')->name('tasks.store');
        Route::put('/tasks/{task}/complete', [MarketingController::class, 'completeTask'])->whereNumber('task')->name('tasks.complete');
        Route::post('/landing-pages', [MarketingController::class, 'landingPage'])->name('landing-pages.store');
        Route::post('/affiliates', [MarketingController::class, 'affiliate'])->name('affiliates.store');
        Route::post('/consents', [MarketingController::class, 'consent'])->name('consents.store');
    });
    Route::prefix('marketing/analytics')->name('marketing.analytics.')->group(function () {
        Route::get('/', [DigitalAnalyticsController::class, 'index'])->name('index');
        Route::get('/export', [DigitalAnalyticsController::class, 'export'])->middleware('throttle:12,1')->name('export');
        Route::post('/load', [DigitalAnalyticsController::class, 'load'])->middleware('throttle:6,1')->name('load');
        Route::post('/realtime', [DigitalAnalyticsController::class, 'realtime'])->middleware('throttle:12,1')->name('realtime');
        Route::put('/properties/{connection}', [DigitalAnalyticsController::class, 'updateMapping'])->whereNumber('connection')->name('mapping');
        Route::post('/properties/{connection}/validate', [DigitalAnalyticsController::class, 'validateProperty'])->whereNumber('connection')->middleware('throttle:6,1')->name('validate');

        // Phase 2: reports, schedules, export history and sync health.
        Route::get('/reports', [AnalyticsReportsController::class, 'index'])->name('reports.index');
        Route::post('/reports', [AnalyticsReportsController::class, 'storeReport'])->name('reports.store');
        Route::post('/exports', [AnalyticsReportsController::class, 'queueExport'])->middleware('throttle:12,1')->name('exports.store');
        Route::get('/exports/{export}', [AnalyticsReportsController::class, 'download'])->whereNumber('export')->name('exports.download');
        Route::get('/exports/{export}/recipient/{recipient}', [AnalyticsReportsController::class, 'downloadForRecipient'])
            ->whereNumber('export')
            ->whereNumber('recipient')
            ->middleware('signed')
            ->name('exports.recipient');
        Route::post('/schedules', [AnalyticsReportsController::class, 'storeSchedule'])->name('schedules.store');
        Route::delete('/schedules/{schedule}', [AnalyticsReportsController::class, 'deleteSchedule'])->whereNumber('schedule')->name('schedules.delete');
        Route::post('/sync', [AnalyticsReportsController::class, 'sync'])->middleware('throttle:6,1')->name('sync');
    });
    Route::prefix('marketing/insights')->name('marketing.insights.')->group(function () {
        Route::get('/', [MarketingInsightsController::class, 'index'])->name('index');
        Route::post('/refresh', [MarketingInsightsController::class, 'refresh'])->middleware('throttle:6,1')->name('refresh');
        Route::get('/{category}', [MarketingInsightsController::class, 'index'])
            ->whereIn('category', ['analytics', 'seo_insights', 'advertising', 'social_analytics'])
            ->name('category');
    });
    Route::prefix('marketing/search-performance')->name('marketing.search-performance.')->group(function () {
        Route::get('/', [SearchPerformanceController::class, 'index'])->name('index');
        Route::post('/load', [SearchPerformanceController::class, 'load'])->middleware('throttle:6,1')->name('load');
    });
    // The Search Console and SEO hub (Phase 3). The search-performance routes above stay reachable so
    // an existing bookmark opens the same screen and every stored link keeps working.
    Route::prefix('marketing/search')->name('marketing.search.')->group(function () {
        Route::get('/', [SearchPerformanceController::class, 'index'])->name('index');
        Route::post('/sync', [SearchPerformanceController::class, 'load'])->middleware('throttle:6,1')->name('sync');
        Route::post('/sitemaps', [SearchPerformanceController::class, 'refreshSitemaps'])->middleware('throttle:6,1')->name('sitemaps.refresh');
        Route::post('/inspect', [SearchPerformanceController::class, 'inspect'])->middleware('throttle:6,1')->name('inspect');
    });
    // Phase 4 advertising: read-only Google Ads and Meta Ads performance.
    Route::prefix('marketing/advertising')->name('marketing.advertising.')->group(function () {
        Route::get('/', [AdvertisingController::class, 'index'])->name('index');
        Route::post('/sync', [AdvertisingController::class, 'sync'])->middleware('throttle:6,1')->name('sync');
        Route::put('/accounts', [AdvertisingController::class, 'saveAccount'])->middleware('throttle:12,1')->name('accounts.save');
        Route::post('/fx-rates', [AdvertisingController::class, 'storeRate'])->middleware('throttle:12,1')->name('fx-rates.store');
    });
    // Phase 5 attribution: the lead-cohort funnel, one model's credit and the Finance reconciliation.
    Route::prefix('marketing/attribution')->name('marketing.attribution.')->group(function () {
        Route::get('/', [AttributionController::class, 'index'])->name('index');
        Route::post('/refresh', [AttributionController::class, 'run'])->middleware('throttle:6,1')->name('refresh');
    });
    // Phase 6 executive intelligence: KPI board, targets, complete-window alerts, reviewed AI
    // insights and scheduled briefings. The briefing link is signed by the delivery job.
    Route::prefix('marketing/intelligence')->name('marketing.intelligence.')->group(function () {
        Route::get('/', [ExecutiveIntelligenceController::class, 'index'])->name('index');
        Route::post('/targets', [ExecutiveIntelligenceController::class, 'storeTarget'])->middleware('throttle:20,1')->name('targets.store');
        Route::delete('/targets/{target}', [ExecutiveIntelligenceController::class, 'deleteTarget'])->whereNumber('target')->name('targets.delete');
        Route::post('/alerts', [ExecutiveIntelligenceController::class, 'storeAlertRule'])->middleware('throttle:20,1')->name('alerts.store');
        Route::put('/alerts/{rule}/toggle', [ExecutiveIntelligenceController::class, 'toggleAlertRule'])->whereNumber('rule')->name('alerts.toggle');
        Route::put('/alerts/events/{event}/acknowledge', [ExecutiveIntelligenceController::class, 'acknowledgeAlert'])->whereNumber('event')->name('alerts.acknowledge');
        Route::post('/insights', [ExecutiveIntelligenceController::class, 'generateInsight'])->middleware('throttle:6,1')->name('insights.store');
        Route::put('/insights/{run}/review', [ExecutiveIntelligenceController::class, 'reviewInsight'])->whereNumber('run')->name('insights.review');
        Route::post('/briefings', [ExecutiveIntelligenceController::class, 'storeBriefing'])->middleware('throttle:20,1')->name('briefings.store');
        Route::put('/briefings/{briefing}/toggle', [ExecutiveIntelligenceController::class, 'toggleBriefing'])->whereNumber('briefing')->name('briefings.toggle');
        Route::post('/briefings/opt-out', [ExecutiveIntelligenceController::class, 'optOutBriefing'])->name('briefings.opt-out');
        Route::get('/briefings/{briefing}/{occurrence}', [ExecutiveIntelligenceController::class, 'briefing'])
            ->whereNumber('briefing')
            ->middleware('signed')
            ->name('briefing');
    });
    Route::prefix('marketing/connectors')->name('marketing.connectors.')->group(function () {
        Route::get('/', [ConnectorReportingController::class, 'index'])->name('index');
        Route::get('/{provider}/{connection}', [ConnectorReportingController::class, 'show'])
            ->where('provider', '[a-z0-9_]+')
            ->whereNumber('connection')
            ->name('show');
        Route::post('/{provider}/{connection}/refresh', [ConnectorReportingController::class, 'refresh'])
            ->where('provider', '[a-z0-9_]+')
            ->whereNumber('connection')
            ->middleware('throttle:6,1')
            ->name('refresh');
    });
    Route::prefix('social')->name('social.')->group(function () {
        Route::get('/', [SocialMediaController::class, 'dashboard'])->name('dashboard');
        Route::get('/accounts', [SocialMediaController::class, 'accounts'])->name('accounts');
        Route::post('/accounts', [SocialMediaController::class, 'accountStore'])->name('accounts.store');
        Route::get('/inbox', [SocialMediaController::class, 'inbox'])->name('inbox');
        Route::post('/inbox/items', [SocialMediaController::class, 'inboxStore'])->name('inbox.items.store');
        Route::put('/inbox/items/{item}', [SocialMediaController::class, 'inboxUpdate'])->whereNumber('item')->name('inbox.items.update');
        Route::post('/inbox/items/{item}/reply', [SocialMediaController::class, 'reply'])->whereNumber('item')->name('inbox.items.reply');
        Route::get('/posts', [SocialMediaController::class, 'posts'])->name('posts');
        Route::post('/posts', [SocialMediaController::class, 'postStore'])->name('posts.store');
        Route::post('/posts/{post}/submit', [SocialMediaController::class, 'postSubmit'])->whereNumber('post')->name('posts.submit');
        Route::post('/posts/{post}/decision', [SocialMediaController::class, 'postDecision'])->whereNumber('post')->name('posts.decision');
        Route::get('/calendar', [SocialMediaController::class, 'calendar'])->name('calendar');
        Route::get('/engagement', [SocialMediaController::class, 'engagement'])->name('engagement');
        Route::get('/leads', [SocialMediaController::class, 'leads'])->name('leads');
        Route::post('/leads', [SocialMediaController::class, 'leadStore'])->name('leads.store');
        Route::get('/campaigns', [SocialMediaController::class, 'campaigns'])->name('campaigns');
        Route::get('/assets', [SocialMediaController::class, 'assets'])->name('assets');
        Route::post('/assets', [SocialMediaController::class, 'assetStore'])->name('assets.store');
        Route::get('/assets/{asset}/download', [SocialMediaController::class, 'assetDownload'])->whereNumber('asset')->name('assets.download');
        Route::get('/listening', [SocialMediaController::class, 'listening'])->name('listening');
        Route::get('/assignments', [SocialMediaController::class, 'assignments'])->name('assignments');
        Route::post('/assignments', [SocialMediaController::class, 'assign'])->name('assignments.store');
        Route::get('/approvals', [SocialMediaController::class, 'approvals'])->name('approvals');
        Route::get('/analytics', [SocialMediaController::class, 'analytics'])->name('analytics');
        Route::get('/automation', [SocialMediaController::class, 'automation'])->name('automation');
        Route::post('/automation', [SocialMediaController::class, 'ruleStore'])->name('automation.store');
        Route::get('/settings', [SocialMediaController::class, 'settings'])->name('settings');
        Route::put('/settings', [SocialMediaController::class, 'settingsUpdate'])->name('settings.update');
        Route::put('/settings/facebook-app', [SocialMediaController::class, 'facebookSettingsUpdate'])->name('settings.facebook-app.update');
        Route::delete('/settings/facebook-app', [SocialMediaController::class, 'facebookSettingsDestroy'])->name('settings.facebook-app.destroy');
        Route::get('/settings/facebook-pages/connect', [SocialMediaController::class, 'facebookConnect'])->middleware('throttle:10,1')->name('settings.facebook-pages.oauth-start');
        Route::get('/settings/facebook-pages/callback', [SocialMediaController::class, 'facebookCallback'])->middleware('throttle:10,1')->name('settings.facebook-pages.oauth-callback');
        Route::post('/settings/facebook-pages/connect', [SocialMediaController::class, 'facebookConnectPage'])->name('settings.facebook-pages.oauth-store');
        Route::post('/settings/facebook-pages', [SocialMediaController::class, 'facebookPageStore'])->name('settings.facebook-pages.store');
        Route::put('/settings/facebook-pages/{pageId}', [SocialMediaController::class, 'facebookPageUpdate'])->whereNumber('pageId')->name('settings.facebook-pages.update');
        Route::delete('/settings/facebook-pages/{pageId}', [SocialMediaController::class, 'facebookPageDestroy'])->whereNumber('pageId')->name('settings.facebook-pages.destroy');
        Route::put('/settings/google-ads', [SocialMediaController::class, 'googleAdsSettingsUpdate'])->name('settings.google-ads.update');
        Route::delete('/settings/google-ads/{connectionId}', [SocialMediaController::class, 'googleAdsSettingsDestroy'])->whereNumber('connectionId')->name('settings.google-ads.destroy');
        Route::post('/settings/whatsapp-business/numbers', [SocialMediaController::class, 'whatsappNumberStore'])->name('settings.whatsapp-business.numbers.store');
        Route::delete('/settings/whatsapp-business/numbers/{numberId}', [SocialMediaController::class, 'whatsappNumberDestroy'])->whereNumber('numberId')->name('settings.whatsapp-business.numbers.destroy');
        Route::put('/settings/linkedin-app', [SocialMediaController::class, 'linkedInAppSettingsUpdate'])->name('settings.linkedin-app.update');
        Route::put('/settings/linkedin-leads', [SocialMediaController::class, 'linkedInSettingsUpdate'])->name('settings.linkedin-leads.update');
        Route::delete('/settings/linkedin-leads/{connectionId}', [SocialMediaController::class, 'linkedInSettingsDestroy'])->whereNumber('connectionId')->name('settings.linkedin-leads.destroy');
        Route::put('/settings/snapchat-leads', [SocialMediaController::class, 'snapchatSettingsUpdate'])->name('settings.snapchat-leads.update');
        Route::delete('/settings/snapchat-leads/{connectionId}', [SocialMediaController::class, 'snapchatSettingsDestroy'])->whereNumber('connectionId')->name('settings.snapchat-leads.destroy');
    });
    Route::prefix('hr')->name('hr.')->group(function () {
        Route::get('/', [HrController::class, 'index'])->name('index');
        Route::get('/onboarding', [HrController::class, 'onboarding'])->name('onboarding');
        Route::get('/training', [HrController::class, 'training'])->name('training');
        Route::get('/reports', [HrController::class, 'reports'])->name('reports');
        Route::post('/employees', [HrController::class, 'store'])->name('employees.store');
        Route::get('/employees/{employee}', [HrController::class, 'show'])->whereNumber('employee')->name('employees.show');
        Route::put('/employees/{employee}', [HrController::class, 'update'])->whereNumber('employee')->name('employees.update');
        Route::post('/employees/{employee}/contracts', [HrController::class, 'contract'])->whereNumber('employee')->name('contracts.store');
        Route::put('/contracts/{contract}', [HrController::class, 'contractUpdate'])->whereNumber('contract')->name('contracts.update');
        Route::post('/employees/{employee}/documents', [HrController::class, 'document'])->whereNumber('employee')->name('documents.store');
        Route::get('/documents/{document}', [HrController::class, 'download'])->whereNumber('document')->name('documents.download');
        Route::post('/employees/{employee}/lifecycle-tasks', [HrController::class, 'task'])->whereNumber('employee')->name('tasks.store');
        Route::put('/lifecycle-tasks/{task}/toggle', [HrController::class, 'taskToggle'])->whereNumber('task')->name('tasks.toggle');
        Route::post('/employees/{employee}/cases', [HrController::class, 'caseStore'])->whereNumber('employee')->name('cases.store');
        Route::put('/cases/{case}', [HrController::class, 'caseUpdate'])->whereNumber('case')->name('cases.update');
        Route::post('/training-courses', [HrController::class, 'trainingCourse'])->name('training-courses.store');
        Route::post('/employees/{employee}/training', [HrController::class, 'trainingRecord'])->whereNumber('employee')->name('training.store');
    });
    Route::get('/leads/import', [LeadController::class, 'importPage'])->name('leads.import');
    Route::get('/crm/accounts', [CrmWorkspaceController::class, 'accounts'])->name('crm.accounts');
    Route::post('/crm/accounts', [CrmWorkspaceController::class, 'accountStore'])->name('crm.accounts.store');
    Route::put('/crm/accounts/{account}', [CrmWorkspaceController::class, 'accountUpdate'])->whereNumber('account')->name('crm.accounts.update');
    Route::get('/crm/contacts', [CrmWorkspaceController::class, 'contacts'])->name('crm.contacts');
    Route::post('/crm/contacts', [CrmWorkspaceController::class, 'contactStore'])->name('crm.contacts.store');
    Route::put('/crm/contacts/{contact}', [CrmWorkspaceController::class, 'contactUpdate'])->whereNumber('contact')->name('crm.contacts.update');
    Route::get('/crm/sources', [CrmWorkspaceController::class, 'sources'])->name('crm.sources');
    Route::post('/crm/sources', [CrmWorkspaceController::class, 'sourceStore'])->name('crm.sources.store');
    Route::put('/crm/sources/{source}', [CrmWorkspaceController::class, 'sourceUpdate'])->whereNumber('source')->name('crm.sources.update');
    Route::get('/crm/segments', [CrmWorkspaceController::class, 'segments'])->name('crm.segments');
    Route::post('/crm/segments', [CrmWorkspaceController::class, 'segmentStore'])->name('crm.segments.store');
    Route::delete('/crm/segments/{segment}', [CrmWorkspaceController::class, 'segmentDestroy'])->whereNumber('segment')->name('crm.segments.destroy');
    Route::get('/crm/segments/{segment}', [CrmWorkspaceController::class, 'segmentShow'])->whereNumber('segment')->name('crm.segments.show');
    Route::get('/crm/qualification', [CrmWorkspaceController::class, 'qualification'])->name('crm.qualification');
    Route::get('/crm/interactions', [CrmWorkspaceController::class, 'interactions'])->name('crm.interactions');
    Route::get('/crm/follow-ups', [CrmWorkspaceController::class, 'followups'])->name('crm.followups');
    Route::get('/crm/conversion', [CrmWorkspaceController::class, 'conversion'])->name('crm.conversion');
    Route::get('/crm', [CrmWorkspaceController::class, 'dashboard'])->name('crm.dashboard');
    Route::post('/leads/import/preview', [LeadController::class, 'importPreview'])->name('leads.import.preview');
    Route::post('/leads/import/commit', [LeadController::class, 'importCommit'])->name('leads.import.commit');
    Route::get('/leads/reports', [LeadController::class, 'report'])->name('leads.reports');
    Route::get('/leads/assignment-rules', [LeadAssignmentRulesController::class, 'index'])->name('leads.assignment-rules');
    Route::post('/leads/assignment-rules', [LeadAssignmentRulesController::class, 'store'])->name('leads.assignment-rules.store');
    Route::delete('/leads/assignment-rules/{rule}', [LeadAssignmentRulesController::class, 'destroy'])->name('leads.assignment-rules.destroy');
    Route::resource('leads', LeadController::class)->except('destroy');
    Route::post('/leads/{lead}/assign', [LeadController::class, 'assign'])->name('leads.assign');
    Route::post('/leads/{lead}/qualify', [LeadController::class, 'qualify'])->name('leads.qualify');
    Route::post('/leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');
    Route::post('/leads/{lead}/disqualify', [LeadController::class, 'disqualify'])->name('leads.disqualify');
    Route::post('/leads/{lead}/duplicates/review', [LeadController::class, 'duplicateReview'])->name('leads.duplicates.review');
    Route::post('/leads/{lead}/archive', [LeadController::class, 'archive'])->name('leads.archive');
    Route::post('/leads/{lead}/restore', [LeadController::class, 'restore'])->name('leads.restore');
    Route::post('/leads/{lead}/activities/{activity}/complete', [LeadController::class, 'completeActivity'])->whereNumber('activity')->name('leads.activities.complete');
    Route::post('/leads/{lead}/activities', [LeadController::class, 'activity'])->name('leads.activities.store');
    Route::get('/opportunities', [OpportunityController::class, 'index'])->name('opportunities.index');
    Route::get('/opportunities/pipeline', [OpportunityController::class, 'index'])->name('opportunities.pipeline');
    Route::get('/opportunities/create', [OpportunityController::class, 'create'])->name('opportunities.create');
    Route::post('/opportunities', [OpportunityController::class, 'store'])->name('opportunities.store');
    Route::get('/opportunities/reports', [OpportunityController::class, 'report'])->name('opportunities.reports');
    Route::get('/opportunities/catalog', [OpportunityController::class, 'catalog'])->name('opportunities.catalog');
    Route::post('/opportunities/catalog/service-lines', [OpportunityController::class, 'saveLine'])->name('opportunities.catalog.lines.store');
    Route::put('/opportunities/catalog/service-lines/{line}', [OpportunityController::class, 'updateLine'])->whereNumber('line')->name('opportunities.catalog.lines.update');
    Route::post('/opportunities/catalog/packages', [OpportunityController::class, 'savePackage'])->name('opportunities.catalog.packages.store');
    Route::put('/opportunities/catalog/packages/{package}', [OpportunityController::class, 'updatePackage'])->whereNumber('package')->name('opportunities.catalog.packages.update');
    Route::put('/opportunities/catalog/stages/{stage}', [OpportunityController::class, 'updateStage'])->whereNumber('stage')->name('opportunities.catalog.stages.update');
    Route::get('/opportunities/targets', [OpportunityController::class, 'targets'])->name('opportunities.targets');
    Route::post('/opportunities/targets', [OpportunityController::class, 'saveTarget'])->name('opportunities.targets.store');
    Route::get('/opportunities/{opportunity}', [OpportunityController::class, 'show'])->whereNumber('opportunity')->name('opportunities.show');
    Route::get('/opportunities/{opportunity}/edit', [OpportunityController::class, 'edit'])->whereNumber('opportunity')->name('opportunities.edit');
    Route::put('/opportunities/{opportunity}', [OpportunityController::class, 'update'])->whereNumber('opportunity')->name('opportunities.update');
    Route::post('/opportunities/{opportunity}/stage', [OpportunityController::class, 'stage'])->whereNumber('opportunity')->name('opportunities.stage');
    Route::post('/opportunities/{opportunity}/activities', [OpportunityController::class, 'activity'])->whereNumber('opportunity')->name('opportunities.activities.store');
    Route::post('/opportunities/{opportunity}/activities/{activity}/complete', [OpportunityController::class, 'completeActivity'])->whereNumber('opportunity')->whereNumber('activity')->name('opportunities.activities.complete');
    Route::post('/opportunities/{opportunity}/competitors', [OpportunityController::class, 'competitor'])->whereNumber('opportunity')->name('opportunities.competitors.store');
    Route::post('/opportunities/{opportunity}/approval-requests', [OpportunityController::class, 'approvalRequest'])->whereNumber('opportunity')->name('opportunities.approvals.store');
    Route::post('/opportunities/{opportunity}/approval-requests/{approval}', [OpportunityController::class, 'approvalDecision'])->whereNumber('opportunity')->whereNumber('approval')->name('opportunities.approvals.decide');
    Route::prefix('commercial')->name('commercial.')->group(function () {
        Route::get('/', [CommercialController::class, 'dashboard'])->name('dashboard');
        Route::get('/price-lists', [CommercialController::class, 'priceLists'])->name('price-lists');
        Route::post('/price-lists', [CommercialController::class, 'priceListStore'])->name('price-lists.store');
        Route::post('/price-lists/{priceList}/decision', [CommercialController::class, 'priceListDecision'])->whereNumber('priceList')->name('price-lists.decision');
        Route::get('/discounts', [CommercialController::class, 'discounts'])->name('discounts');
        Route::get('/onboarding', [CommercialController::class, 'onboarding'])->name('onboarding');
        Route::get('/renewals', [CommercialController::class, 'renewals'])->name('renewals');
        Route::get('/campaigns', [MarketingController::class, 'index'])->name('campaigns');
        Route::get('/quotes', [CommercialController::class, 'quotes'])->name('quotes.index');
        Route::post('/renewal-notifications/{notification}/read', [CommercialController::class, 'renewalNotificationRead'])->name('renewal-notifications.read');
        Route::get('/opportunities/{opportunity}/quotes/create', [CommercialController::class, 'quoteCreate'])->whereNumber('opportunity')->name('quotes.create');
        Route::post('/opportunities/{opportunity}/quotes', [CommercialController::class, 'quoteStore'])->whereNumber('opportunity')->name('quotes.store');
        Route::get('/quotes/{quote}', [CommercialController::class, 'quoteShow'])->whereNumber('quote')->name('quotes.show');
        Route::get('/quotes/{quote}/edit', [CommercialController::class, 'quoteEdit'])->whereNumber('quote')->name('quotes.edit');
        Route::put('/quotes/{quote}', [CommercialController::class, 'quoteUpdate'])->whereNumber('quote')->name('quotes.update');
        Route::post('/quotes/{quote}/versions', [CommercialController::class, 'quoteVersion'])->whereNumber('quote')->name('quotes.version');
        Route::post('/quotes/{quote}/submit', [CommercialController::class, 'quoteSubmit'])->whereNumber('quote')->name('quotes.submit');
        Route::post('/quotes/{quote}/decide', [CommercialController::class, 'quoteDecide'])->whereNumber('quote')->name('quotes.decide');
        Route::get('/quotes/{quote}/print', [CommercialController::class, 'quotePrint'])->whereNumber('quote')->name('quotes.print');
        Route::get('/contracts', [CommercialController::class, 'contracts'])->name('contracts.index');
        Route::post('/quotes/{quote}/contracts', [CommercialController::class, 'contractFromQuote'])->whereNumber('quote')->name('contracts.from-quote');
        Route::get('/contracts/{contract}', [CommercialController::class, 'contractShow'])->whereNumber('contract')->name('contracts.show');
        Route::get('/contracts/{contract}/file', [CommercialController::class, 'contractDownload'])->whereNumber('contract')->name('contracts.file');
        Route::put('/contracts/{contract}', [CommercialController::class, 'contractUpdate'])->whereNumber('contract')->name('contracts.update');
        Route::post('/contracts/{contract}/onboarding', [CommercialController::class, 'onboardingAdd'])->whereNumber('contract')->name('onboarding.add');
        Route::put('/contracts/{contract}/onboarding/{item}', [CommercialController::class, 'onboardingUpdate'])->whereNumber('contract')->whereNumber('item')->name('onboarding.update');
        Route::post('/contracts/{contract}/documents', [CommercialController::class, 'documentUpload'])->whereNumber('contract')->name('documents.upload');
        Route::get('/documents/{document}', [CommercialController::class, 'documentDownload'])->whereNumber('document')->name('documents.download');
        Route::post('/contracts/{contract}/handover', [CommercialController::class, 'handoverSubmit'])->whereNumber('contract')->name('handover.submit');
        Route::post('/contracts/{contract}/handover/accept', [CommercialController::class, 'handoverAccept'])->whereNumber('contract')->name('handover.accept');
        Route::post('/contracts/{contract}/renewal-opportunity', [CommercialController::class, 'renewalOpportunity'])->whereNumber('contract')->name('contracts.renewal-opportunity');
        Route::get('/templates', [CommercialController::class, 'templates'])->name('templates.index');
        Route::post('/templates', [CommercialController::class, 'templateStore'])->name('templates.store');
        Route::post('/contracts/{contract}/portal-links', [CommercialController::class, 'portalCreate'])->whereNumber('contract')->name('portal.create');
        Route::delete('/contracts/{contract}/portal-links/{token}', [CommercialController::class, 'portalRevoke'])->whereNumber('contract')->whereNumber('token')->name('portal.revoke');
    });
});

Route::middleware('throttle:60,1')->get('/client/contract/{token}', [CommercialController::class, 'portal'])->where('token', '[A-Za-z0-9]{64}')->name('commercial.portal');
Route::middleware('throttle:60,1')->get('/client/contract/{token}/documents/{document}', [CommercialController::class, 'portalDocument'])->where('token', '[A-Za-z0-9]{64}')->whereNumber('document')->name('commercial.portal.document');
Route::middleware('throttle:60,1')->get('/client/contract/{token}/file', [CommercialController::class, 'portalContractFile'])->where('token', '[A-Za-z0-9]{64}')->name('commercial.portal.file');

Route::get('/branding/logo', [AdministrationController::class, 'logo'])->name('branding.logo');
Route::middleware(['auth', AdministrationAccess::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdministrationController::class, 'index'])->name('index');
    Route::put('/settings', [AdministrationController::class, 'settings'])->name('settings');
    Route::put('/modules/{key}', [AdministrationController::class, 'module'])->name('module');
    Route::post('/fields', [AdministrationController::class, 'field'])->name('fields.store');
    Route::put('/fields/{field}', [AdministrationController::class, 'field'])->name('fields.update');
    Route::post('/references', [AdministrationController::class, 'reference'])->name('references.store');
    Route::put('/references/{reference}', [AdministrationController::class, 'reference'])->name('references.update');
    Route::put('/sequences/{key}', [AdministrationController::class, 'sequence'])->name('sequence');
    Route::post('/health/probe', [AdministrationController::class, 'heartbeat'])->middleware('throttle:6,1')->name('health.probe');
    Route::get('/transfer', [ReferenceTransferController::class, 'index'])->name('transfer');
    Route::post('/transfer/upload', [ReferenceTransferController::class, 'upload'])->middleware('throttle:10,1')->name('transfer.upload');
    Route::post('/transfer/preview', [ReferenceTransferController::class, 'preview'])->name('transfer.preview');
    Route::post('/transfer/commit', [ReferenceTransferController::class, 'commit'])->name('transfer.commit');
    Route::post('/transfer/export', [ReferenceTransferController::class, 'export'])->middleware('throttle:10,1')->name('transfer.export');
});

require __DIR__.'/identity.php';

require __DIR__.'/organization.php';
