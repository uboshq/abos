<?php

declare(strict_types=1);

use App\Modules\Notification\Http\Controllers\NotificationArchiveController;
use App\Modules\Notification\Http\Controllers\NotificationAuditController;
use App\Modules\Notification\Http\Controllers\NotificationCenterController;
use App\Modules\Notification\Http\Controllers\NotificationChannelController;
use App\Modules\Notification\Http\Controllers\NotificationDeliveryController;
use App\Modules\Notification\Http\Controllers\NotificationEscalationController;
use App\Modules\Notification\Http\Controllers\NotificationGroupController;
use App\Modules\Notification\Http\Controllers\NotificationQuietController;
use App\Modules\Notification\Http\Controllers\NotificationReportController;
use App\Modules\Notification\Http\Controllers\NotificationRuleController;
use App\Modules\Notification\Http\Controllers\NotificationScheduleController;
use App\Modules\Notification\Http\Controllers\NotificationTemplateController;
use App\Modules\Notification\Http\Controllers\PartyAutoController;
use App\Modules\Notification\Http\Controllers\PartyMessageController;
use App\Modules\Notification\Http\Controllers\PartyRoadsController;
use App\Modules\Notification\Http\Controllers\SmsPhoneController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিজ্ঞপ্তি ব্যবস্থাপনার পর্দা — প্রতিটা দরজায় নিজের চাবি (মালিকের স্পেক §১৩)।
 */
