<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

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
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ খাতহীন নগদ উপায় থেকেও ফেরত (CO, ২০ ডিসেম্বর ২০২৬) — নতুন কোম্পানির CASH খাত ছাড়া বসে, আর কাউন্টার তার ভাগকে নগদ মানত না:
 *   ১,০০০ দিয়ে ৭০০-র বিলে "ফেরত দিতে হলে নগদের ভাগ লাগবে" ([[PosService::takeChangeFromCash()]] → `isCashKind()`)।
 *
 * ভাঙার উপায়: `isCashKind()` আবার `isCash()` করলে প্রথম পরীক্ষা লাল; ব্যাংকের ভাগকেও নগদ ধরলে দ্বিতীয়টা লাল।
 */
final class ACashMethodWithNoLedgerGivesChangeTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();
    }

    public function test_a_cash_method_with_no_ledger_gives_the_change_from_the_drawer(): void
    {
        $cash = PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'NOLEDGER', 'name_en' => 'Cash (no ledger)', 'name_bn' => 'নগদ (খাতহীন)',
            'kind' => 'cash', 'account_id' => null, 'is_active' => true,
        ]);

        $this->checkout('700', ['paid' => '1000', 'payments' => [
            ['payment_method_id' => (string) $cash->id, 'amount' => '1000'],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(0, bccomp(SalesInvoice::query()->latest('id')->firstOrFail()->dueAmount(), '0', 4),
            'খাতহীন নগদে ১,০০০ দিয়ে ৭০০-র বিল শোধ হয়নি — ফেরতটা ড্রয়ার থেকে যাওয়ার কথা।');
    }

    public function test_a_bank_part_still_gives_no_change(): void
    {
        $bank = Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-NOCHG', 'name_en' => 'Test Bank', 'name_bn' => 'Test Bank',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
        $method = PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'NOCHGBANK', 'name_en' => 'Test Bank', 'name_bn' => 'Test Bank',
            'kind' => 'bank', 'account_id' => $bank->id, 'needs_reference' => true, 'is_active' => true,
        ]);

        $this->checkout('700', ['paid' => '1000', 'payments' => [
            ['payment_method_id' => (string) $method->id, 'amount' => '1000', 'reference' => 'NOCHG-1'],
        ]])->assertSessionHasErrors('payments');
    }

    /** @param  array<string, mixed>  $money */
    private function checkout(string $rate, array $money): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => $rate]],
            ...$money,
        ]);
    }
}
