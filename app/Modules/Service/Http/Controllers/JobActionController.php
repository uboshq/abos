<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/**
 * ⭐ জব কার্ডের কাজ — ধাপ বদল, টেকনিশিয়ান, প্রস্তাব, সম্মতি, আটকে থাকার কারণ, কাজের ঘড়ি (S3)।
 * ⓘ সব নিয়ম [[JobWorkflow]]-এ; এখানে কেবল অনুমতি, ফর্ম যাচাই আর ফেরার পথ।
 */
class JobActionController extends Controller implements HasMiddleware
{
    public function __construct(private readonly JobWorkflow $workflow) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:assign,job', only: ['helper', 'sublet', 'subletBack']), // ⭐ ফাঁক ১০৭, ১১১
            new Middleware('can:service.job.bill', only: ['goodwill']), // ⭐ ফাঁক ১৪৩
            new Middleware('can:update,job', only: ['ber', 'labels']), // ⭐ ফাঁক ১৫১, ১৫৩
            new Middleware('can:view,job', only: ['goodwill']),
            new Middleware('can:view,job', only: ['helperClock']),
            new Middleware('can:update,job', only: ['move', 'hold', 'clock', 'used', 'promise', 'smsLocale', 'comebackReason', 'bin', 'customerPo', 'specialOrder', 'wipe', 'progress', 'seal', 'battery', 'remote', 'resendReady']),
            new Middleware('can:view,job', only: ['note']), // ⭐ ফাঁক ৮৭ — দেখতে পারলেই নোট লেখা যায়
            new Middleware('can:purchase.requisition.create', only: ['specialOrder']), // ⭐ ফাঁক ৮৩
            new Middleware('can:assign,job', only: ['assign', 'transfer', 'express']),
            new Middleware('can:diagnose,job', only: ['quote']),
            new Middleware('can:consent,job', only: ['consent']),
        ];
    }

    /** ⭐ ফাঁক ৮৭ — কাজের ভেতরের নোট আর @উল্লেখ ([[JobWorkflow::note()]]) */
    public function note(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'max:300'],
            'mentions' => ['nullable', 'array', 'max:10'],
            'mentions.*' => ['integer'],
        ]);
        $this->workflow->note($job, $data['note'], array_values((array) ($data['mentions'] ?? [])));

        return $this->back($request, $job, __('service::message.note_saved'));
    }

    /** ⭐ ফাঁক ৮৩ — কাজ থেকেই ঘাটতির যন্ত্রাংশের বিশেষ অর্ডার (ক্রয়-চাহিদার খসড়া, [[JobParts::specialOrder()]]) */
    public function specialOrder(Request $request, JobCard $job, \App\Modules\Service\Services\JobParts $parts): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $pr = $parts->specialOrder($job, $data['note'] ?? null);

        return $this->back($request, $job, __('service::message.special_order_made', ['no' => $pr->document_no]));
    }

    /** ⭐ ফাঁক ১৪ — কোটেশনের যন্ত্রাংশের কয়টা সত্যিই লাগল ([[JobBilling::recordUse()]]) */
    public function used(Request $request, JobCard $job, \App\Modules\Service\Services\JobBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'used' => ['nullable', 'array'], 'used.*' => ['nullable', 'numeric', 'min:0'],
            // ⭐ ফাঁক ৪২ — পুরনো যন্ত্রাংশের কী হলো (বিলের পরেও লেখা যায়, হাতে দেওয়ার আগ পর্যন্ত)
            'old_part' => ['nullable', 'array'], 'old_part.*' => ['nullable', Rule::in(QuoteLine::OLD_PART)],
            // ⭐ ফাঁক ৮৮ — বসানো যন্ত্রাংশের সিরিয়াল আর সরবরাহকারীর ওয়ারেন্টি
            'part_serial' => ['nullable', 'array'], 'part_serial.*' => ['nullable', 'string', 'max:60'],
            'part_warranty_to' => ['nullable', 'array'], 'part_warranty_to.*' => ['nullable', 'date_format:Y-m-d'],
        ]);
        // ⓘ used ঘরগুলো পাঠানো হলে (বিলের পরে সেগুলো বন্ধ থাকে) — সব খালি = কোটেশনের পুরোটায় ফেরা (abos-64); বিলের পরে recordUse নিজেই থামায়
        if (array_key_exists('used', $data) && is_array($data['used'])) {
            $billing->recordUse($job, $data['used']);
        }
        if (($data['old_part'] ?? []) !== []) {
            $billing->recordOldParts($job, $data['old_part']);
        }
        if (($data['part_serial'] ?? []) !== [] || ($data['part_warranty_to'] ?? []) !== []) {
            $billing->recordSerials($job, $data['part_serial'] ?? [], $data['part_warranty_to'] ?? []);
        }

        return $this->back($request, $job, __('service::message.used_saved'));
    }

    public function move(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(JobCard::STATES)],
            'note' => ['nullable', 'string', 'max:300'],
            'outcome' => ['nullable', Rule::in(JobCard::OUTCOMES)],
            'qc_checks' => ['nullable', 'array'],
            'qc_checks.*' => [Rule::in(JobCard::CHECK_RESULTS)],
            'for_customer' => ['nullable', 'boolean'],
        ]);
        $this->workflow->move($job, $data['to'], $data['note'] ?? null, $data['outcome'] ?? null, $data['qc_checks'] ?? null, (bool) ($data['for_customer'] ?? false));

        return $this->back($request, $job, __('service::message.moved', ['state' => __('service::field.state_is.'.$data['to'])]));
    }

    public function assign(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['technician_id' => ['required', 'integer'], 'handoff_note' => ['nullable', 'string', 'max:250']]);
        $technician = Technician::query()->findOrFail($data['technician_id']);
        // ⭐ ফাঁক ১৮৭ — হাতবদলের টীকা (ServiceTitan-এর "reassign with note"): কাজ এক টেকনিশিয়ান থেকে আরেকজনের হাতে গেলে কী হয়েছে,
        //   কী বাকি — নতুনজন খবর পান; সেটিং `service.handoff_note_required` চালু থাকলে জমা-ধাপের পরের হাতবদলে টীকা ছাড়া নয়
        $before = $job->technician;
        $handoff = trim((string) ($data['handoff_note'] ?? ''));
        $isHandoff = $before !== null && (int) $before->id !== (int) $technician->id;
        if ($isHandoff && $handoff === '' && $job->status !== \App\Modules\Service\Models\JobCard::RECEIVED
            && (bool) app(\App\Core\Services\SettingsService::class)->get('service.handoff_note_required', false)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['handoff_note' => __('service::validation.handoff_note_needed')]);
        }
        $this->workflow->assign($job, $technician);
        if ($isHandoff && $handoff !== '') {
            $this->workflow->note($job->fresh(), __('service::message.handoff_note', ['from' => $before->name(), 'to' => $technician->name(), 'note' => $handoff]),
                array_filter([(int) $technician->user_id]));
        }

        return $this->back($request, $job, __('service::message.assigned', ['name' => $technician->name()]));
    }

    public function quote(Request $request, JobCard $job): RedirectResponse
    {
        // ⭐ ফাঁক ১৪৪ — তৈরি লেখা বাছলে রোগনির্ণয়ের শুরুতে বসে (তালিকার বাইরের লেখা নয়)
        $request->validate(['diagnosis_pick' => ['nullable', 'string', Rule::in(JobCard::canned('diagnosis'))]]);
        if (($pick = PhoneInput::posted($request, 'diagnosis_pick', '')) !== '') {
            $own = trim(PhoneInput::posted($request, 'diagnosis', ''));
            $request->merge(['diagnosis' => $own === '' || str_contains($own, $pick) ? ($own === '' ? $pick : $own) : $pick."\n".$own]);
        }
        $data = $request->validate([
            'diagnosis' => ['required', 'string', 'max:2000'],
            // ⭐ ফাঁক ৮০ — তালিকা থাকলে কোড বাছা বাধ্যতামূলক; তালিকার বাইরের কোড নয়
            'fault_code' => [JobCard::faultCodes() === [] ? 'nullable' : 'required', 'string', Rule::in(array_keys(JobCard::faultCodes()))],
            'diagnosis_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // ⭐ ফাঁক ১১০ — চেকলিস্ট; সেটিং service.diag.required চালু থাকলে প্রতিটা ঘরে ফল বাধ্যতামূলক ("পরীক্ষা হয়নি"-ও একটা ফল)
            'diag' => ['nullable', 'array'],
            // ⭐ ফাঁক ১২০ — ঝুঁকির টিক (কোটেশনের সাথে)
            'risks' => ['nullable', 'array'],
            'risks.*' => [Rule::in(JobCard::RISKS)],
            'diag.*' => ['nullable', Rule::in(JobCard::CHECK_RESULTS)],
            'lines' => ['nullable', 'array', 'max:30'],
            'lines.*.kind' => ['nullable', Rule::in([...QuoteLine::KINDS, QuoteLine::OWN_PART])],
            'lines.*.product_code' => ['nullable', 'string', 'max:60'],
            'lines.*.description' => ['nullable', 'string', 'max:200'],
            'lines.*.qty' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lines.*.price_item_id' => ['nullable', 'integer', Rule::in(PriceItem::query()->pluck('id')->all())],
            'lines.*.option_no' => ['nullable', 'integer', Rule::in(QuoteLine::OPTIONS)], // ⭐ ফাঁক ৬২
            // ⭐ S5 — দামের তালিকা থেকে বাছা কাজ; প্রতিটা থেকে মজুরির সারি, আর যন্ত্রাংশ থাকলে তার সারি
            'price_items' => ['nullable', 'array', 'max:20'],
            'price_items.*' => ['integer'],
        ]);

        // ⓘ ফাঁকা সারি বাদ — পর্দায় কয়েকটা খালি সারি থাকে; বর্ণনা বা দাম থাকলে সারিটা পূর্ণ হতে হবে
        $lines = [];
        foreach ($data['lines'] ?? [] as $i => $line) {
            if (trim((string) ($line['description'] ?? '')) === '' && ($line['unit_price'] ?? null) === null) {
                continue;
            }
            // ⭐ ফাঁক ৬৫ — গ্রাহকের আনা যন্ত্রাংশ: দাম শূন্য, মজুদের পণ্য নয়
            if (($line['kind'] ?? null) === QuoteLine::OWN_PART) {
                $line = [...$line, 'kind' => QuoteLine::PART, 'customer_supplied' => true, 'unit_price' => '0', 'product_code' => null];
                $request->merge(['lines' => array_replace($request->input('lines', []), [$i => $line])]);
            }
            $request->validate([
                "lines.$i.kind" => ['required'], "lines.$i.description" => ['required'],
                "lines.$i.qty" => ['required'], "lines.$i.unit_price" => ['required'],
            ]);
            $lines[] = $line;
        }

        $picked = PriceItem::query()->for($job)->with('part')->whereKey($data['price_items'] ?? [])->get();
        // ⭐ ফাঁক ১২২ — কাজ যাঁর হাতে, তাঁর গ্রেডের হারে মজুরি (সাধারণ বা কেউ না থাকলে তালিকার দামই)
        $hand = $job->technician_id !== null ? \App\Modules\Service\Models\Technician::query()->find($job->technician_id) : null;
        foreach ($picked as $item) {
            $rated = $hand?->ratePercent() > 100;
            $lines[] = ['kind' => QuoteLine::LABOUR, 'description' => $item->name.($rated ? ' ('.__('service::field.grade_is.'.$hand->grade).')' : ''), 'qty' => '1',
                'unit_price' => $hand !== null ? $hand->labourPrice((string) $item->labour_price) : (string) $item->labour_price, 'price_item_id' => $item->id];
            // ⭐ ফাঁক ৯৪ — মূল যন্ত্রাংশ আর কিটের বাকিগুলো, সংখ্যাসহ
            foreach ($item->partLines() as $p) {
                $lines[] = ['kind' => QuoteLine::PART, 'product_code' => $p['product']->code, 'description' => $p['product']->name(),
                    'qty' => $p['qty'], 'unit_price' => app(\App\Modules\Service\Services\PartsMarkup::class)->price($p['product']), 'price_item_id' => $item->id]; // ⭐ ফাঁক ১১৫
            }
        }

        $diag = [];
        $mustTick = (bool) app(\App\Core\Services\SettingsService::class)->get('service.diag.required', false);
        // ⓘ ফল পরীক্ষার নিজের লেখার hash ধরে (abos-64) — পাতা খোলার পরে তালিকা বদলালেও ফল ভুল পরীক্ষায় বসে না; অচেনা hash বাদ
        foreach ($job->diagChecklist() as $item) {
            $result = (string) ($data['diag'][md5($item)] ?? '');
            if ($result === '' && $mustTick) {
                throw \Illuminate\Validation\ValidationException::withMessages(['diag' => __('service::validation.diag_incomplete')]);
            }
            if ($result !== '') {
                $diag[$item] = $result;
            }
        }
        // ⓘ কোটেশন আর চেকলিস্ট এক লেনদেনে — একটা রইল আরেকটা হারাল, তা হয় না
        \Illuminate\Support\Facades\DB::transaction(function () use ($job, $data, $lines, $diag): void {
            $this->workflow->quote($job, $data['diagnosis'], isset($data['diagnosis_fee']) ? (string) $data['diagnosis_fee'] : null, $lines, $data['fault_code'] ?? null);
            if ($diag !== []) {
                $job->newQuery()->whereKey($job->id)->update(['diag_checks' => json_encode($diag, JSON_UNESCAPED_UNICODE)]);
            }
            // ⭐ ফাঁক ১২০ — প্রতিটা কোটেশনে ঝুঁকি নতুন করে (খালি = কোনো ঝুঁকি নেই); সংস্করণ বাড়ে বলে পুরনো "হ্যাঁ" এতে চলে না
            $risks = array_values(array_intersect(JobCard::RISKS, (array) ($data['risks'] ?? [])));
            $job->newQuery()->whereKey($job->id)->update(['risk_kinds' => $risks === [] ? null : json_encode($risks)]);
        });

        return $this->back($request, $job, __('service::message.quote_saved'));
    }

    public function consent(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'answer' => ['required', Rule::in(['yes', 'no'])],
            'via' => ['required', Rule::in(['phone', 'in_store'])],
            'option' => ['nullable', 'integer', Rule::in(QuoteLine::OPTIONS)], // ⭐ ফাঁক ৬২
            'note' => ['nullable', 'string', 'max:300'],
            'decline_code' => ['nullable', Rule::in(JobCard::DECLINE_CODES)], // ⭐ ফাঁক ২৬০
            'signer_name' => ['nullable', 'string', 'max:120'],
            'signature' => ['nullable', 'string', 'max:'.\App\Modules\Service\Services\FieldService::SIGNATURE_MAX],
        ]);
        $this->workflow->consent($job, $data['answer'] === 'yes', $data['via'], $data['note'] ?? null,
            ['name' => $data['signer_name'] ?? null, 'png' => $data['signature'] ?? null, 'ip' => $request->ip()], isset($data['option']) ? (int) $data['option'] : null);
        // ⭐ ফাঁক ২৬০ — "না"-র কারণ ("হ্যাঁ" হলে আগের কারণ মোছে)
        JobCard::acrossBranches()->find($job->id)?->forceFill(['decline_code' => $data['answer'] === 'no' ? ($data['decline_code'] ?? null) : null])->save();

        return $this->back($request, $job, __('service::message.consent_saved'));
    }

    public function hold(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['hold_reason' => ['nullable', 'string', 'max:200'], 'hold_until' => ['nullable', 'date']]); // ⭐ ফাঁক ১৯৫
        $this->workflow->hold($job, $data['hold_reason'] ?? null, $data['hold_until'] ?? null);

        return $this->back($request, $job, __('service::message.hold_saved'));
    }

    /** ⭐ ফাঁক ১৯৮ — "প্রস্তুত" খবর আবার ([[JobWorkflow::resendReady()]]) */
    public function resendReady(Request $request, JobCard $job): RedirectResponse
    {
        $this->workflow->resendReady($job);

        return $this->back($request, $job, __('service::message.ready_resent'));
    }

    /**
     * ⭐ ফাঁক ৪৮ — জমার পরে জরুরি করা বা সাধারণে ফেরানো (গ্রাহক পরে তাড়া দিলেন, বা ভুলে টিক পড়েছিল)।
     *   ⓘ বোর্ড আর টেকনিশিয়ানের পাতা এই চিহ্নেই আগে সাজায়; কে কখন বদলালেন অডিটে।
     */
    public function express(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['express' => ['required', 'boolean'], 'express_reason' => ['required', 'string', 'min:3', 'max:200']]);
        abort_unless($job->isOpen(), 422);
        $job->forceFill(['express' => (bool) $data['express']])->save();
        $job->auditAction($job->express ? 'made_express' : 'made_normal', $data['express_reason']);

        return $this->back($request, $job, __('service::message.express_saved'));
    }

    /** ⭐ ফাঁক ৩৮ — অন্য শাখার ওয়ার্কশপে ([[JobWorkflow::transfer()]]); পাঠানোর পরে কাজ নতুন শাখায়, তাই তালিকায় ফেরা */
    public function transfer(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'transfer_reason' => ['required', 'string', 'min:3', 'max:200'],
        ]);
        $this->workflow->transfer($job, (int) $data['branch_id'], $data['transfer_reason']);

        return redirect()->route('service.job.index')->with('saved', __('service::message.transfer_done', ['no' => $job->document_no]));
    }

    /** ⭐ ফাঁক ৫৪ (abos-64) — জমার পরে গ্রাহকের SMS-এর ভাষা বদল; খালি = পর্দার ভাষা */
    public function smsLocale(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['sms_locale' => ['nullable', Rule::in(JobCard::SMS_LOCALES)]]);
        abort_unless($job->isOpen(), 422);
        $job->forceFill(['sms_locale' => $data['sms_locale'] ?? null])->save();

        return $this->back($request, $job, __('service::message.sms_locale_saved'));
    }

    /** ⭐ ফাঁক ২৬ — দেওয়ার তারিখ বদল ([[JobWorkflow::promise()]]) */
    public function promise(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'promised_on' => ['required', 'date', 'after_or_equal:today'],
            'promise_reason' => ['required', 'string', 'min:3', 'max:200'],
        ]);
        $this->workflow->promise($job, $data['promised_on'], $data['promise_reason']);

        return $this->back($request, $job, __('service::message.promise_moved'));
    }

    public function clock(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['run' => ['required', Rule::in(['start', 'stop'])],
            'stop_reason' => ['nullable', Rule::in(\App\Modules\Service\Models\WorkSession::STOP_REASONS)]]); // ⭐ ফাঁক ১৮৮
        $this->workflow->clock($job, $data['run'] === 'start', $data['run'] === 'stop' ? ($data['stop_reason'] ?? null) : null);

        return $this->back($request, $job, __('service::message.clock_'.$data['run']));
    }

    /** ⭐ ফাঁক ১০৭ — সহকারী যোগ/বাদ (কাজ ভাগ করার চাবি) */
    public function helper(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['technician_id' => ['required', 'integer'], 'run' => ['required', Rule::in(['add', 'remove'])]]);
        $this->workflow->helper($job, (int) $data['technician_id'], $data['run'] === 'add');

        return $this->back($request, $job, __('service::message.helper_'.$data['run']));
    }

    /** ⭐ ফাঁক ১০৭ — সহকারীর ঘড়ি: সহকারী নিজে, নয়তো কাজ ভাগ করার চাবিওয়ালা */
    public function helperClock(Request $request, JobCard $job, \App\Modules\Service\Models\JobHelper $helper): RedirectResponse
    {
        abort_unless((int) $helper->job_card_id === (int) $job->id, 404);
        $user = $request->user();
        abort_unless((int) ($helper->technician?->user_id ?? 0) === (int) $user?->id || ($user?->can('assign', $job) ?? false), 403);
        $data = $request->validate(['run' => ['required', Rule::in(['start', 'stop'])]]);
        $this->workflow->helperClock($job, $helper, $data['run'] === 'start');

        return $this->back($request, $job, __('service::message.clock_'.$data['run']));
    }

    /** ⭐ ফাঁক ১৫১ — মেরামত হয় না এমন যন্ত্রের কারণ আর আনুমানিক দাম (চিঠির জন্য); কেবল "সারানো গেল না" কাজে */
    public function ber(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'ber_reason' => ['required', \Illuminate\Validation\Rule::in(JobCard::BER_REASONS)],
            'ber_value' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'ber_note' => ['nullable', 'string', 'max:255'],
        ]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($job, $data): void {
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if ($locked->outcome !== JobCard::UNREPAIRABLE) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ber_reason' => __('service::validation.ber_not_unrepairable')]);
            }
            $locked->forceFill(['ber_reason' => $data['ber_reason'], 'ber_value' => $data['ber_value'] ?? null, 'ber_note' => $data['ber_note'] ?? null])->save();
        });

        return $this->back($request, $job, __('service::message.ber_saved'));
    }

    /** ⭐ ফাঁক ১৫৩ — কাজের লেবেল বসানো/তোলা; কেবল দোকানের তালিকার, পাঁচটা পর্যন্ত */
    public function labels(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'labels' => ['nullable', 'array', 'max:5'],
            'labels.*' => ['string', \Illuminate\Validation\Rule::in(JobCard::labelChoices())],
        ], ['labels.*.in' => __('service::validation.label_unknown')]);
        $labels = array_values(array_unique($data['labels'] ?? []));
        \Illuminate\Support\Facades\DB::transaction(function () use ($job, $labels): void {
            JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id)->forceFill(['labels' => $labels === [] ? null : $labels])->save();
        });

        return $this->back($request, $job, __('service::message.labels_saved'));
    }

    /** ⭐ ফাঁক ১৪৩ — বিনা টাকার গুডউইল মেরামত চাওয়া, সইয়ে যায় ([[\App\Modules\Service\Services\Goodwill::ask()]]) */
    public function goodwill(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['goodwill_reason' => ['required', 'string', 'min:5', 'max:255']]);
        $asked = app(\App\Modules\Service\Services\Goodwill::class)->ask($job, $data['goodwill_reason']);

        return $this->back($request, $job, __($asked->status === \App\Modules\Service\Models\GoodwillRequest::APPROVED ? 'service::message.goodwill_granted' : 'service::message.goodwill_asked'));
    }

    /** ⭐ ফাঁক ১১১ — যন্ত্র বাইরের মেরামতকারীর কাছে ([[JobSublets::send()]]) */
    public function sublet(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'vendor_name' => ['required', 'string', 'max:150'],
            'vendor_phone' => ['nullable', 'string', 'max:30'],
            'work' => ['required', 'string', 'max:255'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'expected_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        app(\App\Modules\Service\Services\JobSublets::class)->send($job, $data);

        return $this->back($request, $job, __('service::message.sublet_sent'));
    }

    /** ⭐ ফাঁক ১১১ — বাইরে থেকে ফেরত, আসল খরচসহ ([[JobSublets::back()]]) */
    public function subletBack(Request $request, JobCard $job, \App\Modules\Service\Models\JobSublet $sublet): RedirectResponse
    {
        abort_unless((int) $sublet->job_card_id === (int) $job->id, 404);
        $data = $request->validate(['cost' => ['required', 'numeric', 'min:0', 'max:99999999']]);
        app(\App\Modules\Service\Services\JobSublets::class)->back($job, $sublet, $data['cost']);

        return $this->back($request, $job, __('service::message.sublet_back'));
    }

    /** ⭐ ফাঁক ৭৪ — ফেরত আসা কাজের কারণ (খোলা কাজে; অডিটে লেখা) */
    public function comebackReason(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['comeback_reason' => ['required', Rule::in(JobCard::COMEBACK_REASONS)]]);
        abort_unless($job->rework_of_id !== null && $job->isOpen(), 422);
        $job->forceFill(['comeback_reason' => $data['comeback_reason']])->save();
        $job->auditAction('comeback_reason', $data['comeback_reason']);

        return $this->back($request, $job, __('service::message.comeback_reason_saved'));
    }

    /** ⭐ ফাঁক ১০২ — যন্ত্র কোন তাকে/বিনে (খালি = মুছে দেওয়া); ইতিহাসে লেখা */
    public function bin(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['bin' => ['nullable', 'string', 'max:30']]);
        abort_unless($job->isOpen(), 422);
        $bin = trim((string) ($data['bin'] ?? ''));
        $job->forceFill(['bin' => $bin === '' ? null : mb_strtoupper($bin)])->save();
        $job->auditAction('bin', $job->bin ?? '');

        return $this->back($request, $job, __('service::message.bin_saved'));
    }

    /** ⭐ ফাঁক ২৩৩ — গ্রাহকের ক্রয়াদেশ (PO) নম্বর; খোলা কাজে, অডিটে লেখা */
    public function customerPo(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['customer_po' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/\-\. ]*$/']]);
        abort_unless($job->isOpen(), 422);
        $po = trim((string) ($data['customer_po'] ?? ''));
        $job->forceFill(['customer_po' => $po === '' ? null : $po])->save();
        $job->auditAction('customer_po', $job->customer_po ?? '');

        return $this->back($request, $job, __('service::message.customer_po_saved'));
    }

    /**
     * ⭐ ফাঁক ১১৮ — বেঞ্চের অগ্রগতি: টীকা আর ৩টা পর্যন্ত ছবি (jpg/png/webp, ৪MB), খোলা কাজে; ছবি আর সারি এক লেনদেনে।
     */
    public function progress(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'progress_note' => ['required', 'string', 'max:500'],
            'progress_photos' => ['nullable', 'array', 'max:'.\App\Modules\Service\Models\JobUpdate::MAX_PHOTOS],
            'progress_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'for_customer' => ['nullable', 'boolean'],
        ]);
        abort_unless($job->isOpen(), 422);
        $files = array_values(array_filter((array) $request->file('progress_photos', [])));
        \Illuminate\Support\Facades\DB::transaction(function () use ($job, $data, $files, $request): void {
            $update = \App\Modules\Service\Models\JobUpdate::query()->create([
                'job_card_id' => $job->id, 'note' => $data['progress_note'], 'for_customer' => (bool) ($data['for_customer'] ?? false),
                'created_by' => $request->user()?->id,
            ]);
            if ($files !== []) {
                $engine = app(\App\Core\Engines\Attachment\AttachmentEngine::class);
                $module = (string) app(\App\Core\Engines\Drill\DrillResolver::class)->moduleFor(JobCard::drillSourceType());
                $ids = [];
                foreach ($files as $file) {
                    $ids[] = $engine->store(file: $file, module: $module, entity: JobCard::drillSourceType(), entityId: (int) $job->id)->id;
                }
                $update->forceFill(['photo_ids' => $ids])->save();
            }
        });

        return $this->back($request, $job, __('service::message.progress_saved'));
    }

    /**
     * ⭐ ফাঁক ১১৬ — ডেটা মোছা হলো: পদ্ধতি আর কী দেখে নিশ্চিত; একবারই (সনদ বদলায় না), হাতে দেওয়ার আগে। ইতিহাসে লেখা।
     */
    /**
     * ⭐ সার্ভিসের ফাঁক ১৩৬ — ওয়ারেন্টির সিল লাগানো: মেরামত, QC বা প্রস্তুত ধাপে; একই নম্বর আরেক জবে থাকলে নয়। অডিটে।
     */
    public function seal(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['seal_no' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]{3,30}$/']]);
        $no = mb_strtoupper($data['seal_no']);
        // ⓘ রিভিউ ১৯ ডিসেম্বর — ধাপ আর "নম্বর আর কোথাও নেই" তালার ভেতরে দেখা: একসাথে দুই জবে একই সিল বসত
        $job = \Illuminate\Support\Facades\DB::transaction(function () use ($job, $no): JobCard {
            $locked = JobCard::query()->withoutGlobalScope('user-branch')->lockForUpdate()->findOrFail($job->id);
            if (! in_array($locked->status, [JobCard::IN_REPAIR, JobCard::QC, JobCard::READY], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['seal_no' => __('service::validation.seal_stage')]);
            }
            if (JobCard::query()->withoutGlobalScope('user-branch')->where('seal_no', $no)->whereKeyNot($locked->id)->lockForUpdate()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['seal_no' => __('service::validation.seal_reused')]);
            }
            $locked->forceFill(['seal_no' => $no])->save();

            return $locked;
        });
        $job->auditAction('sealed', $no);

        return $this->back($request, $job, __('service::message.seal_saved'));
    }

    /** ⭐ সার্ভিসের ফাঁক ১৩৮ — দেওয়ার আগের ব্যাটারির মাপ (মেরামত, QC বা প্রস্তুত ধাপে; আবার দিলে বদলায়, অডিটে) */
    public function battery(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'battery_out' => ['required', 'integer', 'min:0', 'max:100'],
            'cycles_out' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        if (! in_array($job->status, [JobCard::IN_REPAIR, JobCard::QC, JobCard::READY], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['battery_out' => __('service::validation.battery_stage')]);
        }
        $job->forceFill(['battery_out' => (int) $data['battery_out'], 'cycles_out' => isset($data['cycles_out']) ? (int) $data['cycles_out'] : null])->save();
        $job->auditAction('battery_measured', $data['battery_out'].'%');

        return $this->back($request, $job, __('service::message.battery_saved'));
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১৫০ — দূর থেকে সাপোর্টের সেশন লেখা (খোলা কাজে; প্রস্তুত বা দেওয়া কাজে নয়)।
     *   ⓘ সেশন ঘড়ির নয় — শুরুর সময় আর মিনিট মানুষ লেখেন; ভবিষ্যতের সময় নয়।
     */
    public function remote(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'via' => ['required', Rule::in(\App\Modules\Service\Models\RemoteSession::VIAS)],
            'started_at' => ['required', 'date', 'before_or_equal:now', 'after:'.now()->subDays(30)->toDateString()],
            'minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'outcome' => ['required', Rule::in(\App\Modules\Service\Models\RemoteSession::OUTCOMES)],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        if (! in_array($job->status, array_values(array_diff(JobCard::OPEN_STATES, [JobCard::READY])), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['via' => __('service::validation.remote_stage')]);
        }
        \App\Modules\Service\Models\RemoteSession::query()->create([...$data, 'job_card_id' => $job->id, 'created_by' => $request->user()?->id]);

        return $this->back($request, $job, __('service::message.remote_saved'));
    }

    public function wipe(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'wipe_method' => ['required', Rule::in(JobCard::WIPE_METHODS)],
            'wipe_note' => ['required', 'string', 'max:300'],
        ]);
        if ($job->wipe_at !== null || $job->status === JobCard::DELIVERED) {
            throw \Illuminate\Validation\ValidationException::withMessages(['wipe_method' => __('service::validation.wipe_not_now')]);
        }
        $job->forceFill(['wipe_method' => $data['wipe_method'], 'wipe_note' => $data['wipe_note'], 'wipe_at' => now(), 'wipe_by' => $request->user()?->id])->save();
        $job->auditAction('wiped', $data['wipe_method'].' · '.$data['wipe_note']);

        return $this->back($request, $job, __('service::message.wipe_saved'));
    }

    /** ⓘ বোর্ড থেকে এলে বোর্ডে ফেরা, নইলে কার্ডে */
    private function back(Request $request, JobCard $job, string $message): RedirectResponse
    {
        $to = match ($request->input('from')) {
            'board' => redirect()->route('service.board'),
            'my' => redirect()->route('service.my.index'), // ⭐ ফাঁক ৭২ — হাতের পর্দা থেকে এলে সেখানেই ফেরা
            default => redirect()->route('service.job.show', ['job' => $job->id]),
        };

        return $to->with('saved', $message);
    }
}
