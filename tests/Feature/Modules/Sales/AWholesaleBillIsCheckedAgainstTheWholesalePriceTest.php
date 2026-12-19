<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\InvoiceExtra;
use App\Modules\Sales\Models\PricingRule;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ দোকান খুচরাও বেচে, পাইকারিও (মালিক, MRG ২০ ডিসেম্বর ২০২৬)।
 *
 * কাউন্টারে "পাইকারি বিক্রি" বাছলে দামের পাহারার মান দাম = পণ্যের পাইকারি দর। ⛔ পাহারা ঢিলা হয় না: একই সহনশীলতা,
 * পাইকারি দরের নিচে বেশি নামলে আটকায়; পাইকারি দর না থাকলে আগের সাধারণ দামই মান। আর সাধারণ বিক্রিতে পাইকারি দর লিখলে
 * আগের মতোই আটকায় — ধরনটা না বলে পাইকারি দামে বেচা যায় না।
 */
class AWholesaleBillIsCheckedAgainstTheWholesalePriceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $settings = app(SettingsService::class);
        $settings->set(PricingRule::POLICY, PricingRule::BLOCK);
        $settings->set(PricingRule::TOLERANCE, 5);
        $settings->set(PricingRule::BELOW, true);
        $settings->set(PricingRule::ABOVE, true);
        $settings->flush();
    }

    /** সাধারণ দাম ১,০০০, পাইকারি দর ৮০০ (বা নেই) */
    private function product(?string $wholesale = '800'): Product
    {
        $product = Product::query()->orderBy('id')->firstOrFail();
        $product->forceFill(['sale_price' => '1000', 'wholesale_price' => $wholesale])->save();

        return $product->fresh();
    }

    private function bill(Product $product, string $rate, bool $wholesale)
    {
        $line = ['product_id' => $product->id, 'qty' => '1', 'rate' => $rate];

        if ($wholesale) {
            $line['price_basis'] = InvoiceExtra::WHOLESALE;
        }

        return app(SalesInvoiceService::class)->create([
            'customer_id' => Customer::query()->value('id'),
            'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'),
            'trx_date' => now()->toDateString(),
        ], [$line]);
    }

    public function test_a_wholesale_bill_at_the_wholesale_price_passes(): void
    {
        $this->assertNotNull($this->bill($this->product(), '800', true)->id);
    }

    public function test_the_wholesale_price_on_a_regular_sale_is_still_refused(): void
    {
        $product = $this->product();

        $this->expectException(ValidationException::class);
        $this->bill($product, '800', false);
    }

    public function test_far_below_the_wholesale_price_is_still_refused(): void
    {
        $product = $this->product();

        $this->expectException(ValidationException::class);
        $this->bill($product, '600', true);
    }

    public function test_with_no_wholesale_price_the_regular_price_stays_the_standard(): void
    {
        $product = $this->product(null);

        $this->assertNotNull($this->bill($product, '1000', true)->id, 'পাইকারি দর নেই — সাধারণ দামে বেচা আটকে গেছে।');

        $this->expectException(ValidationException::class);
        $this->bill($product, '800', true);
    }
}
