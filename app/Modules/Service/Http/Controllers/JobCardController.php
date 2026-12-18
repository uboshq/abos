<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Concerns\SortsLists;
use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Http\Controllers\Controller;
use App\Modules\Service\Http\Requests\JobCardRequest;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobCardService;
use App\Modules\Service\Services\WarrantyCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ জব কার্ড — জমা নেওয়া, তালিকা, দেখা, স্লিপ আর ট্যাগ ছাপা (সার্ভিস ম্যানেজমেন্ট S2)।
 *
 * ⓘ ওয়ারেন্টি যাচাই সার্ভারে, পাতা ফেরত দিয়ে (`?code=`) — জাভাস্ক্রিপ্ট ছাড়াই চলে, আর CSP-র ঝামেলা নেই।
 */
class JobCardController extends Controller implements HasMiddleware
{
    use AuthorizesResource;
    use SortsLists;

    public function __construct(
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            ...static::resourcePermissions(JobCard::class, 'job'),
            new Middleware('can:view,job', only: ['slip', 'tag', 'report', 'history', 'wipeCertificate', 'warrantyCard', 'berLetter', 'quote']), // ⭐ ফাঁক ১১৬, ১২৬
            new Middleware('can:passcode,job', only: ['passcode']),
            new Middleware('can:viewAny,'.JobCard::class, only: ['export', 'scan']), // ⭐ ফাঁক ৯৭, ১০২ (স্ক্যান কাজ খোঁজে — তালিকা দেখার চাবি)
        ];
    }

    /**
     * ⭐ ফাঁক ৯৭ (১৯ ডিসেম্বর ২০২৬) — কাজের তালিকা CSV-তে (Excel খোলে), তালিকার একই খোঁজ, অবস্থা আর হেডারের শাখা মেনে;
     *   সর্বোচ্চ ১০,০০০ সারি; নামানোটা রপ্তানির খাতায় লেখা থাকে ([[ExportJournal]])।
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $rows = $this->filtered($request)->with(['technician.user', 'branch'])->orderByDesc('id')->limit(10000)->get();
        app(\App\Core\Services\ExportJournal::class)->wrote($rows->count());

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.'.$k),
                ['job_no', 'received_at', 'branch', 'status', 'customer_name', 'customer_phone', 'device', 'imei1', 'serial_no', 'technician', 'promised_on', 'quote_total', 'delivered_at']));
            foreach ($rows as $j) {
                // ⓘ = + - @ tab CR দিয়ে শুরু (আগের ফাঁকা বাদে) লেখা — কেবল অঙ্কের ফোন নম্বর বাদে (রিভিউ abos-64) — Excel-এ সূত্র হয়ে চলত — আগে একটা ' বসে (CSV injection)
                fputcsv($out, array_map(fn ($v): string => (preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 && preg_match('/^\+?[0-9 ]+$/', (string) $v) !== 1) ? "'".$v : (string) $v, [
                    $j->document_no, $j->received_at?->format('Y-m-d H:i'), $j->branch?->name(), __('service::field.state_is.'.$j->status),
                    $j->customer_name, $j->customer_phone, $j->deviceName(), $j->imei1, $j->serial_no, $j->technician?->name(),
                    $j->promised_on?->format('Y-m-d'), $j->quote_total, $j->delivered_at?->format('Y-m-d H:i'),
                ]));
            }
            fclose($out);
        }, 'service-jobs-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<JobCard> তালিকা আর রপ্তানির একই খোঁজ */
    private function filtered(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $state = (string) $request->query('state', '');

        return JobCard::query()
            ->when($state === 'open', fn ($q) => $q->whereIn('status', JobCard::OPEN_STATES))
            ->when($state === 'late', fn ($q) => $q->late()) // ⭐ ফাঁক ২৭
            ->when((string) $request->query('label') !== '', fn ($q) => $q->whereJsonContains('labels', (string) $request->query('label'))) // ⭐ ফাঁক ১৫৩
            ->when(in_array($state, JobCard::STATES, true), fn ($q) => $q->where('status', $state))
            ->when((string) $request->query('q') !== '', function ($q) use ($request) {
                $term = '%'.trim((string) $request->query('q')).'%';
                $q->where(fn ($w) => $w->where('document_no', 'like', $term)->orWhere('customer_name', 'like', $term)
                    ->orWhere('customer_phone', 'like', $term)->orWhere('imei1', 'like', $term)->orWhere('imei2', 'like', $term)
                    ->orWhere('serial_no', 'like', $term)->orWhere('model', 'like', $term)->orWhere('bin', 'like', $term)->orWhere('batch_ref', 'like', $term) // ⭐ ফাঁক ২৪০
                    ->orWhere('customer_po', 'like', $term) // ⭐ ফাঁক ২৩৩
                    // ⭐ ফাঁক ৮৮ — বসানো যন্ত্রাংশের সিরিয়াল দিয়েও
                    ->orWhereHas('lines', fn ($l) => $l->where('part_serial', 'like', $term)));
            });
    }

    public function index(Request $request): View
    {
        $query = $this->filtered($request);

        $sort = $this->applySort($query, $request, [
            'recent' => fn ($q) => $q->orderByDesc('id'),
            'express' => fn ($q) => $q->orderByDesc('express')->orderByRaw('promised_on is null')->orderBy('promised_on')->orderBy('id'), // ⭐ ফাঁক ৪৮
            'promised' => fn ($q) => $q->orderByRaw('promised_on is null')->orderBy('promised_on'),
        ]);

        return view('service::job.index', [
            'menu' => $this->menu->forUser($request->user()),
            'jobs' => $query->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'q' => $request->query('q'),
            'sort' => $sort,
            // ⭐ ফাঁক ৮২ — একসাথে টেকনিশিয়ান বসানোর তালিকা
            'technicians' => \App\Modules\Service\Models\Technician::query()->with('user')->where('is_active', true)->get()->sortBy(fn ($t) => $t->name())->values(),
            'sortOptions' => ['recent' => __('service::field.sort_recent'), 'promised' => __('service::field.sort_promised'), 'express' => __('service::field.sort_express')],
        ]);
    }

    /**
     * ⭐ ফাঁক ১০২ — বেঞ্চে ট্যাগের বারকোড স্ক্যান: জব নম্বর হুবহু মিললে সরাসরি কাজের পাতা; নইলে তালিকায় সেই খোঁজ।
     *   ⓘ দেখার শাখার দেয়াল কাজের নিজের প্রশ্নে; দেখার অনুমতি না থাকলে কাজের পাতা নিজেই আটকায়।
     */
    public function scan(Request $request): RedirectResponse
    {
        $code = mb_substr(trim((string) $request->query('code', '')), 0, 60);
        if ($code === '') {
            return redirect()->route('service.job.index');
        }
        $id = JobCard::query()->where('document_no', $code)->value('id');

        return $id !== null
            ? redirect()->route('service.job.show', ['job' => $id])
            : redirect()->route('service.job.index', ['q' => $code])->with('saved', __('service::message.scan_not_found', ['code' => $code]));
    }

    public function create(Request $request, WarrantyCheck $warranty, SettingsService $settings): View
    {
        $code = trim((string) $request->query('code', ''));
        $verdict = $code === '' ? null : $warranty->check($code);

        return view('service::job.form', [
            'menu' => $this->menu->forUser($request->user()),
            'code' => $code,
            'verdict' => $verdict,
            'terms' => $this->terms($settings),
            // ⭐ ফাঁক ২০ — জমার সই বাধ্যতামূলক কি না
            'signRequired' => (bool) $settings->get('service.intake_signature', false),
            'from' => $this->from($request),
        ]);
    }

    /**
     * ⭐ S6 ধাপ ৪ — অন্য মডিউল (CRM-এর টিকিট) থেকে খোলা: `?source=crm.ticket&source_ref=…&name=…&phone=…&problem=…`।
     * ⓘ কেবল ঘর ভরে দেয় — জমা নেওয়া আগের মতোই কাউন্টারের হাতে; অচেনা উৎস ফেলে দেওয়া।
     *
     * @return array{source: ?string, source_ref: ?string, name: ?string, phone: ?string, problem: ?string, device_type: ?string, brand: ?string, model: ?string, estimate: ?string}
     */
    private function from(Request $request): array
    {
        $source = in_array($request->query('source'), JobCard::SOURCES, true) ? (string) $request->query('source') : null;
        $text = fn (string $key, int $max) => is_string($v = $request->query($key)) ? mb_substr(trim($v), 0, $max) : null;

        return ['source' => $source, 'source_ref' => $source === null ? null : $text('source_ref', 60),
            'name' => $text('name', 200), 'phone' => $text('phone', 30), 'problem' => $text('problem', 2000),
            // ⭐ ফাঁক ৮৬ — এস্টিমেট থেকে: যন্ত্র আর আনুমানিক খরচও
            'device_type' => in_array($request->query('device_type'), JobCard::DEVICE_TYPES, true) ? (string) $request->query('device_type') : null,
            'brand' => $text('brand', 60), 'model' => $text('model', 120),
            'estimate' => is_numeric($request->query('estimate')) ? (string) $request->query('estimate') : null,
            // ⭐ ফাঁক ২৪০ — "এই গ্রাহকের আরেকটা যন্ত্র": দলের প্রথম কাজ
            'batch_of' => ctype_digit((string) $request->query('batch_of', '')) ? (int) $request->query('batch_of') : null,
            // ⭐ ফাঁক ২৪৩ — যন্ত্রের খাতা থেকে
            'equipment_id' => ctype_digit((string) $request->query('equipment_id', '')) ? (int) $request->query('equipment_id') : null];
    }

    public function store(JobCardRequest $request, JobCardService $service): RedirectResponse
    {
        $data = $request->validatedWithChecks();
        // ⭐ ফাঁক ১০০ — জমা আর ছবি এক লেনদেনে (abos-64): ছবি রাখা না গেলে কাজও হয় না, এতিম সারি থাকে না
        $job = \Illuminate\Support\Facades\DB::transaction(function () use ($service, $data, $request): JobCard {
            $job = $service->receive($data);
            // ⭐ ফাঁক ২৪০ — একই দলে: আগের কাজের দলের নম্বর (না থাকলে তার নিজের নম্বর, আর সেটা আগের কাজেও বসে)
            if (ctype_digit((string) $request->input('batch_of', '')) && ($lead = JobCard::query()->lockForUpdate()->find((int) $request->input('batch_of'))) !== null) {
                $ref = $lead->batch_ref ?: (string) $lead->document_no;
                if ($lead->batch_ref === null || $lead->batch_ref === '') {
                    $lead->forceFill(['batch_ref' => $ref])->save();
                }
                $job->forceFill(['batch_ref' => $ref])->save();
            }
            // ⭐ ফাঁক ২৪৩ — এই কোম্পানির চালু যন্ত্র হলেই জোড়া
            if (ctype_digit((string) $request->input('equipment_id', ''))
                && ($machine = \App\Modules\Service\Models\Equipment::query()->with('contract')->whereKey((int) $request->input('equipment_id'))->where('is_active', true)->first()) !== null) {
                // ⭐ ফাঁক ২৯৪ — যন্ত্র চালু চুক্তিতে থাকলে কাজও সেই চুক্তিতে (সিরিয়াল দিয়ে আগে বাঁধা না হলে; ServiceTitan-এর "entitlement check")
                $job->forceFill(['equipment_id' => (int) $machine->id] + ($job->contract_id === null && $machine->underContract() ? ['contract_id' => (int) $machine->contract_id] : []))->save();
            }
            $files = array_values(array_filter((array) $request->file('intake_photos', [])));
            if ($files !== []) {
                $engine = app(\App\Core\Engines\Attachment\AttachmentEngine::class);
                $module = (string) app(\App\Core\Engines\Drill\DrillResolver::class)->moduleFor(JobCard::drillSourceType());
                $ids = [];
                foreach ($files as $file) {
                    $ids[] = $engine->store(file: $file, module: $module, entity: JobCard::drillSourceType(), entityId: (int) $job->id)->id;
                }
                $job->forceFill(['intake_photo_ids' => $ids])->save();
            }

            return $job;
        });

        return redirect()->route('service.job.show', ['job' => $job->id])
            ->with('saved', __('service::message.received', ['no' => $job->document_no]));
    }

    public function show(Request $request, JobCard $job, \App\Modules\Service\Services\JobWorkflow $workflow): View
    {
        return view('service::job.show', [
            'menu' => $this->menu->forUser($request->user()),
            'job' => $job->load(['branch', 'receiver', 'piece.product', 'technician.user', 'lines', 'events.user', 'rma', 'invoice', 'trips', 'loanerIssues', 'fieldVisits.technician.user']),
            // ⭐ ফাঁক ৩০০ — এই গ্রাহকের কয়টা চালু যন্ত্র বসানো (একই ফোন)
            'customerMachines' => $job->customer_phone ? \App\Modules\Service\Models\Equipment::query()->where('is_active', true)->where('customer_phone', $job->customer_phone)->count() : 0,
            // ⭐ S6 — ধার দেওয়ার মতো লোনার
            'availableLoaners' => \App\Modules\Service\Models\Loaner::query()->where('status', \App\Modules\Service\Models\Loaner::AVAILABLE)
                ->orderBy('name')->pluck('name', 'id')->all(),
            // ⭐ ফাঁক ৪৯ — জামানত কোন টাকার খাতে আসে
            'moneyAccounts' => \App\Modules\Accounts\Models\Account::query()->whereIn('money_kind', \App\Modules\Accounts\Models\Account::MONEY_KINDS)
                ->where('is_group', false)->where('is_active', true)
                // ⓘ জবের শাখার টিল আর শাখাহীন (সব শাখার) খাত — অন্য শাখার টিলে নয় (abos-64)
                ->where(\App\Modules\Service\Services\JobLogistics::tillWall((int) $job->branch_id))
                ->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn'])
                ->mapWithKeys(fn ($a) => [$a->id => $a->code.' '.$a->name()])->all(),
            // ⭐ S4 — কাউন্টারে কত উঠবে ([[JobBilling]])
            // ⭐ S5 — দামের তালিকার যা এই যন্ত্রে খাটে
            'priceItems' => \App\Modules\Service\Models\PriceItem::query()->for($job)->with('part')->limit(40)->get(),
            // ⭐ S5 — গ্রাহকের খাতায় জমা আগাম (আদায় থেকে; বিলে কাউন্টার মেলায়)
            'advance' => $job->customer === null ? null : app(\App\Modules\Sales\Services\OrderStanding::class)->for($job->customer)['advance'],
            'billTotal' => app(\App\Modules\Service\Services\JobBilling::class)->total($job),
            'passcode' => session('service.passcode.'.$job->id),
            // ⭐ S3 — কাজের ধাপ: এখান থেকে কোথায় যাওয়া যায়, আর কাকে দেওয়া যায়
            'next' => $workflow->nextFor($job),
            // ⭐ ফাঁক ১১ — হাতে কত কাজ, দক্ষতা মেলে কিনা ([[Technician::choicesFor()]])
            'technicians' => \App\Modules\Service\Models\Technician::choicesFor($job),
            // ⭐ S4 — ব্র্যান্ডে পাঠানোর সময় পিস কোন গুদামে থাকবে
            'warehouses' => \App\Modules\Inventory\Models\Warehouse::query()->get()->mapWithKeys(fn ($w) => [$w->id => $w->name()])->all(),
        ]);
    }

    /** ⛔ পাসকোড একবার দেখানো — অডিটে "পাসকোড দেখা" লেখা হয়, সেশনে কেবল পরের পাতার জন্য (flash) */
    public function passcode(JobCard $job): RedirectResponse
    {
        $job->auditAction('passcode_viewed');

        return redirect()->route('service.job.show', ['job' => $job->id])
            ->with('service.passcode.'.$job->id, (string) $job->passcode);
    }

    /** ⓘ জব স্লিপ — গ্রাহকের কপি (A4/A5 বা রসিদ রোল); দুই কপি: গ্রাহক আর দোকান */
    public function slip(Request $request, JobCard $job, PrintEngine $print, SettingsService $settings): Response
    {
        $paper = PaperSize::chosen(PaperSize::fromQuery($request), (string) $settings->get('service.slip.paper', PaperSize::THERMAL_80));

        $pdf = $print->render(
            template: 'service::print.slip',
            // ⓘ sv24: স্লিপের মাথায় দোকানের নাম — $company না দিলে পাতা ভাঙত
            data: ['title' => __('service::doc.job').' '.$job->document_no, 'job' => $job->load('branch'), 'terms' => $this->terms($settings, $job),
                'company' => \App\Models\Company::query()->find($job->company_id)],
            paper: $paper,
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$job->document_no.'.pdf"']);
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৯ (১৮ ডিসেম্বর ২০২৬) — মেরামতের প্রতিবেদন, যন্ত্র হাতে দেওয়ার সময় (RepairDesk / Zoho FSM-এর "service report"):
     *   কী পাওয়া গেল, কী করা হলো, কোন যন্ত্রাংশ বদলাল, পরীক্ষার ফল আর কে পরীক্ষা করলেন, মেরামতের ওয়ারেন্টি কবে পর্যন্ত — আর গ্রাহকের
     *   "ঠিকঠাক বুঝে পেলাম" সই। ⓘ টাকার রসিদ কাউন্টারের বিল; এটা কাজের কাগজ। কাজ প্রস্তুত বা হাতে দেওয়া না হলে পাতা নেই (404)।
     */
    /** ⭐ ফাঁক ৫১ — গ্রাহকের জন্য কোটেশনের ছাপা পাতা; কোটেশন না থাকলে 404 */
    public function quote(Request $request, JobCard $job, PrintEngine $print, SettingsService $settings): Response
    {
        abort_unless((int) $job->quote_version > 0 && $job->quote_total !== null, 404);
        $paper = PaperSize::chosen(PaperSize::fromQuery($request), (string) $settings->get('service.slip.paper', PaperSize::THERMAL_80));

        $pdf = $print->render(
            template: 'service::print.quote',
            data: [
                'title' => __('service::field.quote_doc').' '.$job->document_no,
                'job' => $job->load(['branch', 'lines']),
                'validUntil' => app(\App\Modules\Service\Services\JobWorkflow::class)->quoteValidUntil($job),
            ],
            paper: $paper,
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$job->document_no.'-quote.pdf"']);
    }

    public function report(Request $request, JobCard $job, PrintEngine $print, SettingsService $settings): Response
    {
        abort_unless(in_array($job->status, [JobCard::READY, JobCard::DELIVERED], true), 404);
        $paper = PaperSize::chosen(PaperSize::fromQuery($request), (string) $settings->get('service.slip.paper', PaperSize::THERMAL_80));

        $pdf = $print->render(
            template: 'service::print.report',
            data: [
                'title' => __('service::field.repair_report').' '.$job->document_no,
                'job' => $job->load(['branch', 'lines', 'technician.user']),
                'tester' => $job->qc_by === null ? null : \App\Models\User::query()->whereKey($job->qc_by)->value('name'),
            ],
            paper: $paper,
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$job->document_no.'-report.pdf"']);
    }

    /** ⭐ ফাঁক ১১৬ — ডেটা মোছার সনদ (মোছা লেখা থাকলে) */
    public function wipeCertificate(Request $request, JobCard $job, PrintEngine $print): Response
    {
        abort_if($job->wipe_at === null, 404);
        $pdf = $print->render(
            template: 'service::print.wipe',
            data: [
                'title' => __('service::field.wipe_certificate').' '.$job->document_no,
                'job' => $job->load(['branch']),
                'by' => $job->wipe_by === null ? null : \App\Models\User::query()->whereKey($job->wipe_by)->value('name'),
            ],
            paper: PaperSize::chosen(PaperSize::fromQuery($request), PaperSize::A4),
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$job->document_no.'-wipe.pdf"']);
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১২৬ — মেরামতের ওয়ারেন্টি কার্ড (RepairShopr / Zoho FSM-এর "warranty certificate"): ফেরত দেওয়া কাজেই,
     *   যার ওয়ারেন্টির শেষ দিন আছে। কী কী সারানো হলো, শেষ দিন, শর্ত, আর QR — ট্র্যাক পাতায় ওয়ারেন্টি এখনো আছে কিনা।
     */
    /** ⭐ ফাঁক ১৫১ — মেরামত হয় না এমন যন্ত্রের চিঠি (বিমা/অফিসের জন্য); কারণ লেখা থাকলেই */
    public function berLetter(Request $request, JobCard $job, PrintEngine $print): Response
    {
        abort_if($job->outcome !== JobCard::UNREPAIRABLE || $job->ber_reason === null, 404);
        $pdf = $print->render(
            template: 'service::print.ber',
            data: ['title' => __('service::field.ber_letter').' '.$job->document_no, 'job' => $job->load(['branch', 'technician.user'])],
            paper: PaperSize::chosen(PaperSize::fromQuery($request), PaperSize::A4),
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$job->document_no.'-ber.pdf"']);
    }

    public function warrantyCard(Request $request, JobCard $job, PrintEngine $print, SettingsService $settings): Response
    {
        abort_if($job->status !== JobCard::DELIVERED || $job->repair_warranty_to === null, 404);
        $terms = trim((string) $settings->get('service.warranty_terms', ''));
        $pdf = $print->render(
            template: 'service::print.warranty',
            data: [
                'title' => __('service::field.warranty_card').' '.$job->document_no,
                'job' => $job->load(['branch']),
                'covered' => $job->lines()->whereIn('kind', [\App\Modules\Service\Models\QuoteLine::LABOUR, \App\Modules\Service\Models\QuoteLine::PART])
                    ->where(fn ($q) => $q->whereNull('customer_supplied')->orWhere('customer_supplied', false))
                    ->orderBy('line_no')->get(),
                'terms' => $terms !== '' ? array_values(array_filter(array_map('trim', preg_split('/\R/', $terms) ?: []))) : (array) __('service::field.warranty_terms_default'),
            ],
            paper: PaperSize::chosen(PaperSize::fromQuery($request), (string) $settings->get('service.slip.paper', PaperSize::THERMAL_80)),
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$job->document_no.'-warranty.pdf"']);
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৫৬ — গ্রাহকের জন্য কাজের ইতিহাসের ছাপা (গ্রাহক "কবে কী হলো" চাইলে, বা অভিযোগে)।
     *   ⓘ কেবল ধাপ বদল (একই ধাপের লেখা — যন্ত্রাংশ চাওয়া, শাখা বদল — বাদ), আর গ্রাহকের জন্য বাছা টীকা।
     */
    public function history(Request $request, JobCard $job, PrintEngine $print, SettingsService $settings): Response
    {
        $paper = PaperSize::chosen(PaperSize::fromQuery($request), (string) $settings->get('service.slip.paper', PaperSize::THERMAL_80));
        $events = $job->events()->whereColumn('to_state', '!=', 'from_state')->orderBy('happened_at')->orderBy('id')->get();

        // ⭐ abos-64 — `?for=customer`: গ্রাহকের SMS-এর ভাষায় ছাপা (কর্মীর পর্দার ভাষা পরে ফেরে)
        $was = app()->getLocale();
        if ($request->query('for') === 'customer' && $job->smsLocale() !== null) {
            app()->setLocale($job->smsLocale());
        }
        try {
            $pdf = $print->render(
                template: 'service::print.history',
                data: ['title' => __('service::field.job_history').' '.$job->document_no, 'job' => $job->load('branch'), 'events' => $events],
                paper: $paper,
            );
        } finally {
            app()->setLocale($was);
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$job->document_no.'-history.pdf"']);
    }

    /** ⓘ যন্ত্রের গায়ে লাগানোর ট্যাগ — লেবেল প্রিন্টারে এক স্টিকার: জব নম্বরের বারকোড আর অবস্থা দেখার QR */
    public function tag(Request $request, JobCard $job, PrintEngine $print, SettingsService $settings): Response
    {
        $paper = PaperSize::chosen(PaperSize::fromQuery($request), (string) $settings->get('service.tag.paper', 'label-50x30'));

        $pdf = $print->render(
            template: 'service::print.tag',
            data: ['title' => $job->document_no, 'job' => $job],
            paper: $paper,
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="tag-'.$job->document_no.'.pdf"']);
    }

    private function terms(SettingsService $settings, ?JobCard $job = null): string
    {
        $own = trim((string) $settings->get('service.terms', ''));

        $terms = $own !== '' ? $own : (string) __('service::message.default_terms');
        // ⭐ ফাঁক ৫৫ — রাখার খরচ চালু থাকলে জমার সময়েই স্লিপে লেখা থাকে
        $storage = app(\App\Modules\Service\Services\StorageFee::class)->notice(null, $job);

        return $storage === null ? $terms : $terms."\n".$storage;
    }
}
