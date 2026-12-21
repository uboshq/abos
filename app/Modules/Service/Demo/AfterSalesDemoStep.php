<?php

declare(strict_types=1);

namespace App\Modules\Service\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Services\SettingsService;
use App\Modules\Inventory\Models\RmaCase;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PartReturn;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\ContractService;
use App\Modules\Service\Services\JobBilling;
use App\Modules\Service\Services\JobCardService;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\PartReturns;
use App\Modules\Service\Services\RmaDesk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ The repair shop's after-sales desk for the service-centre demo (CO 20 Dec 2026) - `database/demo/service.php` 'extras', after
 *   [[RepairShopDemoStep]]: the lists the walk found empty, each through the service behind its screen.
 *
 *   warranty (RMA)   a phone the shop sold (story: SC-601) comes back under warranty and goes to the brand's service centre - it waits there
 *   warranty claim   the same, back from the brand repaired, handed over, and the claim settled; the other claim still open
 *   feedback         the handed-over customer's score, written as the guest page writes it (4 or 5 - no manager alert)
 *   parts            two jobs quoted with a part: one waits for the customer's yes, one in repair whose part was dead on arrival (part
 *                    return to the supplier, a draft)
 *   contract         the yearly contract switched on (its bill parked at the counter, its visits laid out) and renewed (next year's draft)
 *
 * ⛔ Nothing goes out: phones start 010 (no SMS path takes them), no mail, no gateway; the review ask is not called (it texts).
 * ⓘ A second run adds nothing: each job is found by its phone and problem, each step only from the state before it. A step the
 *   company's rules stop (a signature, a counter rule) is noted and the rest goes on.
 */
final class AfterSalesDemoStep implements DemoStep
{
    /** n => [customer, phone, IMEI or null, brand, model, problem] */
    private const WARRANTY = [
        1 => ['Rashed Karim', '01000610003', '357140600099017', 'Samsung', 'Galaxy A15', 'Restarts by itself - under warranty'],
        2 => ['Sharmin Akter', '01000610004', '357140600099025', 'Samsung', 'Galaxy A15', 'Speaker crackles - under warranty'],
    ];

    /** n => [customer, phone, brand, model, problem, part code, labour price name] */
    private const PARTS = [
        1 => ['Mahbub Alam', '01000550111', 'Samsung', 'Galaxy A14', 'Display flickers and goes dark', 'SC-101', 'Phone screen fitting'],
        2 => ['Nasima Khatun', '01000550112', 'Samsung', 'Galaxy M14', 'Battery swollen, back cover lifting', 'SC-201', 'Phone battery fitting'],
    ];

    private int $short = 0;

    public function run(DemoRun $run): void
    {
        if (! (bool) app(SettingsService::class)->get('service.enabled')) {
            $run->note('after-sales skipped: Service Management is off for this company');

            return;
        }

        foreach (self::WARRANTY as $n => $job) {
            $run->count('after-sales: warranty jobs', $this->tried(fn () => $this->warranty($run, $n, $job)));
        }
        foreach (self::PARTS as $n => $job) {
            $run->count('after-sales: parts jobs', $this->tried(fn () => $this->parts($run, $n, $job)));
        }
        $run->count('after-sales: contract renewed', $this->tried(fn () => $this->contract($run)));

        if ($this->short > 0) {
            $run->note(sprintf('after-sales: %d step(s) stopped earlier than planned (a signature or a rule of the company)', $this->short));
        }
    }

    /** @param array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string} $spec */
    private function warranty(DemoRun $run, int $n, array $spec): int
    {
        [$name, $phone, $imei, $brand, $model, $problem] = $spec;
        $job = $this->job($name, $phone, 'phone', $brand, $model, $problem, $imei);
        if (! $job->under_warranty) {
            $run->note("after-sales: {$imei} is not under the shop's warranty here (was it sold in the story?) - no RMA");

            return 1;
        }
        $desk = app(RmaDesk::class);
        if ($job->rma_case_id === null) {
            $job = $desk->send($job, ['warehouse_id' => $run->warehouse(null)->id, 'sent_to_kind' => RmaCase::TO_SERVICE,
                'sent_to_name' => 'Samsung Service Centre, Gulshan (demo)', 'courier' => 'Shop van', 'tracking_no' => 'DEMO-RMA-'.$n,
                'expected_back_on' => Carbon::today()->addDays(7)->toDateString()]);
            $job = $desk->claim($job->fresh(), $n === 1 ? '2200' : '1800', 'open', 'Labour and parts under the brand warranty');
        }
        if ($n === 1) {
            return 1; // ⓘ still at the brand's service centre - the RMA list shows it waiting
        }

        $job = $job->fresh();
        if ($job->status === JobCard::SENT_TO_BRAND) {
            $job = $desk->receive($job, 'Speaker module replaced by the brand', null);
        }
        $job = $job->fresh();
        if ($job->status === JobCard::READY) {
            // ⓘ the counter's handover; the customer's pickup slip is checked by hand (override with a note - the owner may)
            $job = app(JobBilling::class)->deliver($job, $name, 'Handed over after the brand repair - pickup slip checked', null, true);
        }
        $job = $job->fresh();
        if ($job->claim_state === 'open') {
            $desk->claim($job, null, 'settled', 'Brand paid the labour', '1800');
        }
        // ⓘ the customer's score, as the guest page writes it ([[TrackController::rate()]]); 5 - no manager alert, no review ask (it texts)
        if ($job->status === JobCard::DELIVERED && $job->csat_at === null) {
            $job->forceFill(['csat_score' => 5, 'csat_note' => 'Quick and polite - phone works fine now', 'csat_at' => Carbon::now()])->save();
        }

        return 1;
    }

    /** @param array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string} $spec */
    private function parts(DemoRun $run, int $n, array $spec): int
    {
        [$name, $phone, $brand, $model, $problem, $code, $labourName] = $spec;
        $job = $this->job($name, $phone, 'phone', $brand, $model, $problem, null);
        $flow = app(JobWorkflow::class);
        if ($job->status === JobCard::RECEIVED && ($tech = Technician::query()->where('is_active', true)->orderBy('id')->first()) !== null) {
            $job = $flow->assign($job, $tech);
        }
        if ($job->fresh()->status === JobCard::DIAGNOSING) {
            $part = $run->file->product($code);
            $labour = \App\Modules\Service\Models\PriceItem::query()->where('name', $labourName)->first();
            $job = $flow->quote($job->fresh(), 'Checked: '.$problem, null, array_values(array_filter([
                ['kind' => QuoteLine::PART, 'description' => (string) $part['name_en'], 'qty' => '1', 'unit_price' => (string) $part['sale_price'], 'product_code' => $code],
                $labour === null ? null : ['kind' => QuoteLine::LABOUR, 'description' => (string) $labour->name, 'qty' => '1',
                    'unit_price' => (string) $labour->labour_price, 'price_item_id' => $labour->id],
            ])));
        }
        if ($n === 1) {
            return 1; // ⓘ waits for the customer's yes - the parts list shows the part it will need
        }

        $job = $job->fresh();
        if ($job->status === JobCard::AWAITING_CONSENT) {
            $job = $flow->consent($job, true, 'phone', 'Said yes on the phone');
        }
        $job = $job->fresh();
        $line = QuoteLine::query()->where('job_card_id', $job->id)->where('kind', QuoteLine::PART)->first();
        if ($job->status === JobCard::IN_REPAIR && $line !== null && ! PartReturn::query()->withoutGlobalScopes()->where('quote_line_id', $line->id)->exists()) {
            app(PartReturns::class)->open($job, ['quote_line_id' => $line->id, 'qty' => '1', 'reason' => 'doa', 'outcome' => 'replacement',
                'note' => 'New battery would not hold a charge - back to the supplier'], (int) $run->user->id);
        }

        return 1;
    }

    /** the yearly contract: switched on (bill parked at the counter, visits laid out), then next year's renewal drafted */
    private function contract(DemoRun $run): int
    {
        $contract = Contract::query()->where('title', 'Yearly care - office phones')->orderBy('id')->first();
        if ($contract === null) {
            return 0;
        }
        $service = app(ContractService::class);
        if ($contract->status === Contract::DRAFT) {
            $contract = $service->activate($contract, $run->warehouse(null)->id);
        }
        $contract = $contract->fresh();
        if ($contract->status === Contract::ACTIVE && $contract->renewed_by_id === null) {
            $service->renew($contract);
        }

        return $contract->fresh()->renewed_by_id === null ? 0 : 1;
    }

    private function job(string $name, string $phone, string $type, string $brand, string $model, string $problem, ?string $imei): JobCard
    {
        return JobCard::query()->where('customer_phone', $phone)->where('problem', $problem)->first()
            ?? app(JobCardService::class)->receive(array_filter(['customer_name' => $name, 'customer_phone' => $phone, 'device_type' => $type,
                'brand' => $brand, 'model' => $model, 'problem' => $problem, 'imei1' => $imei,
                'promised_on' => Carbon::today()->addDays(3)->toDateString(), 'accessories' => [], 'conditions' => [], 'pre_checks' => []],
                fn ($v) => $v !== null));
    }

    /** one step in its own savepoint: a rule of the company that says no rolls back that step alone and is counted */
    private function tried(callable $step): int
    {
        try {
            return (int) DB::transaction(fn () => $step());
        } catch (HeldForApproval|ValidationException) {
            $this->short++;

            return 0;
        }
    }
}
