<?php

declare(strict_types=1);

use App\Modules\Crm\Http\Controllers\CampaignController;
use App\Modules\Crm\Http\Controllers\CampaignTrackController;
use App\Modules\Crm\Http\Controllers\CannedReplyController;
use App\Modules\Crm\Http\Controllers\ContractTermsController;
use App\Modules\Crm\Http\Controllers\ActivityController;
use App\Modules\Crm\Http\Controllers\BookingPageController;
use App\Modules\Crm\Http\Controllers\CalendarFeedController;
use App\Modules\Crm\Http\Controllers\BookingPublicController;
use App\Modules\Crm\Http\Controllers\DealCreditController;
use App\Modules\Crm\Http\Controllers\DealStageController;
use App\Modules\Crm\Http\Controllers\ChatPublicController;
use App\Modules\Crm\Http\Controllers\ChatWidgetController;
use App\Modules\Crm\Http\Controllers\SalesEmailController;
use App\Modules\Crm\Http\Controllers\PlaybookController;
use App\Modules\Crm\Http\Controllers\ReportBuilderController;
use App\Modules\Crm\Http\Controllers\RecordRuleController;
use App\Modules\Crm\Http\Controllers\PartnerController;
use App\Modules\Crm\Http\Controllers\PipelineInspectionController;
use App\Modules\Crm\Http\Controllers\SpeedToLeadController;
use App\Modules\Crm\Http\Controllers\RepurchaseController;
use App\Modules\Crm\Http\Controllers\TodayController;
use App\Modules\Crm\Http\Controllers\BulkChangeController;
use App\Modules\Crm\Http\Controllers\CrmExportLogController;
use App\Modules\Crm\Http\Controllers\DataQualityController;
use App\Modules\Crm\Http\Controllers\DuplicateReportController;
use App\Modules\Crm\Http\Controllers\FieldAccessController;
use App\Modules\Crm\Http\Controllers\PartnerPortalController;
use App\Modules\Crm\Http\Controllers\RevenueController;
use App\Modules\Crm\Http\Controllers\VisitController;
use App\Modules\Crm\Http\Controllers\DocShareController;
use App\Modules\Crm\Http\Controllers\CardScanController;
use App\Modules\Crm\Http\Controllers\TeamController;
use App\Modules\Crm\Http\Controllers\ContactController;
use App\Modules\Crm\Http\Controllers\CrossSellController;
use App\Modules\Crm\Http\Controllers\HandoverController;
use App\Modules\Crm\Http\Controllers\HealthController;
use App\Modules\Crm\Http\Controllers\GoalController;
use App\Modules\Crm\Http\Controllers\DocPublicController;
use App\Modules\Crm\Http\Controllers\EventController;
use App\Modules\Crm\Http\Controllers\EventPublicController;
use App\Modules\Crm\Http\Controllers\LandingPageController;
use App\Modules\Crm\Http\Controllers\CustomObjectController;
use App\Modules\Crm\Http\Controllers\SocialPostController;
use App\Modules\Crm\Http\Controllers\WorkflowController;
use App\Modules\Crm\Http\Controllers\LandingPublicController;
use App\Modules\Crm\Http\Controllers\DeskSetupController;
use App\Modules\Crm\Http\Controllers\ForecastController;
use App\Modules\Crm\Http\Controllers\InboxController;
use App\Modules\Crm\Http\Controllers\KnowledgeController;
use App\Modules\Crm\Http\Controllers\LeadCrmController;
use App\Modules\Crm\Http\Controllers\PersonalDataController;
use App\Modules\Crm\Http\Controllers\PortalSupportController;
use App\Modules\Crm\Http\Controllers\QuoteAnswerController;
use App\Modules\Crm\Http\Controllers\QuoteLinkController;
use App\Modules\Crm\Http\Controllers\SegmentController;
use App\Modules\Crm\Http\Controllers\SurveyAnswerController;
use App\Modules\Crm\Http\Controllers\SurveyController;
use App\Modules\Crm\Http\Controllers\TicketController;
use App\Modules\Crm\Http\Controllers\TicketReturnController;
use App\Modules\Crm\Http\Controllers\ShopVisitController;
use App\Modules\Crm\Http\Controllers\WebFormController;
use App\Modules\Crm\Http\Middleware\OpensTheSupportDeskForItsCustomer;
use App\Modules\Crm\TokenDoors\BookingCancelDoor;
use App\Modules\Crm\TokenDoors\BookingPageDoor;
use App\Modules\Crm\TokenDoors\ChatWidgetDoor;
use App\Modules\Crm\TokenDoors\CalendarFeedDoor;
use App\Modules\Crm\TokenDoors\EventCancelDoor;
use App\Modules\Crm\TokenDoors\EventLinkDoor;
use App\Modules\Crm\TokenDoors\LandingPageDoor;
use App\Modules\Crm\TokenDoors\MailTrackDoor;
use App\Modules\Crm\TokenDoors\PartnerDoor;
use App\Modules\Crm\TokenDoors\QuoteLinkDoor;
use App\Modules\Crm\TokenDoors\SharedDocDoor;
use App\Modules\Crm\TokenDoors\SurveyLinkDoor;
use App\Http\Middleware\EnsurePortalStillOpen;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use Illuminate\Support\Facades\Route;

/*
 * CRM-এর পর্দা — নাম `crm.` উপসর্গে ([[ModuleServiceProvider]])।
 * ⚠️ `{ticket}` সংখ্যা — কন্ট্রোলার নিজে খোঁজে, মডেলের দেয়াল দিয়ে।
 */
