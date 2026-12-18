<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Sales\Services\PosService;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\ContractItem;
use App\Modules\Service\Models\ContractVisit;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ S6 ধাপ ২ — সেবা চুক্তি (AMC) আর বাড়তি ওয়ারেন্টি (পরিকল্পনার অংশ ১৪; Odoo/ServiceTitan-এর service agreement)।
 *
 * ⓘ খসড়ায় বদলানো যায়; চালু করলে চুক্তির দাম কাউন্টারে ধরে রাখা বিল হয় ([[PosService::park()]], সেবা পণ্য `service.contract_code`)
 *   আর বছরে যতবার রক্ষণাবেক্ষণ, তত তারিখ সূচিতে বসে (মেয়াদ জুড়ে সমান ভাগে)।
 * ⓘ জমার সময় যন্ত্রের IMEI/সিরিয়াল চালু চুক্তিতে থাকলে জব কার্ডে চুক্তি বাঁধা হয় ([[cover()]]); বিলে ঢাকা অংশ ওঠে না।
 * ⛔ চালু চুক্তি বাতিলে কারণ লাগে, আর তার বিল টাকা নেওয়া হয়ে থাকলে ফেরত বিক্রয়ের ফেরতের পথে — এখানে কেবল চুক্তি থামে।
 */
