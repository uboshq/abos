<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কিস্তির পাতা (pos.installments) — কার্ডে কিস্তির বিল, ব্যাংক, মেয়াদ, হার আর চার্জসহ (মালিক, ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ প্রস্তুতি [[ACardSaleInInstalmentsPaysTheShopLessTheBankChargeTest]]-এর ছাঁচে; হিসাব সেখানে ঢাকা, এখানে কেবল পাতা।
 *
 * ভাঙার উপায়: [[RetailBooksController::installments()]] CounterEmi না পড়লে, বা নগদ বিলও দেখালে — এই পরীক্ষা লাল।
 */
final class TheInstallmentsPageListsEmiBillsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_shows_the_emi_bill_and_not_a_cash_bill(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $product = Product::query()->firstOrFail();

        $bank = Account::query()->create([
            'company_id' => $company->id, 'code' => '1102-EMIP', 'name_en' => 'City Bank', 'name_bn' => 'City Bank',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
        $card = PaymentMethod::query()->create([
            'company_id' => $company->id, 'code' => 'EMIPCARD', 'name_en' => 'City Bank card', 'name_bn' => 'City Bank card',
            'kind' => 'bank', 'account_id' => $bank->id, 'needs_reference' => true, 'is_active' => true,
        ]);
        $plan = app(EmiPlanService::class)->save(['payment_method_id' => $card->id, 'months' => 12, 'merchant_rate' => '4.5', 'min_amount' => '5000']);

        $sell = fn (array $money, string $key) => $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $warehouse->id,
            'idempotency_key' => $key,
            'lines' => [['product_id' => $product->id, 'qty' => '1', 'rate' => '20000']],
            ...$money,
        ])->assertSessionHasNoErrors();

        // ⓘ কার্ডে ঠিক বিলের অঙ্ক — কার্ডে বেশি নিলে ফেরত হয় না ([[ACardSaleInInstalmentsPaysTheShopLessTheBankChargeTest]]-এর একই ছাঁচ)
        $sell(['paid' => '20000', 'payments' => [
            ['payment_method_id' => (string) $card->id, 'amount' => '20000', 'reference' => 'APR-EMI', 'emi_plan_id' => (string) $plan->id],
        ]], 'emi-page-1');
        $emiBill = SalesInvoice::query()->latest('id')->firstOrFail();

        $sell(['paid' => '100000'], 'emi-page-2');
        $cashBill = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertNotSame($emiBill->id, $cashBill->id, 'প্রস্তুতিটাই ভুল — দ্বিতীয় বিল হয়নি।');

        $rows = collect($this->get(route('pos.installments'))->assertOk()->viewData('rows'))->keyBy(fn (array $row) => $row[0]['text']);

        $this->assertTrue($rows->has($emiBill->document_no), '⛔ কিস্তির বিল কিস্তির পাতায় নেই।');
        $this->assertFalse($rows->has($cashBill->document_no), '⛔ নগদ বিল কিস্তির পাতায় এল।');
        $this->assertSame('12', $rows[$emiBill->document_no][4]['text'], '⛔ কিস্তির মেয়াদ ১২ মাস দেখায় না।');
        $this->assertSame('4.5%', $rows[$emiBill->document_no][6]['text'], '⛔ ব্যাংকের হার ৪.৫% দেখায় না।');
    }
}
