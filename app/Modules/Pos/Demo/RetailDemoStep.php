<?php

declare(strict_types=1);

namespace App\Modules\Pos\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\BatchAllocator;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\MasterData\Services\MasterListService;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\SalesPrice;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ The counter side of a retail demo business (CO, 20 Dec 2026: the mobile, gadget, electronics and supershop demos left about
 *   twenty retail pages empty) - `database/demo/<kind>.php` 'extras'. The shop's own buying and selling runs from the file; here
 *   what retail:demo seeds ([[RetailDemoSeeder]]): offer drafts for every offer page, member tiers, a closed shift with three bills,
 *   a held bill and feedback, layaway and pre-order drafts, a tax-free bill, store credit and a tier request - plus two sold gift
 *   cards, which retail:demo does not make.
 * ⓘ Same path as the screens: every row through its own service; offers and orders stay drafts; nothing is sent (no SMS, no mail);
 *   no PIN is made for anyone - the demo gift cards carry none, so they work by number like an older card.
 * ⭐ EMI (CO, 20 Dec 2026, after mgo run): the demo's BANK method has no bank ledger, so no EMI plan could be made. The step opens
 *   the shop's own card: a bank leaf under 1102 ([[AccountService::create()]], the chart screen's door) and a "bank" payment
 *   method bound to it ([[MasterListService::create()]], the master list's door) - before the seeder, which then makes its two EMI
 *   plans - and after it one counter bill paid on the card in instalments ([[PosService::checkout()]] with emi_plan_id). ⛔ No card
 *   gateway or machine: the card part is a plain counter receipt into the card's clearing ledger, as on the screen. The existing
 *   BANK method is left as it is.
 * ⓘ Safe twice: the seeder's MARK, the gift cards' note, the bank leaf's and card's names and the EMI bill's narration. A part that stops is rolled back on its own (savepoint) and noted - the
 *   story the file already played stays.
 */
final class RetailDemoStep implements DemoStep
{
    /** ⓘ the demo gift cards - amount, and the note that finds them again */
    private const GIFT_CARDS = ['2000', '5000'];

    /** ⓘ the demo's own bank and card - fictitious names, never a real bank's */
    private const BANK_EN = 'Demo Bank - card account';

    private const BANK_BN = 'ডেমো ব্যাংক - কার্ডের হিসাব';

    private const CARD_CODE = 'DEMOCARD';

    private const EMI_BILL = RetailDemoSeeder::MARK.' EMI bill';

    public function run(DemoRun $run): void
    {
        $till = app(CashTillService::class)->ensurePrimaryTill();

        $this->bankCard($run);
        $this->seeded($run, $till);
        $this->giftCards($run, $till);
        $this->emiSale($run, $till);
    }

    /**
     * ⓘ the shop's card for EMI: a bank leaf and a "bank" payment method on it, each through its own screen's service, in one
     *   savepoint. Found again by name and code; a card of that code bound elsewhere is left alone and noted.
     */
    private function bankCard(DemoRun $run): void
    {
        $card = PaymentMethod::query()->where('code', self::CARD_CODE)->first();
        if ($card !== null) {
            if (! EmiPlanService::takesEmi($card)) {
                $run->note('retail: payment method '.self::CARD_CODE.' is not a bank card on a bank ledger - left as it is, no EMI');
            }

            return;
        }
        $group = StandardChart::find(StandardChart::BANK);
        if ($group === null) {
            $run->note('retail: no bank group (1102) in the chart - no card, no EMI');

            return;
        }

        try {
            DB::transaction(function () use ($run, $group): void {
                $bank = Account::query()->postable()->where('parent_id', $group->id)->where('name_en', self::BANK_EN)->first()
                    ?? app(AccountService::class)->create(['parent_id' => $group->id, 'name_en' => self::BANK_EN, 'name_bn' => self::BANK_BN]);
                if ($bank->wasRecentlyCreated) {
                    $run->count('retail bank ledger');
                }
                app(MasterListService::class)->create(PaymentMethod::class, [
                    'code' => self::CARD_CODE, 'name_en' => 'Card (Demo Bank)', 'name_bn' => 'কার্ড (ডেমো ব্যাংক)',
                    'kind' => 'bank', 'account_id' => $bank->id, 'needs_reference' => false, 'is_active' => true,
                ], 'payment-methods');
                $run->count('retail card method');
            });
        } catch (\Throwable $e) {
            $run->note('retail: the demo card was not opened and was rolled back - '.$e->getMessage());
        }
    }

    /**
     * ⓘ one counter bill on the card in instalments: one card part of exactly the bill's total (read from a rolled-back trial),
     *   at least the plan's minimum - no change to give. Its own savepoint.
     */
    private function emiSale(DemoRun $run, CashTill $till): void
    {
        if (SalesInvoice::query()->where('narration', self::EMI_BILL)->exists()) {
            return;
        }
        $card = PaymentMethod::query()->active()->with('account')->where('code', self::CARD_CODE)->first();
        $plan = $card === null ? null : EmiPlan::query()->active()->where('payment_method_id', $card->id)->orderBy('months')->first();
        if ($card === null || $plan === null || ! EmiPlanService::takesEmi($card)) {
            $run->note('retail: no EMI bill - it needs the demo card and its EMI plan');

            return;
        }

        /*
         * ⓘ the walk-in customer (CO, mgo run of ca65a6e5c: a named customer with dues hit her credit limit) - the bill is paid in
         *   full on the card, nothing goes on anyone's account; the counter's own walk-in, as a stranger paying by card.
         */
        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $customer = $walkIn > 0 ? Customer::query()->whereKey($walkIn)->first() : null;
        $min = (string) ($plan->min_amount ?? '0');
        $refused = [];
        foreach ($this->emiCandidates($till, $customer, $min) as [$warehouse, $product, $qty, $rate]) {
            $bill = fn (array $payments, string $key): array => app(PosService::class)->checkout([
                'warehouse_id' => $warehouse->id,
                'customer_id' => $customer?->id,
                'account_id' => $till->account_id,
                'payments' => $payments,
                'narration' => self::EMI_BILL,
                'idempotency_key' => 'retail-demo-emi-'.$key.'-'.CompanyContext::id().'-'.uniqid(),
            ], [['product_id' => $product->id, 'qty' => $qty, 'rate' => $rate]]);
            try {
                /*
                 * ⭐ the card pays the bill to the paisa (CO, mgo run of 0888d977a: a cash part for the VAT had to give change, and
                 *   the counter refused "change needs a cash part"). The bill's own total - VAT, rounding and all - is read from a
                 *   trial checkout in a savepoint that is always rolled back (nothing of it stays: rows, numbers, after-commit work),
                 *   then the real bill is one card part of exactly that total, no change.
                 */
                /*
                 * ⓘ the trial's money is a part with no method - the counter's own "cash into the till" ([[PosService::takeChangeFromCash()]]
                 *   counts a method-less part as cash). ⛔ Not the CASH method: in the demo it has no ledger, so PaymentMethod::isCash() is
                 *   false and its change was refused (CO, mgo run of 7de5acfcd).
                 */
                $total = $this->trialTotal(fn () => $bill([['amount' => bcmul(bcmul($rate, $qty, 2), '2', 2)]], 'trial'));
                if (bccomp($total, $min, 4) < 0) {
                    $refused[] = 'bill total '.$total.' is below the plan minimum';

                    continue;
                }
                // ⓘ the card's slip number - a bank method needs its reference (the counter's rule, CO mgo run of ca65a6e5c)
                DB::transaction(fn () => $bill([['payment_method_id' => $card->id, 'amount' => $total, 'emi_plan_id' => $plan->id, 'reference' => 'DEMO-EMI-0001']], 'card'));
                $run->count('retail installments');

                return;
            } catch (\Illuminate\Validation\ValidationException $e) {
                $refused[] = implode(' ', array_map('strval', array_merge(...array_values($e->errors()))));
            }
        }
        $run->note('retail: no EMI bill - '.($refused[0] ?? 'no product with stock and a price that reaches the plan\'s minimum'));
    }

    /** ⓘ the bill's total from a checkout that never stays - its savepoint is rolled back by the exception it ends with */
    private function trialTotal(\Closure $checkout): string
    {
        try {
            DB::transaction(function () use ($checkout): void {
                $done = $checkout();

                throw new TrialBill(bcadd((string) $done['invoice']->total, '0', 2));
            });
        } catch (TrialBill $trial) {
            return $trial->total;
        }

        throw new \LogicException('the trial checkout did not end in its rollback');
    }

    /**
     * ⓘ products the bill could carry (goods without a piece number): a price, and stock (in lots for a lot-tracked one, as the checkout takes it) for a quantity
     *   that reaches the plan's minimum - the dearest first, so the quantity stays small. A few, the checkout decides.
     *
     * @return list<array{0: Warehouse, 1: Product, 2: string, 3: string}>
     */
    private function emiCandidates(CashTill $till, ?Customer $customer, string $min): array
    {
        $branchId = $till->branch_id ?? CompanyContext::branchId();
        $warehouses = Warehouse::query()->where(fn ($q) => $q->where('branch_id', $branchId)->orWhere('is_default', true))
            ->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [(int) $branchId])->orderByDesc('is_default')->orderBy('id')->get();
        $stock = app(StockService::class);
        $lots = app(BatchAllocator::class);
        $prices = app(SalesPrice::class);
        $found = [];
        // ⓘ no IMEI/serial goods - the counter asks for the piece's number (CO, mgo run of 0888d977a: the mobile shop's dearest)
        $products = Product::query()->where('is_active', true)->where('track_serial', false)->orderBy('id')->limit(400)->get()
            ->map(fn (Product $p): array => [$p, (string) $prices->for($customer, $p, today()->toDateString())->price])
            ->filter(fn (array $pr): bool => bccomp($pr[1], '0', 4) > 0)
            ->sort(fn (array $a, array $b): int => bccomp($b[1], $a[1], 4));
        foreach ($warehouses as $warehouse) {
            foreach ($products as [$product, $rate]) {
                $qty = bccomp($rate, $min, 4) >= 0 ? '1' : (string) \App\Core\Support\Money::ceilWhole(bcdiv($min, $rate, 4));
                if ((int) $qty > 50 || bccomp($stock->availableQty($product, $warehouse), $qty, 4) < 0) {
                    continue;
                }
                if ($product->track_batch) {
                    $inLots = array_reduce($lots->preview($product, $warehouse, $qty), fn (string $s, array $x): string => bcadd($s, (string) $x['qty'], 4), '0');
                    if (bccomp($inLots, $qty, 4) < 0) {
                        continue;
                    }
                }
                $found[] = [$warehouse, $product, $qty, bcadd($rate, '0', 2)];
                if (count($found) >= 5) {
                    return $found;
                }
            }
        }

        return $found;
    }

    private function seeded(DemoRun $run, CashTill $till): void
    {
        // ⓘ the seeder refuses an open shift of this user or till - then only the parts without the counter run
        $open = app(ShiftService::class)->openFor((int) $run->user->id) !== null
            || CounterShift::query()->open()->where('cash_till_id', $till->id)->exists();
        if ($open) {
            $run->note('retail: a shift is open on the main till or for the shop user - no counter bills, held bill or tax-free bill');
        }

        $seeder = app(RetailDemoSeeder::class);
        try {
            $added = DB::transaction(fn (): array => $seeder->run($run->company, $run->user, $open ? null : $till));
        } catch (\Throwable $e) {
            $run->note('retail: the retail rows stopped and were rolled back - '.$e->getMessage());

            return;
        }
        foreach ($added as $list => $n) {
            if ($n > 0) {
                $run->count('retail '.$list, $n);
            }
        }
        foreach ($seeder->notes() as $note) {
            $run->note('retail: '.$note);
        }
    }

    /** ⓘ [[GiftCardService::sell()]] - the gift card screen's own path: the buyer pays into the main till, 2151 holds the card */
    private function giftCards(DemoRun $run, CashTill $till): void
    {
        if ($till->account_id === null) {
            $run->note('retail: the main till has no account - no gift cards');

            return;
        }
        $cards = app(GiftCardService::class);
        $buyer = collect($run->customers)->first();

        foreach (self::GIFT_CARDS as $i => $amount) {
            $note = RetailDemoSeeder::MARK.': gift card '.($i + 1);
            if (GiftCard::query()->where('kind', GiftCard::GIFT)->where('note', $note)->exists()) {
                continue;
            }
            try {
                DB::transaction(function () use ($cards, $amount, $till, $note, $buyer): void {
                    $card = $cards->sell($amount, (int) $till->account_id, null, today()->addYear()->toDateString(), $note);
                    $cards->describe($card, ['buyer_name' => $buyer?->name(), 'message' => 'Happy shopping', 'delivery' => null], GiftCard::SOLD);
                });
                $run->count('retail gift_cards');
            } catch (\Throwable $e) {
                $run->note('retail: gift card '.($i + 1).' refused - '.$e->getMessage());
            }
        }
    }
}