final class ContractService
{
    use ReadsTheRowUnderLock;

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $items
     */
    public function save(?Contract $contract, array $data, array $items): Contract
    {
        if ($contract !== null && $contract->status !== Contract::DRAFT) {
            throw ValidationException::withMessages(['status' => __('service::validation.contract_not_draft')]);
        }
        $items = array_values(array_filter($items, fn ($i) => trim((string) ($i['code'] ?? '')) !== ''));
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('service::validation.contract_needs_device')]);
        }

        return DB::transaction(function () use ($contract, $data, $items): Contract {
            if ($contract === null) {
                $contract = Contract::query()->create([...$data, 'status' => Contract::DRAFT, 'branch_id' => CompanyContext::branchId(),
                    'document_no' => $this->numbers->next(Contract::DOC_TYPE, CompanyContext::branchId(), Carbon::now()),
                    'created_by' => Actor::userId()]);
            } else {
                $contract->update($data);
                $contract->items()->delete();
            }

            foreach ($items as $item) {
                ContractItem::query()->create([
                    'contract_id' => $contract->id,
                    'code' => SerialIdentifier::normalise((string) $item['code']),
                    'device_type' => $item['device_type'] ?? null,
                    'brand' => $item['brand'] ?? null,
                    'model' => $item['model'] ?? null,
                    'location' => $item['location'] ?? null,
                ]);
            }

            return $contract->fresh(['items']);
        });
    }

    /**
     * ⭐ ফাঁক ১০৩ — নবায়ন: একই গ্রাহক, যন্ত্র, শর্ত আর দামে নতুন খসড়া চুক্তি, পুরোনোটা শেষের পরের দিন থেকে একই মেয়াদে
     *   (মেয়াদ পেরিয়ে গেলে আজ থেকে)। ⛔ টাকা বা বিল নয় — চালু করা আগের পথেই ([[activate()]])। একবারই (বাতিল হলে আবার)।
     */
    public function renew(Contract $contract): Contract
    {
        return DB::transaction(function () use ($contract): Contract {
            /** @var Contract $old */
            $old = Contract::acrossBranches()->lockForUpdate()->with('items')->findOrFail($contract->id);
            $prior = $old->renewed_by_id === null ? null : Contract::query()->find($old->renewed_by_id);
            if ($old->status !== Contract::ACTIVE || ($prior !== null && $prior->status !== Contract::CANCELLED)) {
                throw ValidationException::withMessages(['renew' => __('service::validation.contract_not_renewable')]);
            }
            // ⓘ abos-64: মেয়াদ মাসে গোনা (অধিবর্ষে দিন হারায় না); মাসে না মিললে দিনে
            $end = $old->ends_on->copy()->addDay();
            $months = (int) round(abs($old->starts_on->diffInMonths($end)));
            $whole = $months > 0 && $old->starts_on->copy()->addMonthsNoOverflow($months)->isSameDay($end);
            $days = max(1, (int) $old->starts_on->diffInDays($old->ends_on) + 1);
            $start = $old->ends_on->copy()->addDay();
            if ($start->lt(Carbon::today())) {
                $start = Carbon::today();
            }
            $until = $whole ? $start->copy()->addMonthsNoOverflow($months)->subDay() : $start->copy()->addDays($days - 1);
            // ⓘ abos-64: নম্বর আর শাখা দুটোই পুরোনো চুক্তির শাখা থেকে — যিনি চাপলেন তাঁর হেডারের শাখা থেকে নয়
            $new = CompanyContext::inBranch($old->branch_id === null ? null : (int) $old->branch_id, fn () => $this->save(null, [
                'kind' => $old->kind, 'customer_id' => $old->customer_id, 'title' => $old->title, 'price' => $old->price, 'covers' => $old->covers,
                'visits_per_year' => $old->visits_per_year, 'terms' => $old->terms, 'sla_respond_hours' => $old->sla_respond_hours,
                'sla_fix_hours' => $old->sla_fix_hours, 'starts_on' => $start->toDateString(), 'ends_on' => $until->toDateString(),
            ], $old->items->map(fn ($i) => ['code' => $i->code, 'device_type' => $i->device_type, 'brand' => $i->brand, 'model' => $i->model, 'location' => $i->location])->all()));
            $old->forceFill(['renewed_by_id' => $new->id])->save();

            return $new;
        });
    }

    /** ⭐ চালু: দামের বিল কাউন্টারে (দাম থাকলে), আর রক্ষণাবেক্ষণের সূচি */
    public function activate(Contract $contract, ?int $warehouseId): Contract
    {
        return DB::transaction(function () use ($contract, $warehouseId): Contract {
            /** @var Contract $locked */
            $locked = Contract::acrossBranches()->lockForUpdate()->findOrFail($contract->id);
            if ($locked->status !== Contract::DRAFT) {
                throw ValidationException::withMessages(['status' => __('service::validation.contract_not_draft')]);
            }

            if (bccomp((string) $locked->price, '0', 4) > 0) {
                $product = app(ServiceProducts::class)->for('service.contract_code', 'status');
                $invoice = app(PosService::class)->park([
                    'customer_id' => $locked->customer_id,
                    'warehouse_id' => $warehouseId,
                    'narration' => __('service::field.contract_narration', ['no' => $locked->document_no, 'title' => $locked->title]),
                ], [[
                    'product_id' => $product->id, 'qty' => '1', 'rate' => (string) $locked->price,
                    'narration' => $locked->title.' ('.$locked->starts_on->format('d/m/Y').' – '.$locked->ends_on->format('d/m/Y').')',
                ]]);
                $locked->sales_invoice_id = $invoice->id;
            }

            $locked->status = Contract::ACTIVE;
            $locked->save();

            foreach ($this->visitDates($locked) as $date) {
                ContractVisit::query()->create(['contract_id' => $locked->id, 'due_on' => $date, 'state' => ContractVisit::DUE]);
            }

            return $locked;
        });
    }

    public function cancel(Contract $contract, string $reason): Contract
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['cancel_reason' => __('service::validation.reason_needed')]);
        }
        // ⓘ abos-64 (fc20) — তালা দিয়ে তাজা অবস্থা: একই সময়ে কাউন্টারে বিল হলে বা আগেই বাতিল হলে দুবার নয়
        return DB::transaction(function () use ($contract, $reason): Contract {
            $this->lockFresh($contract);
            if ($contract->status === Contract::CANCELLED) {
                return $contract;
            }
            // ⛔ কাউন্টারে ঝুলে থাকা বিল আগে বাতিল — নাহলে বাতিল চুক্তির টাকা নেওয়া যেত
            $contract->unsetRelation('invoice');
            if ($contract->invoice !== null && $contract->invoice->status === DocumentStatus::DRAFT) {
                throw ValidationException::withMessages(['cancel_reason' => __('service::validation.contract_bill_waiting')]);
            }

            $contract->forceFill(['status' => Contract::CANCELLED, 'cancel_reason' => mb_substr(trim($reason), 0, 300)])->save();
            $contract->visits()->where('state', ContractVisit::DUE)->update(['state' => ContractVisit::SKIPPED, 'note' => mb_substr(trim($reason), 0, 300)]);

            return $contract;
        });
    }

    public function closeVisit(ContractVisit $visit, string $state, ?string $note): ContractVisit
    {
        if ($visit->state !== ContractVisit::DUE || ! in_array($state, [ContractVisit::DONE, ContractVisit::SKIPPED], true)) {
            throw ValidationException::withMessages(['state' => __('service::validation.visit_closed')]);
        }
        if ($state === ContractVisit::SKIPPED && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => __('service::validation.reason_needed')]);
        }
        $visit->forceFill(['state' => $state, 'note' => $note, 'done_on' => Carbon::today()])->save();

        return $visit;
    }

    /** ⭐ জমার সময়: যন্ত্র কোনো চালু চুক্তিতে ঢাকা থাকলে কার্ডে বাঁধা (চুক্তির দিন ধরে) */
    public function cover(JobCard $job): void
    {
        $codes = array_values(array_filter(array_map(
            fn ($c) => $c === null || trim((string) $c) === '' ? null : SerialIdentifier::normalise((string) $c),
            [$job->imei1, $job->imei2, $job->serial_no],
        )));
        if ($codes === [] || $job->contract_id !== null) {
            return;
        }

        $on = ($job->received_at ?? Carbon::now())->copy()->startOfDay();
        $contract = Contract::query()->withoutGlobalScope('user-branch')
            ->where('status', Contract::ACTIVE)->whereDate('starts_on', '<=', $on)->whereDate('ends_on', '>=', $on)
            ->whereHas('items', fn ($q) => $q->whereIn('code', $codes))->orderByDesc('ends_on')->first();

        if ($contract !== null) {
            $job->forceFill(['contract_id' => $contract->id])->save();
        }
    }

    /** @return list<string> মেয়াদ জুড়ে সমান ভাগে রক্ষণাবেক্ষণের তারিখ */
    private function visitDates(Contract $c): array
    {
        if ($c->visits_per_year <= 0) {
            return [];
        }
        $days = max(1, (int) $c->starts_on->diffInDays($c->ends_on));
        $count = max(1, (int) round($c->visits_per_year * $days / 365));
        $step = $days / $count;
        $dates = [];
        for ($i = 1; $i <= $count; $i++) {
            $dates[] = $c->starts_on->copy()->addDays((int) round($step * $i) - (int) round($step / 2))->toDateString();
        }

        return $dates;
    }
}
