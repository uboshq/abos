<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\InProcessCheck;
use App\Modules\Production\Models\InProcessCheckValue;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\QcSpecLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ প্রক্রিয়ার মাঝে পরিদর্শন — প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬ (SAP QM inspection points on the routing, D365 quality order
 *   per operation, Odoo quality check on a work order step)।
 *
 * - BOM-এর যে ধাপে মাপকাঠির ছক বসানো ([[BomStep::$qc_spec_id]]), সেটা পরিদর্শন-বিন্দু। ছাড়া বা চলতি আদেশে পরিদর্শক প্রতিটা
 *   মাপ লেখেন; সীমার বাইরে একটাও (বা হ্যাঁ/না-তে "না") = নিজে থেকে ফেল, কারও হাতে রায় নয়।
 * - ⛔ তৈরি মালের গ্রহণ আটকে থাকে যতক্ষণ কোনো বিন্দুর শেষ পরিদর্শন নেই বা ফেল ([[holds()]]) — নষ্ট মাল মজুদে ঢোকে না;
 *   ঠিক করে আবার মাপলে (পাস) খোলে। ⓘ কোনো ধাপে ছক না থাকলে আগের মতো, কিছুই আটকায় না।
 */
final class InProcessChecks
{
    public function __construct(private readonly NumberSeriesEngine $numbers) {}

    /**
     * এক পরিদর্শন লেখা — মাপগুলো ছকের সারি ধরে (সংখ্যা বা হ্যাঁ/না); রায় নিজে থেকে।
     *
     * @param  array<int|string, mixed>  $values  ছকের সারি → সংখ্যা; হ্যাঁ/না সারিতে '1'/'0'
     */
    public function record(ProductionOrder $order, int $stepId, array $values, ?string $note = null, ?string $on = null): InProcessCheck
    {
        if (! in_array($order->status, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS], true)) {
            throw ValidationException::withMessages(['status' => __('production::message.why_state')]);
        }

        $step = BomStep::query()->with('qcSpec.lines')->where('bom_id', $order->bom_id)->whereKey($stepId)->first();
        if ($step === null || $step->qcSpec === null) {
            throw ValidationException::withMessages(['step' => __('production::message.qc_not_a_point')]);
        }

        $rows = [];
        $passed = true;
        foreach ($step->qcSpec->lines as $line) {
            $raw = $values[$line->id] ?? null;
            if ($line->kind === QcSpecLine::CHECK) {
                if ($raw === null || $raw === '') {
                    throw ValidationException::withMessages(['values.'.$line->id => __('production::message.qc_value_missing', ['name' => $line->name])]);
                }
                $ok = in_array((string) $raw, ['1', 'true', 'yes', 'on'], true);
                $value = null;
            } else {
                if (! is_numeric($raw)) {
                    throw ValidationException::withMessages(['values.'.$line->id => __('production::message.qc_value_missing', ['name' => $line->name])]);
                }
                $ok = null;
                $value = bcadd((string) $raw, '0', 4);
            }
            $pass = $line->passes($value, $ok);
            $passed = $passed && $pass;
            $rows[] = ['spec_line_id' => $line->id, 'name' => $line->name, 'kind' => $line->kind, 'unit' => $line->unit,
                'min_value' => $line->min_value, 'max_value' => $line->max_value, 'value' => $value, 'ok' => $ok, 'passed' => $pass];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['step' => __('production::message.qc_spec_empty')]);
        }

        return DB::transaction(function () use ($order, $step, $rows, $passed, $note, $on): InProcessCheck {
            $check = InProcessCheck::query()->create([
                'company_id' => $order->company_id,
                'branch_id' => $order->branch_id,
                'document_no' => $this->numbers->next(InProcessCheck::NUMBER_SERIES),
                'order_id' => $order->id,
                'bom_step_id' => $step->id,
                'step_sort' => (int) $step->sort,
                'step_name' => (string) $step->name,
                'spec_id' => $step->qc_spec_id,
                'checked_on' => CarbonImmutable::parse($on ?? now())->toDateString(),
                'result' => $passed ? InProcessCheck::PASS : InProcessCheck::FAIL,
                'note' => $note,
                'created_by' => auth()->id(),
            ]);
            foreach ($rows as $row) {
                InProcessCheckValue::query()->create(['check_id' => $check->id, ...$row]);
            }

            return $check;
        });
    }

    /**
     * ⭐ এই আদেশের পরিদর্শন-বিন্দুগুলো — প্রতিটার শেষ পরিদর্শন (বা নেই)।
     *
     * @return list<array{step: BomStep, last: ?InProcessCheck}>
     */
    public function points(ProductionOrder $order): array
    {
        $steps = BomStep::query()->with('qcSpec.lines')->where('bom_id', $order->bom_id)->whereNotNull('qc_spec_id')->orderBy('sort')->get();
        if ($steps->isEmpty()) {
            return [];
        }
        $checks = InProcessCheck::acrossBranches()->where('order_id', $order->id)->orderByDesc('id')->get();

        return $steps->map(fn (BomStep $s) => ['step' => $s,
            'last' => $checks->first(fn (InProcessCheck $c) => (int) $c->bom_step_id === (int) $s->id || ($c->bom_step_id === null && $c->step_sort === (int) $s->sort))])
            ->values()->all();
    }

    /**
     * ⛔ যে বিন্দুগুলো তৈরি মাল আটকায় — শেষ পরিদর্শন নেই বা ফেল। খালি = গ্রহণ চলে।
     *
     * @return list<string> ধাপের নাম
     */
    public function holds(ProductionOrder $order): array
    {
        return array_values(array_map(fn (array $p) => (string) $p['step']->name,
            array_filter($this->points($order), fn (array $p) => $p['last'] === null || ! $p['last']->passed())));
    }
}
