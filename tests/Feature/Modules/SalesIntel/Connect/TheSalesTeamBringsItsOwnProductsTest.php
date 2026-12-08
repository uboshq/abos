<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ পণ্য তোলা সেলস ইন্টেলিজেন্সের ভেতর থেকে — পরিকল্পনার কাজ ১৩ ("শুধু সেলস ইন্টেলিজেন্স" সংস্করণ; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - পণ্য বসে একই পণ্যের টেবিলে (inv_products) — Inventory-র তালিকায় একই পণ্য, আলাদা খাতা নয়।
 * - Inventory-র নিয়মই: একটা সারিতে ভুল (অজানা একক, আগে থেকে থাকা কোড) থাকলে কিছুই বসে না।
 * - মাস্টারের চাবি আছে কিন্তু পণ্য বানানোর চাবি নেই: তালিকায় "পণ্য" দেখায় না, আর হাতে পাঠালে "ধরন ভুল" — 500 নয়, কিছু বসে না।
 */
final class TheSalesTeamBringsItsOwnProductsTest extends TestCase
{
    use RefreshDatabase;

    private const HEAD = 'code,name_en,name_bn,barcode,brand,category,unit,tax,purchase_price,sale_price,reorder_level';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Storage::fake('local');

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    /** @param  list<string>  $lines */
    private function check(array $lines): \Illuminate\Testing\TestResponse
    {
        $file = UploadedFile::fake()->createWithContent('products.csv', "\u{FEFF}".implode("\n", $lines)."\n");

        return $this->post(route('sales_intel.connect.import.check'), ['kind' => 'products', 'file' => $file]);
    }

    public function test_a_clean_file_lands_in_the_one_product_table(): void
    {
        $this->get(route('sales_intel.connect.import', ['kind' => 'products']))->assertOk()
            ->assertSee(__('sales_intel::import.kind.products'));
        $csv = $this->get(route('sales_intel.connect.import.template', 'products'))->assertOk()->streamedContent();
        $this->assertStringContainsString('name_en', $csv);

        $this->check([self::HEAD, 'SI-P-001,Mango Juice 250ml,আমের জুস,,,,PCS,,20,25,', 'SI-P-002,Lemon Drink 500ml,,,,,PCS,,30,38,'])
            ->assertRedirect(route('sales_intel.connect.import', ['kind' => 'products']));
        $checked = session('si_import');
        $this->assertSame(['new' => 2, 'update' => 0, 'stop' => 0], $checked['counts']);

        $this->post(route('sales_intel.connect.import.store'), ['token' => $checked['token']])->assertSessionHasNoErrors();

        $juice = Product::query()->where('code', 'SI-P-001')->firstOrFail();
        $this->assertSame('আমের জুস', $juice->name_bn);
        $this->assertTrue(Product::query()->where('code', 'SI-P-002')->exists(), '⛔ পণ্য একই টেবিলে বসেনি');
    }

    public function test_one_wrong_row_keeps_every_product_out(): void
    {
        $before = Product::query()->count();
        $taken = (string) Product::query()->whereNotNull('code')->value('code');

        $this->check([self::HEAD,
            'SI-P-010,Fine Row,,,,,PCS,,10,12,',
            'SI-P-011,Bad Unit,,,,,BOXES-OF-NOTHING,,10,12,',   // একক নেই
            $taken.',Taken Code,,,,,PCS,,10,12,',               // কোড আগে থেকে আছে
        ]);
        $checked = session('si_import');
        $this->assertSame(1, $checked['counts']['new']);
        $this->assertSame(2, $checked['counts']['stop']);

        $this->post(route('sales_intel.connect.import.store'), ['token' => $checked['token']])->assertSessionHasErrors('file');
        $this->assertSame($before, Product::query()->count(), '⛔ ভুল ফাইলের ঠিক সারিটা ঢুকে গেল');
    }

    public function test_the_master_key_alone_does_not_make_products(): void
    {
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]);
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        CompanyContext::forCompany(CompanyContext::id(), fn () => $clerk->givePermissionTo(['sales_intel.view', 'sales_intel.master.manage']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($clerk->fresh());

        $this->get(route('sales_intel.connect.import'))->assertOk()
            ->assertSee(__('sales_intel::import.kind.outlets'))
            ->assertDontSee('value="products"', false);
        $this->get(route('sales_intel.connect.import.template', 'products'))->assertNotFound();

        $before = Product::query()->count();
        $this->check([self::HEAD, 'SI-P-020,Sneaky,,,,,PCS,,1,2,'])->assertSessionHasErrors('kind');
        $this->assertSame($before, Product::query()->count());
    }
}
