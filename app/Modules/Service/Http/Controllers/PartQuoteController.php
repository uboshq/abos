<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PartQuote;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪২ — যন্ত্রাংশের দর: কেবল এই জবের কোটেশনের যন্ত্রাংশে, মেরামতের আগের ধাপগুলোতে; বাছা একটাই।
 */
final class PartQuoteController extends Controller implements HasMiddleware
{
    public const STAGES = [JobCard::DIAGNOSING, JobCard::AWAITING_CONSENT, JobCard::AWAITING_PARTS, JobCard::IN_REPAIR];

    public static function middleware(): array
    {
        return [new Middleware('can:update,job')];
    }

    public function store(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'supplier_code' => ['required', 'string', 'max:40'],
            'rate' => ['required', 'regex:/^\\d{1,9}(\\.\\d{1,4})?$/'],
            'lead_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $this->stage($job);
        if (! $job->lines()->where('kind', 'part')->where('product_id', (int) $data['product_id'])->exists()) {
            throw ValidationException::withMessages(['product_id' => __('service::validation.part_quote_not_on_job')]);
        }
        /* ⛔ abos-64 — একই পক্ষ প্রতি শাখায় আলাদা: কেবল দেখা শাখার আর কাজের শাখার সরবরাহকারী */
        $supplier = Supplier::query()->inViewedBranch()->where('branch_id', $job->branch_id)->where('code', trim($data['supplier_code']))->first();
        if ($supplier === null) {
            throw ValidationException::withMessages(['supplier_code' => __('service::validation.part_quote_no_supplier')]);
        }
        PartQuote::query()->create([
            'job_card_id' => $job->id, 'product_id' => (int) $data['product_id'], 'supplier_id' => $supplier->id, 'rate' => $data['rate'],
            'lead_days' => $data['lead_days'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.part_quote_saved'));
    }

    public function choose(Request $request, JobCard $job, int $quote): RedirectResponse
    {
        $this->stage($job);
        $row = PartQuote::query()->where('job_card_id', $job->id)->findOrFail($quote);
        DB::transaction(function () use ($job, $row): void {
            /* ⓘ abos-64 — কাজের সারিতে তালা: দুজন একসাথে দুটো বাছলে দুটোই "বাছা" থাকে না */
            JobCard::acrossBranches()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            PartQuote::query()->where('job_card_id', $job->id)->where('product_id', $row->product_id)->whereKeyNot($row->id)->update(['chosen' => false]);
            $row->forceFill(['chosen' => true])->save();
        });

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.part_quote_chosen'));
    }

    private function stage(JobCard $job): void
    {
        if (! in_array($job->status, self::STAGES, true)) {
            throw ValidationException::withMessages(['rate' => __('service::validation.special_order_stage')]);
        }
    }
}
