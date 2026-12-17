<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\KindSetting;
use App\Modules\Sales\Models\RefillReminder;
use App\Modules\Sales\Services\CounterFeatures;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ আবার কেনার SMS খুচরা (walk-in) গ্রাহকের ফোনে নয় — ঐ নম্বর সবার বিলের, কারো ওষুধের খবর সেখানে যায় না
 *   (Apollo রিভিউ, ১৮ ডিসেম্বর ২০২৬)। ⓘ নাম-জানা গ্রাহকে নম্বর না লিখলে তাঁর নিজের নম্বর — আগের মতোই।
 */
final class AWalkInBuyerIsNotRemindedOnTheShopsPhoneTest extends TestCase
{
    use RefreshDatabase;

    private Customer $walkIn;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        $settings = app(SettingsService::class);
        $settings->set('sales.screen_pos', true);
        $settings->set(CounterFeatures::key('refill'), true);

        $kind = BusinessKind::query()->where('key', CounterFeatures::PHARMACY_KIND)->first()
            ?? BusinessKind::query()->create(['key' => CounterFeatures::PHARMACY_KIND, 'name_bn' => 'ফার্মেসি', 'name_en' => 'Pharmacy', 'sort' => 99, 'is_active' => true]);
        $kind->forceFill(['is_active' => true])->save();
        KindSetting::query()->create(['company_id' => $company->id, 'business_kind_id' => $kind->id, 'enabled' => true]);

        [$this->walkIn, $this->buyer] = Customer::query()->orderBy('id')->limit(2)->get()->all();
        $this->walkIn->forceFill(['phone' => '01700000001'])->save();
        $this->buyer->forceFill(['phone' => '01800000002', 'credit_limit' => 1000000])->save();
        $settings->set('sales.walkin_customer_id', $this->walkIn->id);
    }

    private function sell(Customer $customer, string $key, string $phone = ''): void
    {
        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'customer_id' => $customer->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
            'refill' => ['days' => '7', 'phone' => $phone],
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_a_walk_in_bill_without_a_typed_number_waits_for_nobody(): void
    {
        $this->sell($this->walkIn, 'wr-1');

        $this->assertSame(0, RefillReminder::query()->count(), '⛔ খুচরা গ্রাহকের সবার-ফোনে মনে করানো বসল।');
    }

    public function test_a_walk_in_bill_with_a_typed_number_uses_that_number(): void
    {
        $this->sell($this->walkIn, 'wr-2', '01911-000003');

        $this->assertSame('01911000003', RefillReminder::query()->firstOrFail()->phone);
    }

    public function test_a_known_buyer_falls_back_to_their_own_number(): void
    {
        $this->sell($this->buyer, 'wr-3');

        $this->assertSame('01800000002', RefillReminder::query()->firstOrFail()->phone);
    }
}
