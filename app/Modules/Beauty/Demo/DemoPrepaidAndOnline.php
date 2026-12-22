<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Demo;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Http\Controllers\PrepaidSaleController;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;

/**
 * Demo parts CO found empty on Demo Salon (19 Dec 2026): no bill paid from a package or a membership, and no online
 * booking. Each part is keyed, so a second run finds its rows and adds nothing.
 *
 * Used by [[BeautyDemoSeeder]] only; it relies on that class's branches, customers, services, products, flow and book().
 */
trait DemoPrepaidAndOnline
{
    /** @return array<string, int> rows added by this run (0 = already there, as in [[DemoExtras::extras()]]) */
    private function prepaidAndOnline(?int $by): array
    {
        return [
            'package_bill' => $this->prepaidBill(0, 'CUT', Holding::PACKAGE, 'Haircut x5', 700, $by),
            'membership_bill' => $this->prepaidBill(1, 'BLOW', Holding::MEMBERSHIP, 'Glow club', 701, $by),
            'online' => $this->onlineBookings($by),
        ];
    }

    /**
     * The desk sells the plan (receipt into the till, then the holding - the [[PrepaidSaleController::store()]] way), the
     * guest comes yesterday, and the bill takes the service from the package; a membership's free session or discount is
     * applied by the bill itself ([[MembershipBenefits]]). A shampoo bought in the chair keeps the bill above zero, so the
     * cashier still takes money at the counter.
     *
     * The guest is customers[n % count] - the one whose home branch is this branch (the branch wall refuses others).
     */
    private function prepaidBill(int $branchIndex, string $code, string $kind, string $plan, int $n, ?int $by): int
    {
        $branch = $this->branches[$branchIndex] ?? null;
        $customer = $this->customers[$n % count($this->customers)] ?? null;
        $planId = ($kind === Holding::PACKAGE ? PackagePlan::query() : MembershipPlan::query())->where('name_en', $plan)->value('id');
        if ($branch === null || $customer === null || $planId === null) {
            return 0;
        }

        return (int) CompanyContext::inBranch($branch, function () use ($branchIndex, $branch, $code, $kind, $planId, $customer, $n, $by): int {
            $new = ! Appointment::query()->where('idempotency_key', 'bwdemo:prepaid:'.$n)->exists();
            $holding = $this->sellPlan($kind, (int) $planId, $customer, $branch, 'desk:bwdemo-'.$kind.'-'.$n, $by);
            $id = $this->book($branchIndex, $code, CarbonImmutable::today()->subDay(), $n, 'bwdemo:prepaid:'.$n, $by);
            if ($id === null) {
                return 0;
            }
            $state = (string) Appointment::query()->whereKey($id)->value('state');
            foreach ([BookingFlow::REQUESTED => BookingFlow::CONFIRMED, BookingFlow::CONFIRMED => BookingFlow::ARRIVED, BookingFlow::ARRIVED => BookingFlow::IN_SERVICE] as $from => $to) {
                if ($state === $from) {
                    $this->flow->move($id, $to, $by);
                    $state = $to;
                }
            }
            $warehouse = (int) ($this->warehouses[$branch] ?? reset($this->warehouses))->id;
            if ($state === BookingFlow::IN_SERVICE) {
                $line = AppointmentLine::query()->where('appointment_id', $id)->orderBy('id')->first();
                $pick = $kind === Holding::PACKAGE && $line !== null ? [(int) $line->id => 'package:'.$holding] : [];
                $products = [['product_id' => $this->products['SHAMPOO'], 'qty' => '1', 'rate' => null, 'by' => null, 'professional_id' => $line?->professional_id]];
                app(BeautyCheckout::class)->billBooking($id, $warehouse, $products, [], null, $pick);
            }
            $invoiceId = Appointment::query()->whereKey($id)->value('sales_invoice_id');
            $invoice = $invoiceId === null ? null : SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at')->find((int) $invoiceId);
            if ($invoice === null) {
                return 0;
            }
            if ($invoice->status === DocumentStatus::DRAFT) {
                $this->takePayment($invoice, $warehouse, (int) app(CashTillService::class)->ensurePrimaryTill()->account_id, 'bwdemo:pay:'.$n);
            }

            return $new ? 1 : 0;
        });
    }

    /** One desk sale of a plan, today (the day-end lists a sale on the day its row is made - receipt and sale on one date); the same key again returns the first sale's holding */
    private function sellPlan(string $kind, int $planId, int $customer, int $branch, string $key, ?int $by): int
    {
        $found = app(PrepaidStore::class)->findSale($key);
        if ($found !== null) {
            return $found;
        }
        $engine = app(PrepaidEngine::class);
        $day = CarbonImmutable::today();
        $quote = $engine->quote($kind, $planId, $branch, null, $customer);
        $vouchers = app(VoucherService::class);
        $till = (int) app(CashTillService::class)->ensurePrimaryTill()->account_id;
        $receipt = $vouchers->post($vouchers->create([
            'type' => Voucher::RECEIPT, 'trx_date' => $day->toDateString(), 'branch_id' => $branch, 'narration' => 'Demo: '.$kind.' sold at the desk',
            'origin' => Voucher::ORIGIN_COUNTER, 'party_type' => 'customer', 'party_id' => $customer,
        ], $vouchers->twoLineEntry(Voucher::RECEIPT, (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id, $till, $quote['total'])));

        return $engine->issue($kind, $planId, $customer, $branch, $quote['total'], PrepaidSaleController::SOURCE, (int) $receipt->id, $key, $by, $day);
    }

    /**
     * Online bookings for the coming days, booked as the web page books them (channel "web") and confirmed, as a proved
     * phone code confirms them ([[\App\Modules\Beauty\Services\Digital\WebBookings::prove()]]).
     * ⛔ Not through WebBookings::hold(): that texts a code to the guest's phone, and the demo phone numbers are not ours.
     */
    private function onlineBookings(?int $by): int
    {
        $made = 0;
        foreach (['CUT', 'FACIAL', 'MANI', 'BLOW'] as $k => $code) {
            $n = 800 + $k;
            $new = ! Appointment::query()->where('idempotency_key', 'bwdemo:web:'.$n)->exists();
            // ⓘ সেদিন শাখা বা কর্মী ছুটিতে হলে পরের দিন — সপ্তাহের যে দিনেই চালানো হোক চারটাই বসে (rest2 রান, মঙ্গলবারে ২টা)
            $id = null;
            for ($try = 0; $id === null && $try < 7; $try++) {
                $id = $this->book($k % 2, $code, CarbonImmutable::today()->addDays(1 + $k + $try), $n, 'bwdemo:web:'.$n, null, 'web');
            }
            if ($id === null) {
                continue;
            }
            if (Appointment::query()->whereKey($id)->value('state') === BookingFlow::REQUESTED) {
                $this->flow->move($id, BookingFlow::CONFIRMED, $by, 'web: phone code proved');
            }
            $made += $new ? 1 : 0;
        }

        return $made;
    }
}