Route::middleware('auth')->prefix('notification')->group(function () {
    Route::get('/center', [NotificationCenterController::class, 'index'])
        ->middleware('can:notification.center')->name('center.index');
    Route::get('/center/{event}', [NotificationCenterController::class, 'show'])
        ->whereNumber('event')->middleware('can:notification.center')->name('center.show');
    Route::post('/center/archive', [NotificationCenterController::class, 'archive'])
        ->middleware('can:notification.manage')->name('center.archive');

    Route::get('/audit', [NotificationAuditController::class, 'index'])
        ->middleware('can:notification.audit')->name('audit.index');

    // ⭐ ধাপ ২ — মাধ্যম: সাজানো, VAPID চাবি, সংযোগ পরীক্ষা
    $channel = 'email|web_push|mobile_push|sms';
    Route::get('/channels', [NotificationChannelController::class, 'index'])
        ->middleware('can:notification.channels')->name('channels.index');
    Route::post('/channels/web_push/vapid', [NotificationChannelController::class, 'vapid'])
        ->middleware('can:notification.channels')->name('channels.vapid');
    Route::get('/channels/{channel}', [NotificationChannelController::class, 'edit'])
        ->where('channel', $channel)->middleware('can:notification.channels')->name('channels.edit');
    Route::put('/channels/{channel}', [NotificationChannelController::class, 'update'])
        ->where('channel', $channel)->middleware('can:notification.channels')->name('channels.update');
    Route::post('/channels/{channel}/test', [NotificationChannelController::class, 'test'])
        ->where('channel', $channel)->middleware(['can:notification.channels', 'throttle:6,1,notification.channels.test'])->name('channels.test');

    // ⭐ ধাপ ২ — ডেলিভারি: কিউ, লগ, ব্যর্থ-তালিকা, স্বাস্থ্য; হাতে আবার চেষ্টা আর বাতিল আলাদা চাবিতে
    Route::get('/deliveries/queue', [NotificationDeliveryController::class, 'queue'])
        ->middleware('can:notification.deliveries')->name('deliveries.queue');
    Route::get('/deliveries/logs', [NotificationDeliveryController::class, 'logs'])
        ->middleware('can:notification.deliveries')->name('deliveries.logs');
    Route::get('/deliveries/failed', [NotificationDeliveryController::class, 'failed'])
        ->middleware('can:notification.deliveries')->name('deliveries.failed');
    Route::get('/deliveries/health', [NotificationDeliveryController::class, 'health'])
        ->middleware('can:notification.deliveries')->name('deliveries.health');
    Route::post('/deliveries/{job}/retry', [NotificationDeliveryController::class, 'retry'])
        ->whereNumber('job')->middleware('can:notification.retry')->name('deliveries.retry');
    Route::post('/deliveries/{job}/cancel', [NotificationDeliveryController::class, 'cancel'])
        ->whereNumber('job')->middleware('can:notification.retry')->name('deliveries.cancel');

    // ⭐ ধাপ ৩ — নিয়ম: তালিকা, লেখা, সংস্করণ, শুকনো পরীক্ষা
    Route::get('/rules', [NotificationRuleController::class, 'index'])->middleware('can:notification.rules')->name('rules.index');
    Route::get('/rules/create', [NotificationRuleController::class, 'create'])->middleware('can:notification.rules')->name('rules.create');
    Route::post('/rules', [NotificationRuleController::class, 'store'])->middleware('can:notification.rules')->name('rules.store');
    Route::get('/rules/{rule}', [NotificationRuleController::class, 'edit'])
        ->whereNumber('rule')->middleware('can:notification.rules')->name('rules.edit');
    Route::put('/rules/{rule}', [NotificationRuleController::class, 'update'])
        ->whereNumber('rule')->middleware('can:notification.rules')->name('rules.update');
    Route::post('/rules/{rule}/test', [NotificationRuleController::class, 'test'])
        ->whereNumber('rule')->middleware(['can:notification.rules', 'throttle:30,1,notification.rules.test'])->name('rules.test');

    // ⭐ ধাপ ৩ — টেমপ্লেট স্টুডিও; প্রকাশ আলাদা চাবিতে
    Route::get('/templates', [NotificationTemplateController::class, 'index'])->middleware('can:notification.templates')->name('templates.index');
    Route::get('/templates/create', [NotificationTemplateController::class, 'create'])->middleware('can:notification.templates')->name('templates.create');
    Route::post('/templates', [NotificationTemplateController::class, 'store'])->middleware('can:notification.templates')->name('templates.store');
    Route::get('/templates/{template}', [NotificationTemplateController::class, 'edit'])
        ->whereNumber('template')->middleware('can:notification.templates')->name('templates.edit');
    Route::put('/templates/{template}', [NotificationTemplateController::class, 'update'])
        ->whereNumber('template')->middleware('can:notification.templates')->name('templates.update');
    Route::post('/templates/{template}/publish', [NotificationTemplateController::class, 'publish'])
        ->whereNumber('template')->middleware('can:notification.templates.publish')->name('templates.publish');
    Route::post('/templates/{template}/test', [NotificationTemplateController::class, 'test'])
        ->whereNumber('template')->middleware(['can:notification.templates', 'throttle:6,1,notification.templates.test'])->name('templates.test');

    // ⭐ ধাপ ৩ — প্রাপক-দল আর সূচি
    Route::get('/groups', [NotificationGroupController::class, 'index'])->middleware('can:notification.recipients')->name('groups.index');
    Route::get('/groups/create', [NotificationGroupController::class, 'create'])->middleware('can:notification.recipients')->name('groups.create');
    Route::post('/groups', [NotificationGroupController::class, 'store'])->middleware('can:notification.recipients')->name('groups.store');
    Route::get('/groups/{group}', [NotificationGroupController::class, 'edit'])
        ->whereNumber('group')->middleware('can:notification.recipients')->name('groups.edit');
    Route::put('/groups/{group}', [NotificationGroupController::class, 'update'])
        ->whereNumber('group')->middleware('can:notification.recipients')->name('groups.update');

    Route::get('/schedules', [NotificationScheduleController::class, 'index'])->middleware('can:notification.schedules')->name('schedules.index');
    Route::get('/schedules/create', [NotificationScheduleController::class, 'create'])->middleware('can:notification.schedules')->name('schedules.create');
    Route::post('/schedules', [NotificationScheduleController::class, 'store'])->middleware('can:notification.schedules')->name('schedules.store');
    Route::get('/schedules/{schedule}', [NotificationScheduleController::class, 'edit'])
        ->whereNumber('schedule')->middleware('can:notification.schedules')->name('schedules.edit');
    Route::put('/schedules/{schedule}', [NotificationScheduleController::class, 'update'])
        ->whereNumber('schedule')->middleware('can:notification.schedules')->name('schedules.update');

    // ⭐ ধাপ ৩ — নীরব সময় আর সারসংক্ষেপ: কোম্পানির স্বাভাবিক নীরব সময়, কে কী বেছেছেন
    Route::get('/quiet', [NotificationQuietController::class, 'index'])->middleware('can:notification.preferences')->name('quiet.index');
    Route::post('/quiet', [NotificationQuietController::class, 'save'])->middleware('can:notification.preferences')->name('quiet.save');

    // ⭐ ধাপ ৪ — ওপরে পাঠানো, আর্কাইভ, ১৭টা রিপোর্ট (রিপোর্টের চাবি নিয়ন্ত্রকে)
    Route::get('/escalations', [NotificationEscalationController::class, 'index'])
        ->middleware('can:notification.escalations')->name('escalations.index');
    Route::get('/archive', [NotificationArchiveController::class, 'index'])
        ->middleware('can:notification.archive')->name('archive.index');
    Route::get('/reports/{slug}', [NotificationReportController::class, 'show'])->name('report.show');

    // ⭐ পার্টিকে বার্তা — লেখা আর খাতা (মালিকের "ok", ১০ নভেম্বর ২০২৬; [[PartyMessageController]])
    Route::get('/party-templates', [PartyMessageController::class, 'templates'])
        ->middleware('can:notification.party_templates')->name('party_templates.index');
    Route::get('/party-templates/create', [PartyMessageController::class, 'create'])
        ->middleware('can:notification.party_templates')->name('party_templates.create');
    Route::post('/party-templates', [PartyMessageController::class, 'store'])
        ->middleware('can:notification.party_templates')->name('party_templates.store');
    Route::get('/party-templates/{template}', [PartyMessageController::class, 'edit'])
        ->whereNumber('template')->middleware('can:notification.party_templates')->name('party_templates.edit');
    Route::put('/party-templates/{template}', [PartyMessageController::class, 'update'])
        ->whereNumber('template')->middleware('can:notification.party_templates')->name('party_templates.update');
    Route::get('/party-messages', [PartyMessageController::class, 'messages'])
        ->middleware('can:notification.party_messages')->name('party_messages.index');
    /*
     * ⭐ খাতার সারির কাজ — লেখাটা দেখা, আবার পাঠানো, অন্য পথে পাঠানো (ধাপ ৩, নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব গ)। ⓘ চাবি খাতারই;
     *   কাগজের সারিতে কাগজের নিজের ছাপার চাবি আর নাগালও লাগে ([[PartyMessageResender]]); সারিটা শাখার দেয়ালের ভিতরে (বাঁধনেই)।
     */
    Route::get('/party-messages/{message}', [PartyMessageController::class, 'message'])
        ->whereNumber('message')->middleware('can:notification.party_messages')->name('party_messages.show');
    Route::post('/party-messages/{message}/resend', [PartyMessageController::class, 'resend'])
        ->whereNumber('message')->middleware(['can:notification.party_messages', 'throttle:30,1,notification.party_messages.resend'])->name('party_messages.resend');
    Route::post('/party-messages/{message}/other-road', [PartyMessageController::class, 'otherRoad'])
        ->whereNumber('message')->middleware(['can:notification.party_messages', 'throttle:30,1,notification.party_messages.other_road'])->name('party_messages.other_road');

    // ⭐ অফিসের SMS ফোন — নমুনা ধাপ ২ (মালিকের "ok", ১০ নভেম্বর ২০২৬); চাবিটা কেবল মালিকের (migration-এ super_admin)
    Route::get('/sms-phones', [SmsPhoneController::class, 'index'])
        ->middleware('can:notification.sms_gateway')->name('sms_phones.index');
    Route::post('/sms-phones', [SmsPhoneController::class, 'store'])
        ->middleware('can:notification.sms_gateway')->name('sms_phones.store');
    Route::put('/sms-phones/{phone}', [SmsPhoneController::class, 'update'])
        ->whereNumber('phone')->middleware('can:notification.sms_gateway')->name('sms_phones.update');
    Route::post('/sms-phones/{phone}/token', [SmsPhoneController::class, 'token'])
        ->whereNumber('phone')->middleware(['can:notification.sms_gateway', 'throttle:6,1,notification.sms_phones.token'])->name('sms_phones.token');

    // ⭐ বার্তার পথ — wa.me, Meta Cloud API, অফিসের ফোন; কোন পথ আগে; খরচ (নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ঘ; [[PartyRoadsController]])
    Route::get('/party-roads', [PartyRoadsController::class, 'index'])
        ->middleware('can:notification.party_roads')->name('party_roads.index');
    Route::put('/party-roads', [PartyRoadsController::class, 'save'])
        ->middleware('can:notification.party_roads')->name('party_roads.save');
    Route::post('/party-roads/check', [PartyRoadsController::class, 'check'])
        ->middleware(['can:notification.party_roads', 'throttle:6,1,notification.party_roads.check'])->name('party_roads.check');
    // ⓘ লেখার ছকের "Meta-র অনুমোদনে পাঠান" — লেখার চাবিতে
    Route::post('/party-templates/{template}/meta', [PartyRoadsController::class, 'submitTemplate'])
        ->whereNumber('template')->middleware(['can:notification.party_templates', 'throttle:6,1,notification.party_templates.meta_submit'])->name('party_templates.meta_submit');

    // ⭐ নিজে থেকে পাঠানো — বাকির তাগাদা, টাকা পাওয়ার খবর, বাদ রাখা পার্টি (নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ঙ; [[PartyAutoController]])
    Route::get('/party-auto', [PartyAutoController::class, 'index'])
        ->middleware('can:notification.party_auto')->name('party_auto.index');
    Route::put('/party-auto', [PartyAutoController::class, 'save'])
        ->middleware('can:notification.party_auto')->name('party_auto.save');
    Route::post('/party-auto/optouts', [PartyAutoController::class, 'optOut'])
        ->middleware('can:notification.party_auto')->name('party_auto.optout.store');
    Route::delete('/party-auto/optouts/{optout}', [PartyAutoController::class, 'optIn'])
        ->whereNumber('optout')->middleware('can:notification.party_auto')->name('party_auto.optout.destroy');
});