Route::middleware('auth')->prefix('crm')->group(function (): void {
    Route::prefix('tickets')->name('ticket.')->group(function (): void {
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::get('/create', [TicketController::class, 'create'])->name('create');
        Route::post('/', [TicketController::class, 'store'])->name('store');
        Route::get('/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('show');
        Route::post('/{ticket}/reply', [TicketController::class, 'reply'])->whereNumber('ticket')->name('reply');
        Route::post('/{ticket}/change', [TicketController::class, 'change'])->whereNumber('ticket')->name('change');
        Route::post('/{ticket}/assign', [TicketController::class, 'assign'])->whereNumber('ticket')->name('assign');
        /* ⭐ অভিযোগের বিল আর পণ্য-ফেরত (RMA) — ফেরত Sales-এর কাগজেই ([[TicketReturnController]]) */
        Route::post('/{ticket}/bill', [TicketReturnController::class, 'bill'])->whereNumber('ticket')->name('bill');
        Route::post('/{ticket}/returns', [TicketReturnController::class, 'attach'])->whereNumber('ticket')->name('return.attach');
    });

    /* ⭐ C4 — এক ইনবক্স; `{conversation}` সংখ্যা, কন্ট্রোলার মডেলের শাখার দেয়াল দিয়ে খোঁজে */
    Route::prefix('inbox')->name('inbox.')->group(function (): void {
        Route::get('/', [InboxController::class, 'index'])->name('index');
        Route::get('/{conversation}', [InboxController::class, 'show'])->whereNumber('conversation')->name('show');
        Route::post('/{conversation}/reply', [InboxController::class, 'reply'])->whereNumber('conversation')
            ->middleware('throttle:60,1,crm-reply')->name('reply');
        Route::post('/{conversation}/note', [InboxController::class, 'note'])->whereNumber('conversation')->name('note');
        Route::post('/{conversation}/assign', [InboxController::class, 'assign'])->whereNumber('conversation')->name('assign');
        Route::post('/{conversation}/status', [InboxController::class, 'status'])->whereNumber('conversation')->name('status');
        Route::post('/{conversation}/ticket', [InboxController::class, 'ticket'])->whereNumber('conversation')->name('ticket');
    });

    /* ⭐ দ্বিতীয় ফাঁক ৭ — রেকর্ড থেকে PDF ভাগ, বাতিল */
    Route::post('/docs', [DocShareController::class, 'share'])->middleware('throttle:20,1,crm-doc-share')->name('doc.share');
    Route::post('/docs/{doc}/revoke', [DocShareController::class, 'revoke'])->whereNumber('doc')->name('doc.revoke');

    /* ⭐ দ্বিতীয় ফাঁক ৬ — নিজের রিপোর্ট */
    Route::prefix('report-builder')->name('builder.')->group(function (): void {
        Route::get('/', [ReportBuilderController::class, 'index'])->name('index');
        Route::post('/', [ReportBuilderController::class, 'save'])->name('save');
        Route::get('/{report}', [ReportBuilderController::class, 'open'])->whereNumber('report')->name('open');
        Route::post('/{report}/forget', [ReportBuilderController::class, 'forget'])->whereNumber('report')->name('forget');
        /* ⭐ চতুর্থ ফাঁক ২৩ — নিজে থেকে আসা */
        Route::post('/{report}/every', [ReportBuilderController::class, 'every'])->whereNumber('report')->name('every');
    });

    /* ⭐ চালু করার সারি — রাজি হওয়া দোকান, পাঁচ ধাপে (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক) */
    Route::prefix('onboarding')->name('onboarding.')->group(function (): void {
        Route::get('/', [\App\Modules\Crm\Http\Controllers\OnboardingController::class, 'index'])->name('index');
        Route::post('/{onboarding}/next', [\App\Modules\Crm\Http\Controllers\OnboardingController::class, 'next'])
            ->middleware('throttle:60,1,crm-onboarding-next')->name('next');
    });

    /* দোকান যাচাই — মাঠের জরিপ (কাগজের ফর্মের জায়গায়), লিড আর পরের ভিজিট নিজে */
    Route::prefix('shop-visits')->name('shop_visit.')->group(function (): void {
        Route::get('/', [ShopVisitController::class, 'index'])->name('index');
        Route::get('/create', [ShopVisitController::class, 'create'])->name('create');
        Route::get('/around', [ShopVisitController::class, 'around'])
            ->middleware('throttle:60,1,crm-visit-around')->name('around');
        Route::post('/', [ShopVisitController::class, 'store'])
            ->middleware('throttle:30,1,crm-visit-store')->name('store');
        Route::post('/questions', [ShopVisitController::class, 'seed'])
            ->middleware('throttle:10,1,crm-visit-seed')->name('seed');
        Route::get('/{visit}', [ShopVisitController::class, 'show'])->name('show');
        Route::get('/{visit}/photo/{attachment}', [ShopVisitController::class, 'photo'])->whereNumber('attachment')->name('photo');
        Route::get('/{visit}/edit', [ShopVisitController::class, 'edit'])->name('edit');
        Route::get('/{visit}/proposal', [ShopVisitController::class, 'proposal'])->name('proposal');
        Route::post('/{visit}/agree', [ShopVisitController::class, 'agree'])->middleware('throttle:30,1,crm-visit-agree')->name('agree');
        Route::put('/{visit}', [ShopVisitController::class, 'update'])->middleware('throttle:30,1,crm-visit-update')->name('update');
    });

    /* ⭐ দ্বিতীয় ফাঁক ৫ — প্লেবুক: বানানো, আর ডিলে উত্তর */
    Route::prefix('playbooks')->name('playbook.')->group(function (): void {
        Route::get('/', [PlaybookController::class, 'index'])->name('index');
        Route::get('/create', [PlaybookController::class, 'create'])->name('create');
        Route::post('/', [PlaybookController::class, 'store'])->name('store');
        Route::post('/{playbook}/close', [PlaybookController::class, 'close'])->whereNumber('playbook')->name('close');
        Route::get('/deal/{deal}/{playbook}', [PlaybookController::class, 'fill'])->whereNumber('deal')->whereNumber('playbook')->name('fill');
        Route::post('/deal/{deal}/{playbook}', [PlaybookController::class, 'answer'])->whereNumber('deal')->whereNumber('playbook')->name('answer');
    });

    /* ⭐ দ্বিতীয় ফাঁক ৪ — রেকর্ড থেকে ১:১ মেইল, খোলা/ক্লিকের খবর, তৈরি লেখা */
    /* ⭐ ষষ্ঠ তালিকা ৪৮ — গ্রাহকের পুরো টাইমলাইন, ছাঁকা আর পাতায় পাতায় */
    Route::get('/customers/{customer}/timeline', [\App\Modules\Crm\Http\Controllers\CustomerTimelineController::class, 'show'])
        ->whereNumber('customer')->name('timeline.show');

    Route::prefix('emails')->name('email.')->group(function (): void {
        Route::get('/', [SalesEmailController::class, 'index'])->name('index');
        Route::get('/write', [SalesEmailController::class, 'compose'])->name('compose');
        Route::post('/', [SalesEmailController::class, 'send'])->middleware('throttle:30,1,crm-send')->name('send');
        Route::get('/templates', [SalesEmailController::class, 'templates'])->name('templates');
        Route::post('/templates', [SalesEmailController::class, 'storeTemplate'])->name('templates.store');
        Route::post('/templates/senders', [SalesEmailController::class, 'saveSender'])->name('templates.sender');
        Route::post('/templates/{template}/close', [SalesEmailController::class, 'closeTemplate'])->whereNumber('template')->name('templates.close');
    });

    /* ⭐ দ্বিতীয় ফাঁক ৩ — ওয়েবসাইটের চ্যাট-উইজেট (বার্তা ইনবক্সে) */
    Route::prefix('chat-widgets')->name('chat.')->group(function (): void {
        Route::get('/', [ChatWidgetController::class, 'index'])->name('index');
        Route::get('/create', [ChatWidgetController::class, 'create'])->name('create');
        Route::post('/', [ChatWidgetController::class, 'store'])->name('store');
        Route::get('/{widget}', [ChatWidgetController::class, 'show'])->whereNumber('widget')->name('show');
        Route::post('/{widget}/close', [ChatWidgetController::class, 'close'])->whereNumber('widget')->name('close');
        /* ⭐ তৃতীয় ফাঁক ১৪ — নিয়মের বট */
        Route::post('/{widget}/bot', [ChatWidgetController::class, 'bot'])->whereNumber('widget')->name('bot');
        Route::post('/{widget}/track', [ChatWidgetController::class, 'track'])->whereNumber('widget')->name('track');
    });

    /* ⭐ দ্বিতীয় ফাঁক ১ — ধাপের শর্ত আর হার-জিত */
    Route::prefix('deal-stages')->name('deal_stage.')->group(function (): void {
        Route::get('/', [DealStageController::class, 'rules'])->name('rules');
        Route::post('/', [DealStageController::class, 'save'])->name('save');
        Route::get('/win-loss', [DealStageController::class, 'winLoss'])->name('win_loss');
        Route::get('/stuck', [DealStageController::class, 'stuck'])->name('stuck');
    });

    /* ⭐ C6 — বিক্রির পূর্বাভাস: মাস, অনুমান, তালা, ধাপের শ্রেণি */
    Route::prefix('forecast')->name('forecast.')->group(function (): void {
        Route::get('/', [ForecastController::class, 'index'])->name('index');
        /* ⭐ দ্বিতীয় ফাঁক ৮ — পণ্য ধরে */
        Route::get('/products', [ForecastController::class, 'byProduct'])->name('products');
        Route::post('/call', [ForecastController::class, 'call'])->name('call');
        Route::post('/lock', [ForecastController::class, 'lock'])->name('lock');
        Route::get('/categories', [ForecastController::class, 'categories'])->name('categories');
        Route::post('/categories', [ForecastController::class, 'saveCategories'])->name('categories.save');
    });

    /* ⭐ C5 — প্রচারণা (সইয়ে অনুমোদন), গ্রাহকের ভাগ, ওয়েব-ফর্ম; `{id}` সংখ্যা, কন্ট্রোলার মডেলের শাখার দেয়াল দিয়ে খোঁজে */
    Route::prefix('campaigns')->name('campaign.')->group(function (): void {
        Route::get('/', [CampaignController::class, 'index'])->name('index');
        Route::get('/create', [CampaignController::class, 'create'])->name('create');
        Route::post('/', [CampaignController::class, 'store'])->name('store');
        Route::get('/{campaign}', [CampaignController::class, 'show'])->whereNumber('campaign')->name('show');
        Route::post('/{campaign}/submit', [CampaignController::class, 'submit'])->whereNumber('campaign')->name('submit');
        Route::post('/{campaign}/cancel', [CampaignController::class, 'cancel'])->whereNumber('campaign')->name('cancel');
        Route::post('/{campaign}/send', [CampaignController::class, 'send'])->whereNumber('campaign')
            ->middleware('throttle:6,1,crm-send')->name('send');
        Route::post('/{campaign}/winner', [CampaignController::class, 'winner'])->whereNumber('campaign')->name('winner');
    });
    Route::prefix('segments')->name('segment.')->group(function (): void {
        Route::get('/', [SegmentController::class, 'index'])->name('index');
        Route::get('/create', [SegmentController::class, 'create'])->name('create');
        Route::post('/', [SegmentController::class, 'store'])->name('store');
        Route::get('/{segment}/edit', [SegmentController::class, 'edit'])->whereNumber('segment')->name('edit');
        Route::post('/{segment}', [SegmentController::class, 'update'])->whereNumber('segment')->name('update');
        Route::post('/{segment}/members', [SegmentController::class, 'add'])->whereNumber('segment')->name('add');
        Route::post('/{segment}/members/{customer}/remove', [SegmentController::class, 'remove'])->whereNumber(['segment', 'customer'])->name('remove');
        Route::post('/{segment}/retire', [SegmentController::class, 'retire'])->whereNumber('segment')->name('retire');
    });
    Route::prefix('web-forms')->name('webform.')->group(function (): void {
        Route::get('/', [WebFormController::class, 'index'])->name('index');
        Route::get('/create', [WebFormController::class, 'create'])->name('create');
        Route::post('/', [WebFormController::class, 'store'])->name('store');
        Route::get('/{form}', [WebFormController::class, 'show'])->whereNumber('form')->name('show');
        Route::post('/{form}/close', [WebFormController::class, 'close'])->whereNumber('form')->name('close');
    });

    /* ⭐ C7 — কোটেশনের পাতা থেকে গ্রাহকের উত্তরের লিংক; `{quotation}` বিক্রির কোটেশন, মডেলের শাখার দেয়াল দিয়ে খোঁজা */
    Route::post('/quotations/{quotation}/answer-link', [QuoteLinkController::class, 'store'])->whereNumber('quotation')
        ->middleware('throttle:20,1,crm-quote-link')->name('quote.link');
    Route::post('/quotations/{quotation}/answer-link/close', [QuoteLinkController::class, 'revoke'])->whereNumber('quotation')->name('quote.revoke');

    /* ⭐ C7 — জেতা চুক্তির কৃতিত্বের ভাগ, মাসে */
    Route::get('/deal-credit', [DealCreditController::class, 'index'])->name('credit.index');

    /* ⭐ জ্ঞানভাণ্ডার — `{article}` সংখ্যা, কেবল এই কোম্পানির */
    Route::prefix('knowledge')->name('kb.')->group(function (): void {
        Route::get('/', [KnowledgeController::class, 'index'])->name('index');
        Route::get('/create', [KnowledgeController::class, 'create'])->name('create');
        Route::post('/', [KnowledgeController::class, 'store'])->name('store');
        Route::get('/{article}', [KnowledgeController::class, 'show'])->whereNumber('article')->name('show');
        Route::get('/{article}/edit', [KnowledgeController::class, 'edit'])->whereNumber('article')->name('edit');
        Route::post('/{article}', [KnowledgeController::class, 'update'])->whereNumber('article')->name('update');
        Route::post('/{article}/publish', [KnowledgeController::class, 'publish'])->whereNumber('article')->name('publish');
        Route::post('/{article}/retire', [KnowledgeController::class, 'retire'])->whereNumber('article')->name('retire');
    });

    /* ⭐ CSAT আর NPS — মাসের ফল আর নিয়ম */
    Route::get('/satisfaction', [SurveyController::class, 'index'])->name('survey.index');

    /* ⭐ অভিযোগ-ডেস্কের নিয়ম — সদস্য, দক্ষতা, ভার, ঘণ্টা ([[DeskSetupController]]) */
    Route::get('/desk', [DeskSetupController::class, 'index'])->name('desk.setup');
    Route::post('/desk/rules', [DeskSetupController::class, 'saveSettings'])->name('desk.settings');
    Route::post('/desk/hours', [DeskSetupController::class, 'saveHours'])->name('desk.hours');
    Route::post('/desk/member', [DeskSetupController::class, 'saveMember'])->name('desk.member');

    /* ⭐ "আমার দিন" আর কলের খাতা ([[ActivityController]]) */
    Route::get('/my-day', [ActivityController::class, 'index'])->name('activity.index');
    Route::post('/activities', [ActivityController::class, 'store'])->middleware('throttle:60,1,crm-activity-store')->name('activity.store');
    Route::post('/activities/{activity}/done', [ActivityController::class, 'done'])->whereNumber('activity')->name('activity.done');
    Route::post('/activities/{activity}/cancel', [ActivityController::class, 'cancel'])->whereNumber('activity')->name('activity.cancel');
    Route::post('/my-day/calendar-link', [CalendarFeedController::class, 'make'])->middleware('throttle:10,1,crm-calendar-make')->name('calendar.make');
    Route::post('/my-day/calendar-link/stop', [CalendarFeedController::class, 'stop'])->name('calendar.stop');
    /* ⭐ কলের রেকর্ড ([[CallRecordings]]) */
    Route::post('/activities/{activity}/recording', [ActivityController::class, 'keepRecording'])->whereNumber('activity')->middleware('throttle:20,1,crm-activity-recording-keep')->name('activity.recording.keep');
    Route::get('/activities/{activity}/recording', [ActivityController::class, 'playRecording'])->whereNumber('activity')->name('activity.recording.play');
    Route::post('/activities/{activity}/recording/forget', [ActivityController::class, 'forgetRecording'])->whereNumber('activity')->name('activity.recording.forget');
    Route::post('/my-day/recording-rules', [ActivityController::class, 'recordingRules'])->name('activity.recording.rules');
    /* ⭐ নিজের Google/Outlook ক্যালেন্ডারে দুই দিকে ([[CalendarSyncController]]) */
    Route::get('/my-day/calendar/{provider}/join', [\App\Modules\Crm\Http\Controllers\CalendarSyncController::class, 'go'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:10,1,crm-calendar_sync-go')->name('calendar_sync.go');
    Route::get('/my-day/calendar/{provider}/back', [\App\Modules\Crm\Http\Controllers\CalendarSyncController::class, 'back'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:10,1,crm-calendar_sync-back')->name('calendar_sync.back');
    Route::post('/my-day/calendar/{provider}/stop', [\App\Modules\Crm\Http\Controllers\CalendarSyncController::class, 'stop'])->whereIn('provider', ['google', 'microsoft'])->name('calendar_sync.stop');

    /* ⭐ ল্যান্ডিং পেজ — কর্মীর দিক ([[LandingPageController]]) */
    Route::get('/landing-pages', [LandingPageController::class, 'index'])->name('landing.index');
    Route::post('/landing-pages', [LandingPageController::class, 'store'])->name('landing.store');
    Route::post('/landing-pages/{page}/close', [LandingPageController::class, 'close'])->whereNumber('page')->name('landing.close');

    /* ⭐ নিজের ধরনের রেকর্ড ([[CustomObjectController]]) */
    Route::get('/objects', [CustomObjectController::class, 'index'])->name('object.index');
    Route::post('/objects', [CustomObjectController::class, 'define'])->name('object.define');
    Route::get('/objects/{object}', [CustomObjectController::class, 'show'])->whereNumber('object')->name('object.show');
    Route::post('/objects/{object}/retire', [CustomObjectController::class, 'retire'])->whereNumber('object')->name('object.retire');
    Route::post('/objects/{object}/records/{record}/delete', [CustomObjectController::class, 'destroy'])->whereNumber(['object', 'record'])->name('object.destroy');
    Route::post('/objects/{object}/fields', [CustomObjectController::class, 'addField'])->whereNumber('object')->name('object.field.add');
    Route::post('/objects/{object}/fields/{field}/retire', [CustomObjectController::class, 'retireField'])->whereNumber(['object', 'field'])->name('object.field.retire');
    Route::post('/objects/{object}/records', [CustomObjectController::class, 'store'])->whereNumber('object')->name('object.store');
    Route::get('/objects/{object}/records/{record}', [CustomObjectController::class, 'edit'])->whereNumber(['object', 'record'])->name('object.edit');
    Route::post('/objects/{object}/records/{record}', [CustomObjectController::class, 'update'])->whereNumber(['object', 'record'])->name('object.update');

    /* ⭐ নিয়মের ছক — যখন → যদি → তাহলে ([[WorkflowController]]) */
    Route::get('/rules', [WorkflowController::class, 'index'])->name('workflow.index');
    Route::get('/rules/new', [WorkflowController::class, 'create'])->name('workflow.create');
    Route::post('/rules', [WorkflowController::class, 'store'])->name('workflow.store');
    Route::get('/rules/{workflow}/edit', [WorkflowController::class, 'edit'])->whereNumber('workflow')->name('workflow.edit');
    Route::post('/rules/{workflow}', [WorkflowController::class, 'update'])->whereNumber('workflow')->name('workflow.update');
    Route::post('/rules/{workflow}/toggle', [WorkflowController::class, 'toggle'])->whereNumber('workflow')->name('workflow.toggle');

    /* ⭐ ফেসবুক পেজের পোস্ট ([[SocialPostController]]) */
    Route::get('/social-posts', [SocialPostController::class, 'index'])->name('social.index');
    Route::post('/social-posts', [SocialPostController::class, 'store'])->name('social.store');
    Route::post('/social-posts/{post}/submit', [SocialPostController::class, 'submit'])->whereNumber('post')->name('social.submit');
    Route::post('/social-posts/{post}/cancel', [SocialPostController::class, 'cancel'])->whereNumber('post')->name('social.cancel');
    Route::post('/social-posts/{post}/retry', [SocialPostController::class, 'retry'])->whereNumber('post')->name('social.retry');
    Route::post('/social-posts/page', [SocialPostController::class, 'connect'])->name('social.connect');
    Route::post('/social-posts/page/check', [SocialPostController::class, 'check'])->middleware('throttle:10,1,crm-social-check')->name('social.check');

    /* ⭐ ইভেন্ট আর ওয়েবিনার — কর্মীর দিক ([[EventController]]) */
    Route::get('/events', [EventController::class, 'index'])->name('event.index');
    Route::post('/events', [EventController::class, 'store'])->name('event.store');
    Route::get('/events/{event}', [EventController::class, 'show'])->whereNumber('event')->name('event.show');
    Route::post('/events/{event}/check-in', [EventController::class, 'checkIn'])->whereNumber('event')->middleware('throttle:120,1,crm-event-checkin')->name('event.checkin');
    Route::post('/events/{event}/no-shows', [EventController::class, 'noShows'])->whereNumber('event')->name('event.noshows');
    Route::post('/events/{event}/close', [EventController::class, 'close'])->whereNumber('event')->name('event.close');

    /* ⭐ বুকিং লিংক — কর্মীর দিক ([[BookingPageController]]) */
    Route::get('/booking-links', [BookingPageController::class, 'index'])->name('booking.index');
    Route::post('/booking-links', [BookingPageController::class, 'store'])->name('booking.store');
    Route::post('/booking-links/{page}/close', [BookingPageController::class, 'close'])->whereNumber('page')->name('booking.close');
    Route::post('/booking-links/meetings/{booking}/cancel', [BookingPageController::class, 'cancel'])->whereNumber('booking')->name('booking.cancel');
    Route::post('/satisfaction/rules', [SurveyController::class, 'saveSettings'])->name('survey.settings');

    /* ⭐ গ্রাহকের ব্যক্তিগত তথ্যের অনুরোধ — দেখানো আর মোছা (সইয়ে) */
    Route::prefix('personal-data')->name('privacy.')->group(function (): void {
        Route::get('/', [PersonalDataController::class, 'index'])->name('index');
        Route::post('/', [PersonalDataController::class, 'store'])->name('store');
        Route::get('/{id}', [PersonalDataController::class, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/file', [PersonalDataController::class, 'download'])->whereNumber('id')->middleware('throttle:10,1,crm-download')->name('download');
        Route::post('/{id}/erase', [PersonalDataController::class, 'erase'])->whereNumber('id')->name('erase');
        Route::post('/{id}/cancel', [PersonalDataController::class, 'cancel'])->whereNumber('id')->name('cancel');
    });

    /* ⓘ তৈরি উত্তর — ইনবক্সে ছোট নামে ডাকা */
    Route::prefix('saved-replies')->name('canned.')->group(function (): void {
        Route::get('/', [CannedReplyController::class, 'index'])->name('index');
        Route::get('/create', [CannedReplyController::class, 'create'])->name('create');
        Route::post('/', [CannedReplyController::class, 'store'])->name('store');
        Route::get('/{reply}/edit', [CannedReplyController::class, 'edit'])->whereNumber('reply')->name('edit');
        Route::post('/{reply}', [CannedReplyController::class, 'update'])->whereNumber('reply')->name('update');
    });

    /* ⓘ লিডের পাতার CRM অংশ — `{lead}` রাখা, `{other}` মিশে যায় বা "আলাদা" */
    /* ⭐ চতুর্থ ফাঁক ২১ — পাইপলাইন পরিদর্শন */
    Route::get('/pipeline-inspection', [PipelineInspectionController::class, 'index'])->name('pipeline.inspect');
    /* ⭐ পঞ্চম ফাঁক ৩২ — আবার কেনার মনে করানো */
    Route::get('/repurchase', [RepurchaseController::class, 'index'])->name('repurchase.index');
    Route::post('/repurchase', [RepurchaseController::class, 'store'])->name('repurchase.store');
    Route::post('/repurchase/{rule}/toggle', [RepurchaseController::class, 'toggle'])->whereNumber('rule')->name('repurchase.toggle');
    /* ⭐ পঞ্চম ফাঁক ৩৩ — দোকানের CRM */
    Route::get('/outlets', [\App\Modules\Crm\Http\Controllers\OutletController::class, 'index'])->name('outlet.index');
    /* ⭐ লিড বণ্টনের নিয়ম — ঠিকানায় public_id */
    Route::get('/assignment', [\App\Modules\Crm\Http\Controllers\AssignmentController::class, 'index'])->name('assignment.index');
    Route::post('/assignment', [\App\Modules\Crm\Http\Controllers\AssignmentController::class, 'store'])->name('assignment.store');
    Route::get('/assignment/{rule}', [\App\Modules\Crm\Http\Controllers\AssignmentController::class, 'edit'])->where('rule', '[0-9A-Za-z_-]{8,40}')->name('assignment.edit');
    Route::post('/assignment/{rule}', [\App\Modules\Crm\Http\Controllers\AssignmentController::class, 'update'])->where('rule', '[0-9A-Za-z_-]{8,40}')->name('assignment.update');
    Route::post('/assignment/{rule}/members', [\App\Modules\Crm\Http\Controllers\AssignmentController::class, 'members'])->where('rule', '[0-9A-Za-z_-]{8,40}')->name('assignment.members');
    Route::post('/assignment/{rule}/toggle', [\App\Modules\Crm\Http\Controllers\AssignmentController::class, 'toggle'])->where('rule', '[0-9A-Za-z_-]{8,40}')->name('assignment.toggle');
    /* ⭐ পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানো */
    Route::get('/winback', [\App\Modules\Crm\Http\Controllers\WinBackController::class, 'index'])->name('winback.index');
    Route::post('/winback', [\App\Modules\Crm\Http\Controllers\WinBackController::class, 'store'])->name('winback.store');
    Route::post('/winback/{rule}/toggle', [\App\Modules\Crm\Http\Controllers\WinBackController::class, 'toggle'])->whereNumber('rule')->name('winback.toggle');
    /* ⭐ পঞ্চম ফাঁক ৩৮ — শেয়ারিং নিয়ম */
    Route::get('/sharing', [\App\Modules\Crm\Http\Controllers\SharingController::class, 'index'])->name('sharing.index');
    Route::post('/sharing', [\App\Modules\Crm\Http\Controllers\SharingController::class, 'store'])->name('sharing.store');
    Route::post('/sharing/{rule}/toggle', [\App\Modules\Crm\Http\Controllers\SharingController::class, 'toggle'])->whereNumber('rule')->name('sharing.toggle');
    /* ⭐ পঞ্চম ফাঁক ৩৫ — মালিকের সকালের পাতা */
    Route::get('/morning', [\App\Modules\Crm\Http\Controllers\MorningController::class, 'index'])->name('morning.index');
    /* ⭐ পঞ্চম ফাঁক ৩৪ — কোহর্ট */
    Route::get('/cohorts', [\App\Modules\Crm\Http\Controllers\CohortController::class, 'index'])->name('cohort.index');
    Route::get('/cohorts/{month}', [\App\Modules\Crm\Http\Controllers\CohortController::class, 'month'])->where('month', '\d{4}-\d{2}')->name('cohort.month');
    Route::post('/outlets/settings', [\App\Modules\Crm\Http\Controllers\OutletController::class, 'settings'])->name('outlet.settings');
    /* ⭐ পঞ্চম ফাঁক ৩১ — আজকের কাজ */
    Route::get('/today', [TodayController::class, 'index'])->name('today.index');
    /* ⭐ চতুর্থ ফাঁক ২২ — স্পিড-টু-লিড */
    Route::get('/speed-to-lead', [SpeedToLeadController::class, 'index'])->name('speed.index');
    /* ⭐ চতুর্থ ফাঁক ২৪ — একসাথে অনেকগুলো বদল */
    Route::get('/bulk-change', [BulkChangeController::class, 'index'])->name('bulk.index');
    Route::post('/bulk-change', [BulkChangeController::class, 'apply'])->middleware('throttle:20,1,crm-bulk-apply')->name('bulk.apply');
    /* ⭐ চতুর্থ ফাঁক ২৫ — ডেটার মান */
    Route::get('/data-quality', [DataQualityController::class, 'index'])->name('quality.index');
    /* ⭐ চতুর্থ ফাঁক ৩০ — CRM-এর রপ্তানির খাতা */
    Route::get('/export-log', [CrmExportLogController::class, 'index'])->name('exports.index');
    /* ⭐ চতুর্থ ফাঁক ২৯ — সম্ভাব্য দ্বিগুণ */
    Route::get('/possible-duplicates', [DuplicateReportController::class, 'index'])->name('duplicates.index');
    Route::post('/possible-duplicates/not-same', [DuplicateReportController::class, 'dismiss'])->middleware('throttle:30,1,crm-duplicates-dismiss')->name('duplicates.dismiss');
    /* ⭐ চতুর্থ ফাঁক ২৬ — ঘর-স্তরের অনুমতি */
    Route::get('/field-access', [FieldAccessController::class, 'index'])->name('fields.index');
    Route::post('/field-access', [FieldAccessController::class, 'update'])->middleware('throttle:20,1,crm-fields-update')->name('fields.update');

    /* ⭐ তৃতীয় ফাঁক ২০ — পার্টনার আর তাঁদের ডিল রেজিস্ট্রেশন (কর্মীর দিক) */
    Route::get('/partners', [PartnerController::class, 'index'])->name('partners.index');
    Route::post('/partners', [PartnerController::class, 'store'])->name('partners.store');
    Route::post('/partners/{partner}/door', [PartnerController::class, 'door'])->whereNumber('partner')->name('partners.door');
    Route::post('/partners/{partner}/toggle', [PartnerController::class, 'toggle'])->whereNumber('partner')->name('partners.toggle');
    Route::get('/partners/registrations', [PartnerController::class, 'registrations'])->name('partners.registrations');
    Route::post('/partners/registrations/{registration}/approve', [PartnerController::class, 'approve'])->whereNumber('registration')->name('partners.approve');
    Route::post('/partners/registrations/{registration}/reject', [PartnerController::class, 'reject'])->whereNumber('registration')->name('partners.reject');

    /* ⭐ তৃতীয় ফাঁক ১৯ — লিড আর গ্রাহকের রেকর্ডের নিয়ম */
    Route::get('/record-rules', [RecordRuleController::class, 'index'])->name('rules.index');
    Route::post('/record-rules', [RecordRuleController::class, 'store'])->name('rules.store');
    Route::post('/record-rules/{rule}/toggle', [RecordRuleController::class, 'toggle'])->whereNumber('rule')->name('rules.toggle');
    Route::post('/record-rules/{rule}/remove', [RecordRuleController::class, 'destroy'])->whereNumber('rule')->name('rules.destroy');

    /* ⭐ তৃতীয় ফাঁক ১৮ — ওয়েবসাইটের পাতা-দেখা, কেবল সম্মতিতে */
    Route::get('/visits', [VisitController::class, 'index'])->name('visits.index');
    Route::get('/visits/{visitor}', [VisitController::class, 'show'])->whereNumber('visitor')->name('visits.show');

    /* ⭐ তৃতীয় ফাঁক ১৭ — সুযোগের সারির আয়ের কিস্তি */
    Route::get('/revenue', [RevenueController::class, 'index'])->name('revenue.index');
    Route::post('/revenue/find', [RevenueController::class, 'find'])->name('revenue.find');
    Route::get('/revenue/{deal}', [RevenueController::class, 'show'])->whereNumber('deal')->name('revenue.show');
    Route::post('/revenue/{deal}', [RevenueController::class, 'plan'])->whereNumber('deal')->name('revenue.plan');
    Route::post('/revenue/{deal}/{line}/clear', [RevenueController::class, 'clear'])->whereNumber('deal')->whereNumber('line')->name('revenue.clear');

    /* ⭐ তৃতীয় ফাঁক ১৬ — লিড আর সুযোগের হাতবদল */
    Route::get('/handover', [HandoverController::class, 'index'])->name('handover.index');
    Route::post('/handover', [HandoverController::class, 'store'])->name('handover.store');

    /* ⭐ তৃতীয় ফাঁক ১৫ — ক্রস-সেলের ফাঁকা ঘর */
    Route::get('/cross-sell', [CrossSellController::class, 'index'])->name('crosssell.index');
    Route::post('/cross-sell/task', [CrossSellController::class, 'task'])->name('crosssell.task');

    /* ⭐ তৃতীয় ফাঁক ১৩ — কাজের লক্ষ্য আর লিডারবোর্ড */
    Route::get('/goals', [GoalController::class, 'index'])->name('goal.index');
    Route::post('/goals', [GoalController::class, 'set'])->name('goal.set');

    /* ⭐ তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য */
    Route::get('/health', [HealthController::class, 'index'])->name('health.index');

    /* ⭐ তৃতীয় ফাঁক ১১ — গ্রাহক আর লিডের মানুষেরা, সুযোগে ভূমিকা */
    Route::get('/contacts', [ContactController::class, 'index'])->name('contact.index');
    Route::post('/contacts', [ContactController::class, 'store'])->name('contact.store');
    Route::get('/contacts/{contact}/edit', [ContactController::class, 'edit'])->whereNumber('contact')->name('contact.edit');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])->whereNumber('contact')->name('contact.update');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->whereNumber('contact')->name('contact.destroy');
    Route::post('/deals/{deal}/contacts', [ContactController::class, 'role'])->whereNumber('deal')->name('contact.role');
    Route::post('/deals/{deal}/contacts/{row}/remove', [ContactController::class, 'dropRole'])->whereNumber(['deal', 'row'])->name('contact.role.drop');

    /* ⭐ দ্বিতীয় ফাঁক ১০ — সুযোগ আর গ্রাহকের দল */
    Route::post('/teams', [TeamController::class, 'add'])->name('team.add');
    Route::post('/teams/{member}/remove', [TeamController::class, 'remove'])->whereNumber('member')->name('team.remove');

    /* ⭐ দ্বিতীয় ফাঁক ৯ — ভিজিটিং কার্ড থেকে লিড */
    Route::get('/leads/card', [CardScanController::class, 'create'])->name('card.create');
    Route::post('/leads/card/read', [CardScanController::class, 'read'])->middleware('throttle:60,1,crm-card-read')->name('card.read');
    Route::post('/leads/card', [CardScanController::class, 'store'])->middleware('throttle:30,1,crm-card-store')->name('card.store');
    Route::get('/leads/{lead}/card', [CardScanController::class, 'image'])->whereNumber('lead')->name('card.image');
    Route::post('/leads/{lead}/merge/{other}', [LeadCrmController::class, 'merge'])->whereNumber(['lead', 'other'])->name('lead.merge');
    Route::post('/leads/{lead}/dismiss/{other}', [LeadCrmController::class, 'dismiss'])->whereNumber(['lead', 'other'])->name('lead.dismiss');

    /* ⓘ সেবা-চুক্তির CRM শর্ত — `{contract}` Service-এর চুক্তির id */
    Route::get('/contracts/{contract}/terms', [ContractTermsController::class, 'edit'])->whereNumber('contract')->name('contract.terms');
    Route::post('/contracts/{contract}/terms', [ContractTermsController::class, 'update'])->whereNumber('contract')->name('contract.terms.update');
});

/*
 * ⭐ C7 — গ্রাহকের কোটেশন-পাতা: লগইন নেই, লিংকের টোকেনই চাবি ([[QuoteAnswerController]])।
 * ⓘ `picks_its_company` — অতিথির কোম্পানি লিংক থেকে; CRM-এর সুইচ নিয়ন্ত্রক দেখে ([[RefuseSwitchedOffScreens::PICKS_ITS_COMPANY]])।
 */
Route::group(['prefix' => 'crm/quote', 'as' => 'quote.', 'middleware' => 'throttle:30,1,crm-quote', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{token}', [QuoteAnswerController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware(TokenDoor::for(QuoteLinkDoor::class))->name('public');
    Route::post('/{token}', [QuoteAnswerController::class, 'answer'])->where('token', '[A-Za-z0-9]{48}')->middleware(TokenDoor::for(QuoteLinkDoor::class))->name('answer');
    /* ⭐ দ্বিতীয় ফাঁক ৭ — পাতা খোলা থাকার সময় ([[DocViews::beat()]]) */
    Route::post('/{token}/beat', [QuoteAnswerController::class, 'beat'])->where('token', '[A-Za-z0-9]{48}')->middleware(TokenDoor::for(QuoteLinkDoor::class))->name('beat');
});

/*
 * ⭐ C7 — গ্রাহকের পোর্টালে নিজের অভিযোগ: একই লগইন (`auth:portal`), দ্বিতীয় পোর্টাল নয় ([[PortalSupportController]])।
 * ⓘ `picks_its_company` — গ্রাহকের কোম্পানি সেশন থেকে; CRM-এর সুইচ নিয়ন্ত্রক দেখে।
 */
Route::group(['prefix' => 'portal/support', 'as' => 'portal.', 'middleware' => ['auth:portal', EnsurePortalStillOpen::class, OpensTheSupportDeskForItsCustomer::class], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/', [PortalSupportController::class, 'index'])->name('index');
    Route::get('/new', [PortalSupportController::class, 'create'])->name('create');
    Route::get('/help', [PortalSupportController::class, 'help'])->name('help');
    Route::get('/help/{id}', [PortalSupportController::class, 'article'])->whereNumber('id')->name('article');
    Route::post('/help/{id}/vote', [PortalSupportController::class, 'vote'])->whereNumber('id')->middleware('throttle:10,1,crm-article-vote')->name('article.vote');
    Route::post('/', [PortalSupportController::class, 'store'])->middleware('throttle:10,1,crm-store')->name('store');
    Route::get('/{id}', [PortalSupportController::class, 'show'])->whereUuid('id')->name('show');
    Route::post('/{id}', [PortalSupportController::class, 'reply'])->whereUuid('id')->middleware('throttle:20,1,crm-reply')->name('reply');
});

/* ⭐ দ্বিতীয় ফাঁক ৩ — ওয়েবসাইটের চ্যাটের ছোট পাতা (iframe): লগইন নেই, উইজেটের টোকেনই চাবি ([[ChatPublicController]]) */
Route::group(['prefix' => 'crm/chat', 'as' => 'chat.', 'middleware' => 'throttle:60,1,crm-chat-frame', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{token}', [ChatPublicController::class, 'frame'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(ChatWidgetDoor::class))->name('frame');
});

/* ⭐ দ্বিতীয় ফাঁক ৭ — ভাগ করা PDF-এর পাতা: লগইন নেই, লিংকের ৪০ অক্ষরের চাবি (ডাটাবেজে কেবল sha256) ([[DocPublicController]]) */
Route::group(['prefix' => 'crm/doc', 'as' => 'doc.', 'middleware' => 'throttle:60,1,crm-doc', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{token}', [DocPublicController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(SharedDocDoor::class))->name('public');
    Route::get('/{token}/file', [DocPublicController::class, 'file'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(SharedDocDoor::class))->name('file');
    Route::post('/{token}/beat', [DocPublicController::class, 'beat'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(SharedDocDoor::class))->name('beat');
});

/* ⭐ গ্রাহকের জরিপ-পাতা — লগইন নেই, SMS-এর লিংকের টোকেনই চাবি ([[SurveyAnswerController]]) */
Route::group(['prefix' => 'crm/survey', 'as' => 'survey.', 'middleware' => 'throttle:30,1,crm-survey', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{token}', [SurveyAnswerController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(SurveyLinkDoor::class))->name('public');
    Route::post('/{token}', [SurveyAnswerController::class, 'answer'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(SurveyLinkDoor::class))->name('answer');
});

/* ⭐ বুকিং লিংক — গ্রাহকের দিক: লগইন নেই, লিংকের টোকেনই চাবি; বাতিলের চাবি আলাদা ([[BookingPublicController]]) */
Route::group(['prefix' => 'crm/book', 'as' => 'book.', 'middleware' => 'throttle:30,1,crm-book', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{token}', [BookingPublicController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(BookingPageDoor::class))->name('public');
    Route::post('/{token}', [BookingPublicController::class, 'book'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,crm-take')->middleware(TokenDoor::for(BookingPageDoor::class))->name('take');
    Route::get('/mine/{cancel}', [BookingPublicController::class, 'mine'])->where('cancel', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(BookingCancelDoor::class))->name('mine');
    Route::post('/mine/{cancel}', [BookingPublicController::class, 'cancel'])->where('cancel', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(BookingCancelDoor::class))->name('cancel');
});

/* ⭐ মেইল-প্রচারণার খোলা আর ক্লিক — লগইন নেই, মেইলের নিজের চাবি ([[CampaignTrackController]]); কোম্পানি লাগে না, কেবল গোনা */
Route::group(['prefix' => 'crm/t', 'as' => 'track.', 'middleware' => 'throttle:120,1,crm-track', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/o/{token}.gif', [CampaignTrackController::class, 'open'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(MailTrackDoor::class))->name('open');
    Route::get('/c/{token}/{n}', [CampaignTrackController::class, 'click'])->where('token', '[A-Za-z0-9]{40}')->whereNumber('n')->middleware(TokenDoor::for(MailTrackDoor::class))->name('click');
});

/* ⭐ "আমার দিন"-এর iCal লিংক — ক্যালেন্ডার (Google/Outlook/Apple) নিজে পড়ে; লগইন নেই, লিংকের চাবিই চাবি ([[CalendarFeedController]]) */
Route::group(['prefix' => 'crm/calendar', 'as' => 'calendar.', 'middleware' => 'throttle:60,1,crm-calendar', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{token}.ics', [CalendarFeedController::class, 'read'])->where('token', '[A-Za-z0-9]{48}')->middleware(TokenDoor::for(CalendarFeedDoor::class))->name('read');
});

/* ⭐ ল্যান্ডিং পেজ — বাইরের মানুষ; লগইন নেই, ঠিকানার slug-ই চাবি; জমা ওয়েব-ফর্মের দরজায় ([[LandingPublicController]]) */
Route::group(['prefix' => 'crm/p', 'as' => 'landing.', 'middleware' => 'throttle:60,1,crm-landing', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{slug}', [LandingPublicController::class, 'show'])->where('slug', '[a-z0-9-]{8,90}')->middleware(TokenDoor::for(LandingPageDoor::class))->name('public');
    Route::post('/{slug}', [LandingPublicController::class, 'submit'])->where('slug', '[a-z0-9-]{8,90}')->middleware('throttle:10,1,crm-submit')->middleware(TokenDoor::for(LandingPageDoor::class))->name('submit');
});

/* ⭐ ইভেন্টের খোলা পাতা — লগইন নেই, ইভেন্টের চাবি; নিজের পাতা বাতিলের আলাদা চাবিতে ([[EventPublicController]]) */
Route::group(['prefix' => 'crm/event', 'as' => 'event.', 'middleware' => 'throttle:30,1,crm-event', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{token}', [EventPublicController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(EventLinkDoor::class))->name('public');
    Route::post('/{token}', [EventPublicController::class, 'register'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,crm-register')->middleware(TokenDoor::for(EventLinkDoor::class))->name('register');
    Route::get('/mine/{cancel}', [EventPublicController::class, 'mine'])->where('cancel', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(EventCancelDoor::class))->name('mine');
    Route::post('/mine/{cancel}', [EventPublicController::class, 'cancel'])->where('cancel', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(EventCancelDoor::class))->name('cancel');
});

/*
 * ⭐ তৃতীয় ফাঁক ২০ — পার্টনার পোর্টাল: বাইরের লগইন (ব্যক্তিগত লিংক + নিজের পাসওয়ার্ড), কর্মী বা গ্রাহকের লগইনের সাথে মেশে না ([[PartnerPortalController]])।
 * ⓘ `picks_its_company` — কোম্পানি লিংক থেকে; দরজা খোলা কিনা নিয়ন্ত্রক দেখে। পাসওয়ার্ডের দরজায় মিনিটে ৫ বার।
 */
Route::group(['prefix' => 'crm/partner', 'as' => 'partner.', 'middleware' => 'throttle:60,1,crm-partner', RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function (): void {
    Route::get('/{door}', [PartnerPortalController::class, 'door'])->where('door', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(PartnerDoor::class))->name('door');
    Route::post('/{door}/password', [PartnerPortalController::class, 'password'])->where('door', '[A-Za-z0-9]{40}')->middleware('throttle:5,1,crm-partner-login')->middleware(TokenDoor::for(PartnerDoor::class))->name('password');
    Route::post('/{door}/login', [PartnerPortalController::class, 'login'])->where('door', '[A-Za-z0-9]{40}')->middleware('throttle:5,1,crm-partner-login')->middleware(TokenDoor::for(PartnerDoor::class))->name('login');
    Route::get('/{door}/home', [PartnerPortalController::class, 'home'])->where('door', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(PartnerDoor::class))->name('home');
    Route::post('/{door}/deals', [PartnerPortalController::class, 'register'])->where('door', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,crm-register')->middleware(TokenDoor::for(PartnerDoor::class))->name('register');
    Route::post('/{door}/logout', [PartnerPortalController::class, 'logout'])->where('door', '[A-Za-z0-9]{40}')->middleware(TokenDoor::for(PartnerDoor::class))->name('logout');
});
