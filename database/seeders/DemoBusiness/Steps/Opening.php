<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness\Steps;

use Database\Seeders\DemoBusiness\DemoRun;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\OpeningBalanceService;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Services\BatchService;
use App\Modules\Inventory\Services\OpeningStockService;
use App\Modules\Inventory\Services\SerialNumberService;

/**
 * The opening day: each branch's stock at its purchase price (a lot for lot-tracked goods, the listed pieces for serial goods)
 * and the cash in the main till - through the same services as the opening screens, so the books carry the opening too.
 * Every part checks first, so a second run adds nothing.
 */
final class Opening implements DemoStep
{
    public function __construct(
        private readonly OpeningStockService $stock,
        private readonly BatchService $batches,
        private readonly SerialNumberService $serials,
        private readonly OpeningBalanceService $balances,
        private readonly CashTillService $tills,
    ) {}

    public function run(DemoRun $run): void
    {
        $day = $run->file->openingDay();

        foreach ($run->file->products() as $row) {
            if ($run->file->isService($row)) {
                continue;
            }
            $product = $run->products[$row['code']];
            $pieces = $run->file->serialsByBranch($row);

            foreach ((array) ($row['opening'] ?? []) as $branchCode => $qty) {
                if (! is_numeric($qty) || bccomp((string) $qty, '0', 4) <= 0) {
                    continue;
                }
                $warehouse = $run->warehouse((string) $branchCode);
                $batch = null;
                if (! empty($row['batch'])) {
                    $batch = $this->batches->receive($product, 'OPEN-'.$row['code'],
                        $day->addDays((int) ($row['expiry_days'] ?? 365))->toDateString(), isset($row['mrp']) ? (string) $row['mrp'] : null);
                }
                if ($this->stock->exists($product, $warehouse, $batch)) {
                    continue;
                }
                $this->stock->bringIn($product, $warehouse, (string) $qty, (string) $row['purchase_price'], $day->toDateString(), null, $batch);
                $run->count('opening stock rows');

                if ($run->file->isSerial($row)) {
                    $this->pieces($run, $row, array_slice($pieces[$branchCode] ?? [], 0, (int) $qty), $warehouse->id, $batch, $day->toDateString());
                }
            }
        }

        $this->cash($run, $day->toDateString());
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $numbers
     */
    private function pieces(DemoRun $run, array $row, array $numbers, int $warehouseId, ?Batch $batch, string $day): void
    {
        $known = SerialNumber::query()->where('product_id', $run->products[$row['code']]->id)->whereIn('serial_no', $numbers)->pluck('serial_no')->all();
        $new = array_values(array_diff($numbers, $known));
        if ($new === []) {
            return;
        }
        $this->serials->receive($run->products[$row['code']], $new, ['kind' => $row['serial_kind'] ?? 'imei', 'warehouse_id' => $warehouseId,
            'batch_id' => $batch?->id, 'received_on' => $day, 'source_type' => OpeningStockService::SOURCE_TYPE]);
        $run->count('serial pieces', count($new));
    }

    /** The opening cash, in the company's main till (made when the company has none yet). */
    private function cash(DemoRun $run, string $day): void
    {
        $amount = (string) ($run->file->opening()['cash'] ?? '0');
        if (bccomp($amount, '0', 2) <= 0) {
            return;
        }
        $account = Account::query()->findOrFail($this->tills->ensurePrimaryTill()->account_id);
        if ($this->balances->loadFor($account, $amount, $day) !== []) {
            $run->count('opening cash');
        }
    }
}
