<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/**
 * ⭐ S4 — জব কার্ড থেকে কাউন্টারের বিল আর যন্ত্র হাতে দেওয়া ([[JobBilling]])।
 */
class JobBillingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:bill,job', except: ['exchange']),
            new Middleware('can:exchange,job', only: ['exchange']), // ⭐ ফাঁক ১১৪ — প্রস্তুত হওয়ার আগেও
        ];
    }

    public function bill(Request $request, JobCard $job, JobBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::in(Warehouse::query()->pluck('id')->all())],
        ]);
        $invoice = $billing->bill($job, (int) $data['warehouse_id']);

        return redirect()->route('service.job.show', ['job' => $job->id])
            ->with('saved', __('service::message.billed', ['no' => $invoice->document_no]));
    }

    /** ⭐ S5 — ওয়ারেন্টির কাজের যন্ত্রাংশ মজুদ থেকে ওয়ারেন্টি খরচে */
    public function parts(Request $request, JobCard $job, JobBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::in(Warehouse::query()->pluck('id')->all())],
        ]);
        $billing->issueWarrantyParts($job, (int) $data['warehouse_id']);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.parts_issued'));
    }

    /** ⭐ ফাঁক ১১৪ — বদলি যন্ত্র মজুদ থেকে গ্রাহককে (পণ্যের কোড দিয়ে) */
    public function exchange(Request $request, JobCard $job, JobBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'exchange_product' => ['required', 'string', 'max:60'],
            'exchange_serial' => ['nullable', 'string', 'max:60'],
            'warehouse_id' => ['required', 'integer', Rule::in(Warehouse::query()->pluck('id')->all())],
        ]);
        $productId = \App\Modules\Inventory\Models\Product::query()->where('code', trim($data['exchange_product']))->value('id');
        if ($productId === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['exchange_product' => __('service::validation.exchange_product_unknown')]);
        }
        $billing->exchange($job, (int) $productId, (int) $data['warehouse_id'], $data['exchange_serial'] ?? null);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.exchanged'));
    }

    public function deliver(Request $request, JobCard $job, JobBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'collected_by' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300'],
            'pickup_code' => ['nullable', 'string', 'max:12'],
            'pickup_override' => ['nullable', 'boolean'],
            'accessories_returned' => ['nullable', 'array'],
            'accessories_returned.*' => ['string', 'in:'.implode(',', JobCard::ACCESSORIES)],
            'handover_checks' => ['nullable', 'array', 'max:20'], // ⭐ ফাঁক ১৭০
            'handover_checks.*' => ['integer', 'min:0', 'max:19'],
            'handover_checks_hash' => ['nullable', 'string', 'size:64'],
            // ⭐ ফাঁক ১০১ — হাতে দেওয়ার সই (সেটিং চালু হলে বাধ্যতামূলক; JobBilling::deliver আবার ধরে)
            'handover_signature' => ['nullable', 'string', 'max:'.\App\Modules\Service\Services\FieldService::SIGNATURE_MAX,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && $value !== '' && ! \App\Modules\Service\Services\FieldService::isSignature($value)) {
                        $fail(__('service::validation.signature_needed'));
                    }
                }],
            // ⭐ ফাঁক ১৯৯ — হাতে দেওয়ার মুহূর্তের ছবি (সেটিং `service.handover_photo_required` চালু হলে অন্তত একটা)
            'handover_photos' => [(bool) app(\App\Core\Services\SettingsService::class)->get('service.handover_photo_required', false) ? 'required' : 'nullable', 'array', 'max:4'],
            'handover_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        // ⓘ হাতে দেওয়া আর ছবি এক লেনদেনে — ছবি রাখা না গেলে হাতে দেওয়াও হয় না; ⭐ abos-64 — ফিরে গেলে রাখা ফাইলও মোছা
        $stored = [];
        try {
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $job, $billing, $data, &$stored): void {
        $billing->deliver($job, $data['collected_by'] ?? null, $data['note'] ?? null, $data['pickup_code'] ?? null, (bool) ($data['pickup_override'] ?? false),
            array_values((array) ($data['accessories_returned'] ?? [])), // ⭐ ফাঁক ৩১ — পর্দা সবসময় জিজ্ঞেস করে
            signature: ($data['handover_signature'] ?? '') === '' ? null : (string) $data['handover_signature'],
            handoverChecks: array_values((array) ($data['handover_checks'] ?? [])), checksHash: $data['handover_checks_hash'] ?? null); // ⭐ ফাঁক ১৭০ — পর্দা সবসময় পাঠায়
            $files = array_values(array_filter((array) $request->file('handover_photos', [])));
            if ($files !== []) {
                $engine = app(\App\Core\Engines\Attachment\AttachmentEngine::class);
                $module = (string) app(\App\Core\Engines\Drill\DrillResolver::class)->moduleFor(JobCard::drillSourceType());
                $ids = [];
                foreach ($files as $file) {
                    $stored[] = $engine->store(file: $file, module: $module, entity: JobCard::drillSourceType(), entityId: (int) $job->id);
                    $ids[] = end($stored)->id;
                }
                JobCard::acrossBranches()->whereKey($job->id)->firstOrFail()->forceFill(['handover_photo_ids' => $ids])->save();
            }
        });
        } catch (\Throwable $e) {
            foreach ($stored as $attachment) {
                try {
                    app(\App\Core\Engines\Attachment\AttachmentEngine::class)->delete($attachment);
                } catch (\Throwable) {
                    // ⓘ সারি তো লেনদেনে ফিরে গেছে — ফাইল মোছা না গেলেও আসল ভুলটাই দেখানো
                }
            }
            throw $e;
        }

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.delivered'));
    }
}
