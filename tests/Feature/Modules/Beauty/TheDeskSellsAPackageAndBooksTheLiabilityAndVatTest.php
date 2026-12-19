<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Models\LedgerEntry;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Wallet;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Tax;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ আগাম বিক্রি ([[\App\Core\Engines\Prepaid\PrepaidEngine::issue()]], ডেস্ক [[PrepaidSaleController]]): টাকার রসিদ গ্রাহকের অগ্রিমে,
 * বিক্রি পাওনা ডেবিট করে দায় (২১৫৭/২১৫১) আর ভ্যাট বিক্রির দিনেই; দুবার চাপলে একবার; দাম বদলালে থামে; ওয়ালেটে ভ্যাট নয়।
 */
final class TheDeskSellsAPackageAndBooksTheLiabilityAndVatTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private Customer $guest;

    private PackagePlan $plan;

    private ?Tax $vat;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);

        $this->guest = Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), '01719000991', 'Mitu PSX', $this->branch));
        $product = Product::query()->create(['code' => 'BW-FACIAL-PSX', 'name_en' => 'Facial PSX', 'is_service' => true, 'sale_price' => '1200',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'FACIAL-PSX', 'name_en' => 'Facial PSX',
            'duration_min' => 60, 'price' => '1200', 'product_id' => $product->id]);
        $this->vat = Tax::query()->where('kind', 'vat')->where('rate', '>', 0)->orderBy('id')->first();
        $this->plan = PackagePlan::query()->create(['name_en' => 'Facial x5 PSX', 'price' => '5000', 'lines' => [(string) $service->id => 5],
            'validity_days' => 180, 'vat_rate_id' => $this->vat?->id, 'is_active' => true]);
        $this->account = (int) app(VoucherService::class)->moneyAccounts()->first()->id;
    }

    private function moved(string $code, string $side): string
    {
        return bcadd((string) LedgerEntry::query()->where('account_id', StandardChart::accountFor($code)->id)->sum($side), '0', 2);
    }

    private function net(string $code): string
    {
        return bcsub($this->moved($code, 'debit'), $this->moved($code, 'credit'), 2);
    }

    public function test_the_desk_sells_a_package_once_and_the_books_hold_the_liability_and_vat(): void
    {
        $quote = app(PrepaidEngine::class)->quote(Holding::PACKAGE, (int) $this->plan->id, $this->branch);
        $this->assertSame(bcadd($quote['net'], $quote['vat'], 4), $quote['total']);
        if ($this->vat !== null) {
            $this->assertSame(1, bccomp($quote['vat'], '0', 4), 'VAT on the sale day');
        }

        $this->get(route('beauty.prepaid.sell', $this->guest))->assertOk()->assertSee('data-sell-item="package:'.$this->plan->id.'"', false);

        $liability = $this->moved(StandardChart::SERVICE_PACKAGES, 'credit');
        $receivable = $this->net(StandardChart::RECEIVABLE);
        $form = ['item' => 'package:'.$this->plan->id, 'total' => $quote['total'], 'money_account_id' => $this->account, 'sale_key' => str_repeat('a', 32)];
        $this->post(route('beauty.prepaid.sell.store', $this->guest), $form)->assertSessionHasNoErrors()->assertRedirect(route('beauty.customer.show', $this->guest));
        $this->post(route('beauty.prepaid.sell.store', $this->guest), $form)->assertSessionHasNoErrors();

        $this->assertSame(1, PrepaidSale::query()->count(), 'the second press sold nothing');
        $package = Package::query()->where('customer_id', $this->guest->id)->sole();
        $this->assertSame(5, (int) $package->units_left);
        $this->assertSame(bcadd($quote['net'], '0', 2), bcadd((string) $package->price, '0', 2), 'the liability holds the net');
        $this->assertSame(bcadd($liability, $quote['net'], 2), $this->moved(StandardChart::SERVICE_PACKAGES, 'credit'));
        $this->assertSame($receivable, $this->net(StandardChart::RECEIVABLE), 'the receipt and the sale meet on the receivable — nothing left owing');
        $sale = PrepaidSale::query()->sole();
        $this->assertSame('bw_desk_receipt', $sale->source_type);
        $this->assertNotNull($sale->voucher_id);
    }

    public function test_a_changed_price_stops_the_sale_and_a_wallet_load_has_no_vat(): void
    {
        $this->post(route('beauty.prepaid.sell.store', $this->guest), ['item' => 'package:'.$this->plan->id, 'total' => '1',
            'money_account_id' => $this->account, 'sale_key' => str_repeat('b', 32)])->assertSessionHasErrors('item');
        $this->assertSame(0, PrepaidSale::query()->count());

        $this->post(route('beauty.prepaid.sell.store', $this->guest), ['item' => 'wallet', 'amount' => '750',
            'money_account_id' => $this->account, 'sale_key' => str_repeat('c', 32)])->assertSessionHasNoErrors();
        $wallet = Wallet::query()->where('customer_id', $this->guest->id)->sole();
        $this->assertSame('750.00', bcadd((string) $wallet->loaded, '0', 2));
        $this->assertSame('0.00', bcadd((string) PrepaidSale::query()->sole()->vat, '0', 2));
    }

    public function test_an_online_order_sells_through_the_same_door_once(): void
    {
        $engine = app(PrepaidEngine::class);
        $quote = $engine->quote(Holding::PACKAGE, (int) $this->plan->id, $this->branch);
        $first = $engine->issue(Holding::PACKAGE, (int) $this->plan->id, (int) $this->guest->id, $this->branch, $quote['total'], 'bw_web_order', 77, 'web:77');
        $again = $engine->issue(Holding::PACKAGE, (int) $this->plan->id, (int) $this->guest->id, $this->branch, $quote['total'], 'bw_web_order', 77, 'web:77');

        $this->assertSame($first, $again);
        $this->assertSame(1, Package::query()->where('customer_id', $this->guest->id)->count());
    }

    public function test_a_plan_is_made_and_taken_off_sale(): void
    {
        // ⓘ পুরনো এক-পাতার ছক এখন নতুন প্যাকেজ তালিকায় পাঠায় (CO ২০ ডিসেম্বর ২০২৬; [[APackageIsBuiltRowByRowAndASoldOneKeepsWhatItWasSoldWithTest]])
        $this->get(route('beauty.prepaid.plans'))->assertRedirect(route('beauty.package_plan.index'));
        $this->get(route('beauty.package_plan.index'))->assertOk()->assertSee($this->plan->name_en);
        $this->post(route('beauty.prepaid.plans.store'), ['kind' => 'membership', 'name_en' => 'Gold PSX', 'price' => '12000', 'period' => 'year'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bw_membership_plans', ['name_en' => 'Gold PSX', 'period' => 'year']);

        $this->post(route('beauty.prepaid.plans.toggle', ['package', $this->plan->public_id]))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->plan->fresh()->is_active);
    }
}
