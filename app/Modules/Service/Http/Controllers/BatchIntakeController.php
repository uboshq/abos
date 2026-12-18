<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Modules\Inventory\Support\Imei;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobCardService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫ (১৯ ডিসেম্বর ২০২৬) — প্রতিষ্ঠানের গ্রাহকের অনেক যন্ত্র একসাথে জমা (RepairDesk / Zoho FSM-এর
 *   "bulk / multi-device intake")। ⛔ আগে অফিসের ২০টা ফোন মানে ২০ বার পুরো ফর্ম — গ্রাহক, ফোন, শর্ত বারবার।
 *
 * ⓘ নতুন নিয়ম নেই: প্রতিটা যন্ত্র আলাদা জব কার্ড, সেই [[JobCardService::receive()]] দিয়েই (ওয়ারেন্টি যাচাই, নম্বর, গ্রাহক মেলানো)।
 *   সবগুলো এক দলের নামে বাঁধা (`source` = batch, `source_ref` = দলের কোড) — দলের পাতায় একসাথে দেখা যায়।
 *   ⛔ সব যন্ত্র একসাথে জমা, নয়তো একটাও নয় (একটা ভুল হলে বাকিরাও ফেরে, যাতে অর্ধেক জমা হয়ে না থাকে)।
 */
class BatchIntakeController extends Controller implements HasMiddleware
{
    public const MAX_ROWS = 30;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:create,'.JobCard::class, only: ['create', 'store']),
            new Middleware('can:viewAny,'.JobCard::class, only: ['show', 'handover']),
        ];
    }

    public function create(Request $request, SettingsService $settings): View
    {
        $own = trim((string) $settings->get('service.terms', ''));

        return view('service::batch.form', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => max(5, min(self::MAX_ROWS, count((array) old('devices', [])))),
            'terms' => $own !== '' ? $own : (string) __('service::message.default_terms'),
            'signRequired' => (bool) $settings->get('service.intake_signature', false), // ⭐ ফাঁক ৬৬গ
        ]);
    }

    public function store(Request $request, JobCardService $service): RedirectResponse
    {
        // ⓘ পুরো ফাঁকা সারি ফেলে দেওয়া — ফর্মে বাড়তি সারি থাকে
        $devices = collect((array) $request->input('devices', []))
            ->map(fn ($d) => is_array($d) ? array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $d) : [])
            ->map(function (array $d) {
                foreach (['imei1', 'imei2'] as $k) {
                    $d[$k] = isset($d[$k]) && is_string($d[$k]) ? preg_replace('/\s+/', '', $d[$k]) : ($d[$k] ?? null);
                }

                return $d;
            })
            ->filter(fn (array $d) => collect(['brand', 'model', 'imei1', 'serial_no', 'problem'])->contains(fn ($k) => ($d[$k] ?? null) !== null))
            ->values()->all();
        $request->merge(['devices' => $devices]);

        $imei = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && preg_match('/^\d{15}$/', $value) === 1 && ! Imei::valid($value)) {
                $fail(__('service::validation.imei_check_digit'));
            }
        };
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:200'],
            'customer_phone' => ['required', 'string', 'max:30', 'regex:/^[+0-9০-৯ \-]{6,30}$/u'],
            'promised_on' => ['nullable', 'date', 'after_or_equal:today'],
            'terms_accepted' => ['accepted'],
            // ⭐ ফাঁক ৪৩ (abos-64) — দলের জমাতেও ডেটার কথা, সব যন্ত্রে একই উত্তর
            'data_backup' => [(bool) app(\App\Core\Services\SettingsService::class)->get('service.data_consent', true) ? 'required' : 'nullable', Rule::in(JobCard::DATA_BACKUP)],
            'devices' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'devices.*.device_type' => ['required', Rule::in(JobCard::DEVICE_TYPES)],
            'devices.*.brand' => ['nullable', 'string', 'max:80'],
            'devices.*.model' => ['nullable', 'string', 'max:120'],
            'devices.*.imei1' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]{8,20}$/', $imei, 'distinct'],
            'devices.*.serial_no' => ['nullable', 'string', 'max:80', 'distinct'],
            'devices.*.problem' => ['required', 'string', 'max:2000'],
            'duplicate_ok' => ['nullable', 'boolean'],
            'sms_locale' => ['nullable', Rule::in(JobCard::SMS_LOCALES)], // ⭐ ফাঁক ৫৪ (abos-64)
            // ⭐ ফাঁক ৬৬গ — দলের জমাতেও জমার সই (সেটিং চালু থাকলে বাধ্যতামূলক; আগে দলের পথে সই ছাড়াই হয়ে যেত) আর সইয়ের সাথে আগাম সীমা
            'intake_signature' => [(bool) app(\App\Core\Services\SettingsService::class)->get('service.intake_signature', false) ? 'required' : 'nullable',
                'required_with:preapproved_limit', 'string', 'max:'.\App\Modules\Service\Services\FieldService::SIGNATURE_MAX,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && $value !== '' && ! \App\Modules\Service\Services\FieldService::isSignature($value)) {
                        $fail(__('service::validation.signature_needed'));
                    }
                }],
            'intake_signer' => ['nullable', 'string', 'max:120'],
            'preapproved_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ], [], ['devices' => __('service::field.batch_devices')]);

        // ⛔ ফাঁক ৬৭-এর ঘর (CRM-এর রিভিউ) — দলের ফর্মে যন্ত্রের ধরনের নিজস্ব ঘর নেই; দরকারি ঘর থাকা ধরন দলে নয়, একা জমা (স্পষ্ট বার্তা)
        $form = app(\App\Modules\Service\Services\JobFields::class)->forForm();
        $needs = [];
        foreach ($data['devices'] as $i => $d) {
            if (($form[$d['device_type']] ?? collect())->contains(fn ($f) => (bool) $f->is_required)) {
                $needs['devices.'.$i.'.device_type'] = __('service::validation.batch_type_has_fields', ['type' => __('service::field.device_type_is.'.$d['device_type'])]);
            }
        }
        if ($needs !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($needs);
        }

        // ⭐ ফাঁক ১১২ — দলের জমাতেও আটকানো তালিকা ("তবুও নিন" দিয়েও নয়)
        $blockedErrors = [];
        foreach ($data['devices'] as $i => $d) {
            $hit = \App\Modules\Service\Models\BlockedDevice::matching([$d['imei1'] ?? null, $d['serial_no'] ?? null]);
            if ($hit !== null) {
                $blockedErrors['devices.'.$i.'.'.(($d['imei1'] ?? null) !== null ? 'imei1' : 'serial_no')] = __('service::validation.device_blocked',
                    ['reason' => __('service::field.blocked_reason_is.'.$hit->reason)]);
            }
        }
        if ($blockedErrors !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($blockedErrors);
        }

        // ⭐ ফাঁক ৩০ (abos-64) — দলের জমাতেও একই পাহারা: কোনো যন্ত্রের খোলা কাজ থাকলে থামা, "তবুও নিন" টিকে এগোনো
        if (! $request->boolean('duplicate_ok')) {
            $errors = [];
            foreach ($data['devices'] as $i => $d) {
                $open = JobCard::openWithCodes([$d['imei1'] ?? null, $d['serial_no'] ?? null]);
                if ($open !== null) {
                    $errors['devices.'.$i.'.'.(($d['imei1'] ?? null) !== null ? 'imei1' : 'serial_no')] = __('service::validation.device_already_open',
                        ['no' => $open->document_no, 'state' => __('service::field.state_is.'.$open->status)]);
                }
            }
            if ($errors !== []) {
                throw \Illuminate\Validation\ValidationException::withMessages($errors + ['duplicate_ok' => __('service::validation.device_already_open_hint')]);
            }
        }

        $ref = 'B'.now()->format('ymdHis').strtoupper(Str::random(3));
        $jobs = DB::transaction(function () use ($data, $service, $ref): array {
            $made = [];
            foreach ($data['devices'] as $d) {
                $made[] = $service->receive([
                    'customer_name' => $data['customer_name'], 'customer_phone' => $data['customer_phone'],
                    'promised_on' => $data['promised_on'] ?? null, 'terms_accepted' => true, 'data_backup' => $data['data_backup'] ?? null,
                    'device_type' => $d['device_type'], 'brand' => $d['brand'] ?? null, 'model' => $d['model'] ?? null,
                    'imei1' => $d['imei1'] ?? null, 'serial_no' => $d['serial_no'] ?? null, 'problem' => $d['problem'],
                    'accessories' => [], 'conditions' => [], 'pre_checks' => [],
                    'source' => JobCard::FROM_BATCH, 'source_ref' => $ref, 'sms_locale' => $data['sms_locale'] ?? null,
                    'intake_signature' => $data['intake_signature'] ?? null, 'intake_signer' => $data['intake_signer'] ?? null,
                    'preapproved_limit' => $data['preapproved_limit'] ?? null, // ⓘ প্রতিটা যন্ত্রে আলাদা করে খাটে
                ]);
            }

            return $made;
        });
        $service->tellTheBatch($data['customer_phone'], count($jobs), $jobs[0]->document_no, $jobs[count($jobs) - 1]->document_no, $data['sms_locale'] ?? null, $jobs[0]);

        return redirect()->route('service.batch.show', ['ref' => $ref])
            ->with('saved', __('service::message.batch_received', ['count' => count($data['devices'])]));
    }

    public function show(Request $request, string $ref): View
    {
        abort_unless(preg_match('/^B[0-9A-Z]{6,20}$/', $ref) === 1, 404);
        $jobs = JobCard::query()->where('source', JobCard::FROM_BATCH)->where('source_ref', $ref)->orderBy('id')->get();
        abort_if($jobs->isEmpty(), 404);

        return view('service::batch.show', ['menu' => $this->menu->forUser($request->user()), 'ref' => $ref, 'jobs' => $jobs]);
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৪০ — দলের প্রস্তুত যন্ত্রগুলো একসাথে হাতে দেওয়া (প্রতিষ্ঠানের লোক একবারে নিতে আসেন)।
     *   ⓘ নিয়ম নতুন নয়: প্রতিটা কার্ড সেই [[JobBilling::deliver()]] দিয়েই — বিল শোধ, নেওয়ার কোড, পাসকোড মোছা সব আগের মতো।
     *   ⓘ নেওয়ার কোড চালু থাকলে একেক যন্ত্রের একেক কোড — একসাথে দিলে চাবিওয়ালার পথ (override), টীকায় কারণ বাধ্যতামূলক।
     *   ⛔ সব বাছা যন্ত্র একসাথে, নয়তো একটাও নয় — একটায় আটকালে কোন কার্ডে কেন, সেটা বলে ফেরে।
     */
    public function handover(Request $request, string $ref, \App\Modules\Service\Services\JobBilling $billing): RedirectResponse
    {
        abort_unless(preg_match('/^B[0-9A-Z]{6,20}$/', $ref) === 1, 404);
        $data = $request->validate([
            'jobs' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'jobs.*' => ['integer'],
            'collected_by' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300'],
            // ⭐ ফাঁক ১০১ (abos-64) — দলের একটাই সই, সব কার্ডে
            'handover_signature' => ['nullable', 'string', 'max:'.\App\Modules\Service\Services\FieldService::SIGNATURE_MAX],
            // ⭐ abos-64 — প্রতিটা কার্ডের সাথের জিনিস ফেরতের টিক (ফাঁক ৩১-এর যাচাই দলেও চলে)
            'returned' => ['nullable', 'array'],
            'returned.*' => ['nullable', 'array'],
            'returned.*.*' => [Rule::in(JobCard::ACCESSORIES)],
            // ⓘ abos-64 — কার্ড ধরে আলাদা টীকা (কোন কার্ডে কী কম গেল); না থাকলে সাধারণ টীকা
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string', 'max:300'],
            // ⭐ ফাঁক ১৭০ (abos-64) — হাতে দেওয়ার যাচাই দলেও: একবার টিক, সব কার্ডে; পর্দা সবসময় পাঠায় (null নয়)
            'handover_checks' => ['nullable', 'array', 'max:20'],
            'handover_checks.*' => ['integer', 'min:0', 'max:19'],
            'handover_checks_hash' => ['nullable', 'string', 'size:64'],
        ]);
        $jobs = JobCard::query()->where('source', JobCard::FROM_BATCH)->where('source_ref', $ref)
            ->whereKey(array_map('intval', $data['jobs']))->orderBy('id')->get();
        abort_if($jobs->count() !== count(array_unique(array_map('intval', $data['jobs']))), 404);

        \Illuminate\Support\Facades\DB::transaction(function () use ($jobs, $data, $billing, $request): void {
            foreach ($jobs as $job) {
                if (! ($request->user()?->can('bill', $job) ?? false)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['jobs' => __('service::validation.batch_not_ready', ['no' => $job->document_no])]);
                }
                try {
                    $own = trim((string) ($data['notes'][$job->id] ?? ''));
                    $billing->deliver($job, $data['collected_by'] ?? null, $own !== '' ? $own : ($data['note'] ?? null), null, $job->pickup_code_hash !== null,
                        array_values((array) ($data['returned'][$job->id] ?? [])), // ⛔ null নয় — নইলে জিনিসের যাচাই বাদ পড়ত
                        signature: ($data['handover_signature'] ?? '') === '' ? null : (string) $data['handover_signature'],
                        handoverChecks: array_values((array) ($data['handover_checks'] ?? [])), checksHash: $data['handover_checks_hash'] ?? null);
                } catch (\Illuminate\Validation\ValidationException $e) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['jobs' => $job->document_no.': '.collect($e->errors())->flatten()->first()]);
                }
            }
        });

        return redirect()->route('service.batch.show', ['ref' => $ref])
            ->with('saved', __('service::message.batch_delivered', ['count' => $jobs->count()]));
    }
}
