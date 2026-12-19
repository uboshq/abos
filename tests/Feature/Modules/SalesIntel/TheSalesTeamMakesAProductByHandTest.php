<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Licence\LicenceReader;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use App\Modules\MasterData\Models\Unit;
use App\Modules\SalesIntel\Models\ProductPrice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ নতুন পণ্য হাতে — নমুনা v7 (মালিক, ৮ ডিসেম্বর ২০২৬: "চেক করে ওকে করো"; সমন্বয়কের শেষ যাচাই)।
 *
 * ⛔ যা পাহারা দেয়:
 * - শুধু সেলস ইন্টেলিজেন্সের সংস্করণে পপআপ; পণ্য বসে একই টেবিলে, নম্বর-ধারার কোড, বড় প্যাক আর তিন দর একসাথে।
 * - দর ভুল হলে পণ্যটাও বসে না (একই লেনদেন); দর দিলে তারিখ লাগবেই।
 * - একই নাম দুবার নয় — মজুদের নিয়ম।
 * - পুরো ABOS-এ বোতামটা মজুদের "নতুন পণ্য" পাতা খোলে — দুই রকম ফর্ম নয়।
 * - মাস্টারের চাবি আছে কিন্তু পণ্য বানানোর চাবি নেই — বোতাম নেই, আর হাতে পাঠালে 403।
 */
final class TheSalesTeamMakesAProductByHandTest extends TestCase
{
    use RefreshDatabase;

    private string $secretKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    protected function tearDown(): void
    {
        File::delete(storage_path('app/'.LicenceReader::PATH));

        parent::tearDown();
    }

    private function onlySalesIntel(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        config(['abos.licence.public_key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'abos.licence.enforced' => true]);
        $claims = (string) json_encode(['edition' => 'sales_intel', 'buyer' => 'ক', 'issued_to' => 'test.abos', 'companies' => 0], JSON_UNESCAPED_UNICODE);
        File::put(storage_path('app/'.LicenceReader::PATH), (string) json_encode([
            'claims' => $claims, 'signature' => base64_encode(sodium_crypto_sign_detached($claims, $this->secretKey)),
        ]));
        app(LicenceReader::class)->forget();
    }

    /** @return array<string, mixed> */
    private function form(array $extra = []): array
    {
        $pcs = (int) Unit::query()->where('code', 'PCS')->value('id');
        $carton = Unit::query()->where('id', '!=', $pcs)->value('id');

        return $extra + [
            'name_en' => 'Mango Juice 250ml', 'name_bn' => 'আমের জুস 250ml', 'unit_id' => $pcs,
            'packs' => [['unit_id' => $carton, 'per_qty' => '24']],
            'company_rate' => '20.00', 'distributor_rate' => '21.50', 'outlet_rate' => '25.00', 'effective_from' => '2026-12-08',
        ];
    }

    public function test_the_sales_intel_edition_makes_a_product_with_its_pack_and_three_rates_in_one_go(): void
    {
        $this->onlySalesIntel();
        $this->get(route('sales_intel.products.index'))->assertOk()
            ->assertSee('data-opens="si-new-product"', false)->assertSee('id="si-new-product"', false);

        $this->post(route('sales_intel.products.store'), $this->form())->assertSessionHasNoErrors()
            ->assertRedirect(route('sales_intel.products.index'));

        $p = Product::query()->where('name_en', 'Mango Juice 250ml')->firstOrFail();
        $this->assertNotSame('', (string) $p->code, '⛔ নম্বর-ধারার কোড বসেনি');
        // ⛔ তালিকায় পণ্যটা সত্যিই দেখা যায় — ১৯ ডিসেম্বর একটা ভাঙা উদ্ধৃতিচিহ্ন (:view-url=""fn …) পুরো টেবিলকে লেখা বানিয়ে দিয়েছিল,
        //    পাতা তবু 200 (mgo-র হাঁটা, ২০ ডিসেম্বর ২০২৬)
        $this->get(route('sales_intel.products.index'))->assertOk()->assertSee((string) $p->code)->assertDontSee(':view-url=', false);
        $this->assertSame('24', rtrim(rtrim((string) ProductUnit::query()->where('product_id', $p->id)->where('factor', '>', 1)->value('factor'), '0'), '.'));
        $price = ProductPrice::query()->where('product_id', $p->id)->firstOrFail();
        // হাতে: তিন দর যেমন লেখা, তেমনই
        $this->assertSame(['20.00', '21.50', '25.00'], [
            number_format((float) $price->company_rate, 2, '.', ''), number_format((float) $price->distributor_rate, 2, '.', ''),
            number_format((float) $price->outlet_rate, 2, '.', ''),
        ]);
        $this->assertSame('2026-12-08', $price->effective_from->toDateString());

        // ⓘ "রাখুন, আরেকটা" — পপআপ আবার খোলে
        $this->post(route('sales_intel.products.store'), $this->form(['name_en' => 'Lemon Drink 500ml', 'name_bn' => '', 'another' => '1']))
            ->assertRedirect(route('sales_intel.products.index', ['new' => 1]));
        $this->get(route('sales_intel.products.index', ['new' => 1]))->assertSee('data-open-now', false);
    }

    public function test_a_bad_rate_keeps_the_product_out_and_a_rate_needs_its_date(): void
    {
        $this->onlySalesIntel();
        $before = Product::query()->count();

        $this->post(route('sales_intel.products.store'), $this->form(['company_rate' => 'abc']))->assertSessionHasErrors();
        $this->assertSame($before, Product::query()->count(), '⛔ দর ভুল, অথচ পণ্যটা বসে গেল');

        $this->post(route('sales_intel.products.store'), $this->form(['effective_from' => '']))->assertSessionHasErrors('effective_from');
        $this->assertSame($before, Product::query()->count());

        // ⓘ একই নাম দুবার নয় — মজুদের নিয়ম
        $this->post(route('sales_intel.products.store'), $this->form())->assertSessionHasNoErrors();
        $this->post(route('sales_intel.products.store'), $this->form(['packs' => [['unit_id' => '', 'per_qty' => '']]]))->assertSessionHasErrors();
        $this->assertSame($before + 1, Product::query()->count(), '⛔ একই নামের পণ্য দুবার বসল');
    }

    public function test_the_full_abos_sends_the_button_to_inventory_and_the_master_key_alone_makes_nothing(): void
    {
        $this->get(route('sales_intel.products.index'))->assertOk()
            ->assertSee(route('inventory.product.create'), false)->assertDontSee('id="si-new-product"', false);

        $this->onlySalesIntel();
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]);
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        CompanyContext::forCompany(CompanyContext::id(), fn () => $clerk->givePermissionTo(['sales_intel.view', 'sales_intel.master.view', 'sales_intel.master.manage']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($clerk->fresh());

        $this->get(route('sales_intel.products.index'))->assertOk()->assertDontSee('data-opens="si-new-product"', false);
        $before = Product::query()->count();
        $this->post(route('sales_intel.products.store'), $this->form())->assertForbidden();
        $this->assertSame($before, Product::query()->count());
    }
}
