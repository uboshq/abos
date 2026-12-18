<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\FieldService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ S6 ধাপ ৩ — মাঠের সেবা ([[FieldService]]): দিনের তালিকা (টেকনিশিয়ান নিজেরটা দেখেন), একটা যাওয়ার পাতা
 * (ফোনে: ফোন করা, মানচিত্র, পথে/পৌঁছেছি, শেষে গ্রাহকের সই), আর জবের পাতা থেকে সময় দেওয়া।
 */
class FieldVisitController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly FieldService $field) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.FieldVisit::class, only: ['index', 'board']),
            new Middleware('can:view,visit', only: ['show', 'report']),
            new Middleware('can:create,'.FieldVisit::class, only: ['schedule', 'revisit', 'stop', 'reschedule']),
            new Middleware('can:work,visit', only: ['start', 'arrive', 'finish', 'fail', 'photo']),
            new Middleware('can:collect,visit', only: ['collect', 'travel']), // ⭐ ফাঁক ৭৭ (CRM: work চায় খোলা ভিজিট)
            new Middleware('can:cancel,visit', only: ['cancel']),
            new Middleware('can:service.field.manage', only: ['internalNote']), // ⭐ ফাঁক ৩৫৮
        ];
    }

    public function index(Request $request): View
    {
        $request->validate(['date' => ['nullable', 'date'], 'technician' => ['nullable', 'integer']]);
        $user = $request->user();
        $day = $request->filled('date') ? Carbon::parse((string) $request->query('date')) : today();
        $mine = Technician::query()->where('user_id', $user->id)->value('id');
        // ⓘ ব্যবস্থাপক সবার তালিকা দেখেন (চাইলে একজনের); টেকনিশিয়ান কেবল নিজেরটা
        $technician = $user->can('service.field.manage') ? ($request->integer('technician') ?: null) : $mine;
        $restricted = ! $user->can('service.field.manage') && $mine !== null;

        $visits = FieldVisit::query()->with(['job', 'technician.user'])
            ->when($technician !== null, fn ($q) => $q->where('technician_id', $technician))
            ->where(fn ($q) => $q->whereDate('scheduled_at', $day)
                ->orWhere(fn ($w) => $w->whereIn('state', FieldVisit::OPEN)->whereDate('scheduled_at', '<', $day)))
            ->orderBy('scheduled_at')->get();

        return view('service::field.index', [
            'menu' => $this->menu->forUser($user), 'visits' => $visits, 'day' => $day, 'technician' => $technician,
            'restricted' => $restricted, 'technicians' => $restricted ? collect() : Technician::query()->with('user')->where('is_active', true)->get(),
        ]);
    }

    /**
     * ⭐ ফাঁক ৬৩ — মাঠের ভিজিটের ক্যালেন্ডার (dispatch console, Zoho FSM-এর মতো): প্রতি টেকনিশিয়ানের একটা সারি,
     *   দিনে ঘণ্টার ঘর (সকাল ৮টা–রাত ৮টা, বাইরের সময়ের ভিজিট প্রথম/শেষ ঘরে), সপ্তাহে দিনের ঘর।
     * ⛔ শাখার দেয়াল: ভিজিট নিজের দেয়ালে (ScopedToUserBranch), টেকনিশিয়ান দেখার শাখায় ([[ListedInViewedBranch]]);
     *   ব্যবস্থাপক নন এমন টেকনিশিয়ান কেবল নিজের সারি। ⓘ ছুটির দিন (off_until পর্যন্ত) ঘরে "ছুটি" — সেখানে ভিজিট বসে না
     *   ([[FieldService::schedule()]])। বাতিল ভিজিট দেখানো হয় না।
     */
    public function board(Request $request): View
    {
        $request->validate(['date' => ['nullable', 'date'], 'view' => ['nullable', 'in:day,week']]);
        $user = $request->user();
        $week = $request->query('view') === 'week';
        $day = ($request->filled('date') ? Carbon::parse((string) $request->query('date')) : today())->startOfDay();
        $from = $week ? $day->copy()->startOfWeek(Carbon::SATURDAY) : $day->copy();
        $to = $week ? $from->copy()->addDays(6)->endOfDay() : $day->copy()->endOfDay();

        $manager = $user->can('service.field.manage');
        $technicians = Technician::query()->inViewedBranch()->with('user')->where('is_active', true)
            ->when(! $manager, fn ($q) => $q->where('user_id', $user->id))
            ->get()->sortBy(fn (Technician $t) => $t->name())->values();

        $visits = FieldVisit::query()->with('job')
            ->whereIn('technician_id', $technicians->pluck('id'))
            ->where('state', '!=', FieldVisit::CANCELLED)
            ->whereBetween('scheduled_at', [$from, $to])
            ->orderBy('scheduled_at')->get();

        // ⓘ ঘর: দিনে ঘণ্টা (৮–২০), সপ্তাহে তারিখ; প্রতি ভিজিট একটাই ঘরে
        $slots = $week
            ? collect(range(0, 6))->map(fn ($i) => $from->copy()->addDays($i)->toDateString())->all()
            : range(self::FIRST_HOUR, self::LAST_HOUR);
        $cells = [];
        foreach ($visits as $v) {
            $slot = $week ? $v->scheduled_at->toDateString() : max(self::FIRST_HOUR, min(self::LAST_HOUR, (int) $v->scheduled_at->format('G')));
            $cells[(int) $v->technician_id][$slot][] = $v;
        }

        return view('service::field.board', [
            'menu' => $this->menu->forUser($user), 'week' => $week, 'day' => $day, 'from' => $from, 'to' => $to,
            'technicians' => $technicians, 'slots' => $slots, 'cells' => $cells, 'count' => $visits->count(),
            'holidays' => FieldService::holidays(), // ⭐ ফাঁক ৩৪৯ — ছুটির দিন আর সাপ্তাহিক ছুটি বোর্ডে দেখানো
            // ⭐ ফাঁক ৯৫ — দিনের পাতায় টেকনিশিয়ান ধরে কাছের-আগে পথের লিংক
            'routes' => $week ? [] : $visits->groupBy('technician_id')->map(fn ($vs) => FieldService::route($vs)['url'])->filter()->all(),
        ]);
    }

    /** ⓘ দিনের ক্যালেন্ডারের প্রথম আর শেষ ঘণ্টা */
    public const FIRST_HOUR = 8;

    public const LAST_HOUR = 20;

    public function show(Request $request, FieldVisit $visit): View
    {
        $visit->load(['job.customer', 'job.equipment', 'technician.user', 'helper.user']);

        return view('service::field.show', ['menu' => $this->menu->forUser($request->user()), 'visit' => $visit,
            'signature' => $visit->state === FieldVisit::DONE ? $visit->getRawOriginal('signature') : null,
            'checklist' => FieldService::checklist($visit), 'photos' => FieldService::photos($visit), // ⭐ ফাঁক ৬৮
            'safetyList' => FieldService::safetyList(), // ⭐ ফাঁক ৩২৮
            'recommendations' => \App\Modules\Service\Models\VisitRecommendation::query()->where('field_visit_id', $visit->id)->orderBy('id')->get(), // ⭐ ফাঁক ৩৫৩
            ...$this->collectView($visit)]);
    }

    /**
     * ⭐ ফাঁক ৩২৬ — ভিজিটের সার্ভিস রিপোর্ট PDF (ServiceTitan / Salesforce FSM-এর "service report"): কাজ, গ্রাহক, ঠিকানা, কে কবে গেল-পৌঁছাল-শেষ করল,
     *   কী করা হলো, তালিকার ফল, যাওয়া-আসা, গ্রাহকের নাম আর সই — গ্রাহককে দেওয়া বা ফাইলে রাখার জন্য। ⓘ কেবল শেষ হওয়া ভিজিট।
     */
    public function report(Request $request, FieldVisit $visit, \App\Core\Engines\Print\PrintEngine $print): \Illuminate\Http\Response
    {
        abort_unless($visit->state === FieldVisit::DONE, 404);
        $visit->load(['job.customer', 'job.equipment', 'technician.user', 'helper.user']);
        $pdf = $print->render(template: 'service::print.visit-report', data: ['title' => __('service::field.visit_report'), 'visit' => $visit,
            'signature' => $visit->getRawOriginal('signature'), 'photos' => FieldService::photos($visit),
            // ⭐ ফাঁক ৩৬৩ — রিপোর্টে টেকনিশিয়ানের খোলা পরামর্শ (গ্রাহক জানুক আর কী করা দরকার)
            'recommendations' => \App\Modules\Service\Models\VisitRecommendation::query()->where('field_visit_id', $visit->id)->where('state', \App\Modules\Service\Models\VisitRecommendation::OPEN)->orderBy('id')->get()],
            paper: \App\Core\Engines\Print\PaperSize::chosen(\App\Core\Engines\Print\PaperSize::fromQuery($request), 'a4'));

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="visit-'.$visit->id.'.pdf"']);
    }

    /**
     * ⭐ ফাঁক ৭৭ — বাসাতেই টাকা নেওয়ার ঘর: কেবল শেষ হওয়া ভিজিট, প্রস্তুত কাজ, টাকার কিছু থাকলে, বিলের চাবি থাকলে
     *
     * @return array<string, mixed>
     */
    private function collectView(FieldVisit $visit): array
    {
        $job = $visit->job;
        $billing = app(\App\Modules\Service\Services\JobBilling::class);
        $open = $job !== null && $visit->state === FieldVisit::DONE && $job->status === JobCard::READY
            && (request()->user()?->can('collect', $visit) ?? false) && (request()->user()?->can('bill', $job) ?? false) && $billing->needsBill($job);

        return ['collect' => $open ? [
            'due' => $billing->total($job),
            // ⭐ ৭৯-এর পরে: বাসায় বিল হলে আগে বাছা থাকে টেকনিশিয়ানের ভ্যান ([[JobParts::warehouseFor()]])
            'warehouse' => old('warehouse_id', app(\App\Modules\Service\Services\JobParts::class)->warehouseFor($job, $visit)?->id),
            'warehouses' => app(\App\Modules\Service\Services\JobParts::class)->collectWarehouses($job, $visit)->mapWithKeys(fn ($w) => [$w->id => $w->name()])->all(),
            'methods' => \App\Modules\MasterData\Models\PaymentMethod::query()->active()->orderBy('code')->get()->mapWithKeys(fn ($m) => [$m->id => (app()->getLocale() === 'bn' ? ($m->name_bn ?: $m->name_en) : $m->name_en) ?: $m->code])->all(),
        ] : null];
    }

    public function schedule(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'technician_id' => ['required', 'integer'],
            'address' => ['required', 'string', 'max:500'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'scheduled_at' => ['required', 'date', 'after_or_equal:today'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:720'],
            'purpose' => ['nullable', 'string', 'max:300'],
            'emergency' => ['nullable', 'boolean'], // ⭐ ফাঁক ১২৩
            'helper_technician_id' => ['nullable', 'integer'], // ⭐ ফাঁক ৩২৯
        ]);
        $this->field->schedule($job, $data);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.visit_planned'));
    }

    public function start(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate(['eta_minutes' => ['nullable', 'integer', 'min:5', 'max:240']]); // ⭐ ফাঁক ২৫৮
        $this->field->start($visit);
        // ⭐ ফাঁক ২৫৮ — "পথে" — গ্রাহককে SMS, কত মিনিটে পৌঁছাবেন (সেটিং `service.field.on_way_sms`, ডিফল্ট বন্ধ);
        //   কাজের SMS-এর একই পথ ([[JobWorkflow::text()]]: ফোন, ভাষা, অগ্রগতির SMS-এর সুইচ)
        if ((bool) app(\App\Core\Services\SettingsService::class)->get('service.field.on_way_sms', false) && $visit->job !== null) {
            $eta = isset($data['eta_minutes']) ? (int) $data['eta_minutes'] : null;
            app(\App\Modules\Service\Services\JobWorkflow::class)->text($visit->job,
                $eta === null ? 'service::notify.on_way_sms' : 'service::notify.on_way_sms_eta',
                ['tech' => (string) ($visit->technician?->name() ?? ''), 'eta' => (string) $eta]);
        }

        // ⭐ ফাঁক ৭৮ — হাতের পর্দা থেকে "পথে" চাপলে সেখানেই ফেরা
        return $request->input('from') === 'my'
            ? redirect()->route('service.my.index')->with('saved', __('service::message.visit_started'))
            : $this->back($visit, 'visit_started');
    }

    public function arrive(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate(['lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'safety' => ['nullable', 'array', 'max:15'], 'hazard_note' => ['nullable', 'string', 'max:300']]); // ⭐ ফাঁক ৩২৮
        $this->field->arrive($visit, isset($data['lat']) ? (string) $data['lat'] : null, isset($data['lng']) ? (string) $data['lng'] : null,
            (array) ($data['safety'] ?? []), $data['hazard_note'] ?? null);

        return $this->back($visit, 'visit_arrived');
    }

    public function finish(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate([
            'work_done' => ['required', 'string', 'max:2000'],
            'signer_name' => ['required', 'string', 'max:120'],
            'signature' => ['required', 'string', 'max:'.FieldService::SIGNATURE_MAX],
            'checks' => ['nullable', 'array', 'max:20'], // ⭐ ফাঁক ৬৮
            'checks.*' => ['nullable', 'string', 'in:'.implode(',', JobCard::CHECK_RESULTS)],
            'checklist_hash' => ['nullable', 'string', 'max:64'],
            'visit_rating' => ['nullable', 'integer', 'between:1,5'], // ⭐ ফাঁক ৩৪৪
            'visit_comment' => ['nullable', 'string', 'max:300'],
        ]);
        $this->field->finish($visit, $data['work_done'], $data['signer_name'], $data['signature'], (array) ($data['checks'] ?? []), $data['checklist_hash'] ?? null);
        if (isset($data['visit_rating'])) {
            $visit->refresh()->forceFill(['visit_rating' => (int) $data['visit_rating'], 'visit_comment' => $data['visit_comment'] ?? null])->save();
            $this->tellLowRating($visit); // ⭐ ফাঁক ৩৪৭
        }

        return $this->back($visit, 'visit_done');
    }

    /**
     * ⭐ ফাঁক ২৩২ — শেষ বা ব্যর্থ ভিজিট থেকে আবার যাওয়া: আগের ভিজিটের টেকনিশিয়ান, ঠিকানা, ফোন, সময়ের দৈর্ঘ্য নিয়ে নতুন ভিজিট
     *   ([[FieldService::schedule()]] — কাজ খোলা থাকতে হবে, টেকনিশিয়ানের সময়ের নিয়ম সেখানেই); কারণটা উদ্দেশ্যে লেখা থাকে।
     */
    public function revisit(Request $request, FieldVisit $visit): RedirectResponse
    {
        abort_unless(in_array($visit->state, [FieldVisit::DONE, FieldVisit::FAILED], true) && $visit->job !== null, 422);
        $data = $request->validate([
            'scheduled_at' => ['required', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'min:3', 'max:250'],
        ]);
        $new = $this->field->schedule($visit->job, [
            'technician_id' => $visit->technician_id,
            'address' => $visit->address,
            'contact_phone' => $visit->contact_phone,
            'scheduled_at' => $data['scheduled_at'],
            'duration_minutes' => $visit->duration_minutes,
            'purpose' => __('service::field.revisit_purpose', ['reason' => $data['reason']]),
        ]);
        $new->forceFill(['revisit_of_id' => $visit->id])->save();

        return redirect()->route('service.field.show', ['visit' => $new->id])->with('saved', __('service::message.revisit_booked'));
    }

    /** ⭐ ফাঁক ২৭০ — দিনের পথে কত নম্বর (খালি = ক্রম নেই); কেবল খোলা ভিজিট */
    public function stop(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate(['stop_no' => ['nullable', 'integer', 'min:1', 'max:50']]);
        abort_unless($visit->isOpen(), 422);
        $visit->forceFill(['stop_no' => isset($data['stop_no']) ? (int) $data['stop_no'] : null])->save();

        return redirect()->route('service.field.day_sheet', ['date' => $visit->scheduled_at->toDateString()])->with('saved', __('service::message.stop_saved'));
    }

    /**
     * ⭐ ফাঁক ৩০৬ — ভিজিট অন্য সময়ে (ServiceTitan-এর "reschedule"): কেবল রওনা না দেওয়া ভিজিট; নতুন সময় আজ বা পরে, কারণ লাগে;
     *   কতবার সরল গোনা হয়, পথের ক্রম মোছে (নতুন দিনের ক্রম আলাদা)। কাজের খাতায় ঘটনা।
     */
    public function reschedule(Request $request, FieldVisit $visit): RedirectResponse
    {
        abort_unless($visit->state === FieldVisit::PLANNED, 422);
        $data = $request->validate(['scheduled_at' => ['required', 'date', 'after_or_equal:today'], 'reschedule_reason' => ['required', 'string', 'max:200']]);
        $old = $visit->scheduled_at;
        $visit->forceFill(['scheduled_at' => $data['scheduled_at'], 'reschedule_count' => (int) $visit->reschedule_count + 1,
            'reschedule_reason' => $data['reschedule_reason'], 'stop_no' => null])->save();
        if ($visit->job !== null) {
            \App\Modules\Service\Models\JobEvent::query()->create(['job_card_id' => $visit->job_card_id, 'from_state' => $visit->job->status, 'to_state' => $visit->job->status,
                'user_id' => $request->user()?->id, 'happened_at' => now(),
                'note' => mb_substr((string) __('service::field.visit_moved_note', ['from' => $old?->format('d/m/Y H:i') ?? '—', 'to' => $visit->scheduled_at->format('d/m/Y H:i'), 'why' => $data['reschedule_reason']]), 0, 300)]);
        }

        return $this->back($visit, 'visit_moved');
    }

    /** ⭐ ফাঁক ২৩১ — শেষ হওয়া ভিজিটের যাওয়া-আসা: মিনিট আর কিলোমিটার (দশমিকে এক ঘর, লেখা হিসেবে রাখা) */
    public function travel(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate([
            'travel_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'travel_km' => ['nullable', 'regex:/^\d{1,5}(\.\d)?$/'],
            // ⭐ ফাঁক ২৭৯ — পথের খরচ (টোল/পার্কিং/ভাড়া), টাকা লেখা হিসেবে; থাকলে কী বাবদ লাগবে
            'trip_expense' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'trip_expense_note' => ['nullable', 'required_with:trip_expense', 'string', 'max:150'],
        ]);
        $cost = ($data['trip_expense'] ?? '') === '' || bccomp((string) $data['trip_expense'], '0', 2) === 0 ? null : (string) $data['trip_expense'];
        $visit->forceFill(['travel_minutes' => (int) $data['travel_minutes'], 'travel_km' => ($data['travel_km'] ?? '') === '' ? null : (string) $data['travel_km'],
            'trip_expense' => $cost, 'trip_expense_note' => $cost === null ? null : ($data['trip_expense_note'] ?? null)])->save();

        return $this->back($visit, 'travel_saved');
    }

    /** ⭐ ফাঁক ৭৭ — বাসাতেই বিল আর টাকা ([[JobBilling::collectAtVisit()]]); ভিজিটের কাজের চাবি + কাজের বিলের চাবি দুটোই */
    public function collect(Request $request, FieldVisit $visit, \App\Modules\Service\Services\JobBilling $billing): RedirectResponse
    {
        $this->authorize('bill', $visit->job);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($visit->job === null ? [] : app(\App\Modules\Service\Services\JobParts::class)->collectWarehouses($visit->job, $visit)->pluck('id')->all())],
            'paid' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'payment_method_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(\App\Modules\MasterData\Models\PaymentMethod::query()->active()->pluck('id')->all())],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
        $invoice = $billing->collectAtVisit($visit, (int) $data['warehouse_id'], (string) $data['paid'],
            isset($data['payment_method_id']) ? (int) $data['payment_method_id'] : null, $data['reference'] ?? null);

        return redirect()->route('service.field.show', ['visit' => $visit->id])
            ->with('saved', __('service::message.paid_at_visit_done', ['no' => $invoice->document_no]));
    }

    /** ⭐ ফাঁক ৬৮ — ভিজিটের আগে/পরের ছবি, কাজের কাগজে (কাজের পাতার কাগজের তালিকায় দেখা যায়); কেবল পৌঁছানোর পরে */
    public function photo(Request $request, FieldVisit $visit, \App\Core\Engines\Attachment\AttachmentEngine $attachments, \App\Core\Engines\Drill\DrillResolver $drill): RedirectResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'image', 'max:10240'],
            'when' => ['required', 'in:before,after'],
        ]);
        abort_unless($visit->state === FieldVisit::ARRIVED, 422);
        $stored = $attachments->store(file: $request->file('photo'), module: (string) $drill->moduleFor(JobCard::drillSourceType()),
            entity: JobCard::drillSourceType(), entityId: (int) $visit->job_card_id);
        \App\Models\Attachment::query()->whereKey($stored->id)
            ->update(['original_name' => mb_substr(FieldService::photoPrefix($visit, $data['when']).$stored->original_name, 0, 250)]);
        $this->field->keepPhoto($visit, $data['when'], (int) $stored->id);

        return $this->back($visit, 'photo_kept');
    }

    public function fail(Request $request, FieldVisit $visit): RedirectResponse
    {
        // ⭐ ফাঁক ৩৫০ — "বাড়িতে নেই / ঢোকা গেল না" বললে দরজার ছবি লাগবে (সেটিং; ServiceTitan/Salesforce FSM-এর "proof of visit")
        $proof = (bool) app(\App\Core\Services\SettingsService::class)->get('service.field.no_access_photo', false);
        $data = $request->validate(['fail_reason' => ['required', 'string', 'max:300'], 'customer_fault' => ['nullable', 'boolean'],
            'fail_code' => ['nullable', 'string', \Illuminate\Validation\Rule::in(FieldVisit::FAIL_CODES)], // ⭐ ফাঁক ৩০৭
            'proof_photo' => [$proof ? 'required_if:fail_code,not_home,no_access' : 'nullable', 'nullable', 'image', 'max:10240']]);
        $this->field->fail($visit, $data['fail_reason'], false, (bool) ($data['customer_fault'] ?? false));
        FieldVisit::query()->find($visit->id)?->forceFill(['fail_code' => $data['fail_code'] ?? null])->save();
        if ($request->hasFile('proof_photo')) {
            $drill = app(\App\Core\Engines\Drill\DrillResolver::class);
            $stored = app(\App\Core\Engines\Attachment\AttachmentEngine::class)->store(file: $request->file('proof_photo'), module: (string) $drill->moduleFor(JobCard::drillSourceType()),
                entity: JobCard::drillSourceType(), entityId: (int) $visit->job_card_id);
            \App\Models\Attachment::query()->whereKey($stored->id)
                ->update(['original_name' => mb_substr(FieldService::photoPrefix($visit, 'proof').$stored->original_name, 0, 250)]);
            $this->field->keepPhoto($visit, 'proof', (int) $stored->id);
        }

        return $this->back($visit, 'visit_failed');
    }

    public function cancel(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate(['fail_reason' => ['required', 'string', 'max:300'], 'customer_fault' => ['nullable', 'boolean'],
            'fail_code' => ['nullable', 'string', \Illuminate\Validation\Rule::in(FieldVisit::FAIL_CODES)]]); // ⭐ ফাঁক ৩০৭
        $this->field->fail($visit, $data['fail_reason'], true, (bool) ($data['customer_fault'] ?? false));
        FieldVisit::query()->find($visit->id)?->forceFill(['fail_code' => $data['fail_code'] ?? null])->save();

        return $this->back($visit, 'visit_cancelled');
    }

    private function back(FieldVisit $visit, string $message): RedirectResponse
    {
        return redirect()->route('service.field.show', ['visit' => $visit->id])->with('saved', __('service::message.'.$message));
    }

    /**
     * ⭐ ফাঁক ৩৪৭ — কম রেটিং-এর খবর (ServiceTitan/Zoho FSM-এর "detractor alert"): রেটিং সেটিং-এর সীমা বা তার নিচে হলে
     *   মাঠের ব্যবস্থাপকদের সাথে সাথে জানানো — কাজ, টেকনিশিয়ান, রেটিং, মন্তব্য। সীমা ০ = বন্ধ।
     */
    private function tellLowRating(FieldVisit $visit): void
    {
        $limit = (int) app(\App\Core\Services\SettingsService::class)->get('service.field.low_rating_notice', 0);
        if ($limit < 1 || $visit->visit_rating === null || (int) $visit->visit_rating > $limit) {
            return;
        }
        $visit->loadMissing(['job', 'technician.user']);
        $notify = app(\App\Core\Services\NotificationService::class);
        $title = (string) __('service::notify.low_rating_title', ['rating' => (int) $visit->visit_rating, 'job' => (string) ($visit->job?->document_no ?? ''), 'tech' => (string) ($visit->technician?->name() ?? '')]);
        $body = (string) ($visit->visit_comment ?? '');
        \App\Models\User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey(\App\Core\Support\CompanyContext::id()))->get()
            ->filter(fn (\App\Models\User $u): bool => $u->can('service.field.manage'))
            ->each(function (\App\Models\User $u) use ($notify, $title, $body, $visit): void {
                try {
                    $notify->send($u, 'service.low_rating', $title, $body, route('service.field.show', ['visit' => $visit->id]), priority: 'high', key: 'svc-rating:'.$visit->id);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
    }

    /** ⭐ ফাঁক ৩৫৮ — অফিসের টীকা লেখা বা মোছা (যেকোনো অবস্থায়; গ্রাহকের রিপোর্টে যায় না) */
    public function internalNote(Request $request, FieldVisit $visit): RedirectResponse
    {
        $data = $request->validate(['internal_note' => ['nullable', 'string', 'max:500']]);
        $visit->forceFill(['internal_note' => ($data['internal_note'] ?? '') === '' ? null : $data['internal_note']])->save();

        return $this->back($visit, 'internal_note_saved');
    }
}
