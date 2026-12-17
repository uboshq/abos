<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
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
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ কিস্তির (EMI) পাতা কেবল নিজের বিল দেখায় — [[RetailBooksController::installments()]] (CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ যা ধরে: বাতিল বিল তালিকায় আসে না; অন্য কোম্পানির বিল আসে না; এক শাখায় বাঁধা কর্মী অন্য শাখার বিল দেখেন না, সব শাখার মালিক দেখেন।
 * ⚠️ 3606343cf-এ পাতা বাতিল বিল ছাঁকে না (`whereHas('invoice', …)`-এ কেবল তারিখ) — বাতিলের পরীক্ষা আজ লাল।
 */
final class TheInstallmentsPageKeepsToItsOwnBillsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private SalesInvoice $bill;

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

        $bank = Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-EMIQ', 'name_en' => 'City Bank', 'name_bn' => 'City Bank',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
        $card = PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'EMIQCARD', 'name_en' => 'City Bank card', 'name_bn' => 'City Bank card',
            'kind' => 'bank', 'account_id' => $bank->id, 'needs_reference' => true, 'is_active' => true,
        ]);
        $plan = app(EmiPlanService::class)->save(['payment_method_id' => $card->id, 'months' => 6, 'merchant_rate' => '3', 'min_amount' => '5000']);

        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'idempotency_key' => 'emi-own-1',
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '20000']],
            'paid' => '20000',
            'payments' => [['payment_method_id' => (string) $card->id, 'amount' => '20000', 'reference' => 'APR-EMQ', 'emi_plan_id' => (string) $plan->id]],
        ])->assertSessionHasNoErrors();
        $this->bill = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertTrue($this->listed(), 'প্রস্তুতিটাই ভুল — কিস্তির বিল পাতায় নেই।');
    }

    public function test_a_cancelled_bill_is_not_listed(): void
    {
        DB::table('sal_invoices')->where('id', $this->bill->id)->update(['status' => DocumentStatus::CANCELLED, 'cancelled_at' => now()]);

        $this->assertFalse($this->listed(), '⛔ বাতিল বিল কিস্তির পাতায় এল।');
    }

    public function test_another_companys_bill_is_not_listed(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        DB::table('sal_invoices')->where('id', $this->bill->id)->update(['company_id' => $other->id]);
        DB::table('sal_counter_emis')->where('sales_invoice_id', $this->bill->id)->update(['company_id' => $other->id]);

        $this->assertFalse($this->listed(), '⛔ অন্য কোম্পানির কিস্তির বিল এল।');
    }

    public function test_a_branch_clerk_does_not_see_another_branchs_bill_but_the_owner_does(): void
    {
        $here = (int) $this->company->defaultBranch()?->id;
        $away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'EMI-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;
        DB::table('sal_invoices')->where('id', $this->bill->id)->update(['branch_id' => $away]);
        $this->assertTrue($this->listed(), 'সব শাখার মালিক অন্য শাখার বিলও দেখেন।');

        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $here, 'view_all_branches' => false]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $clerk->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $here]);
        Permission::findOrCreate('pos.view', 'web');
        $clerk->givePermissionTo('pos.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($clerk->fresh());
        CompanyContext::set($this->company->id, $here);

        $this->assertFalse($this->listed(), '⛔ এক শাখার কর্মী অন্য শাখার কিস্তির বিল দেখলেন।');
    }

    private function listed(): bool
    {
        return collect($this->get(route('pos.installments'))->assertOk()->viewData('rows'))
            ->contains(fn (array $row) => ($row[0]['text'] ?? null) === $this->bill->document_no);
    }
}
