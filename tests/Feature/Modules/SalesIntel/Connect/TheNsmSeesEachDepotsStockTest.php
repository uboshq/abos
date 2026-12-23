<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Http\Controllers\DepotStockController;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\StockCount;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ডিপোর মজুদ দেখা — পরিকল্পনার গ-৫-এর বাকি অর্ধেক (নমুনা v6-এর পর্দা ২৪ "দেখবেন: NSM"; ১০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - ডিফল্টে প্রতিটা ডিপোর শেষ দিনের ছবি — পুরোনো দিনের সারি নয়, আর দুই ডিপোর শেষ দিন আলাদা হলেও দুটোই।
 * - তারিখ বাছলে কেবল সেই দিন; ভুল বা ভবিষ্যতের তারিখে পাতা ভাঙে না (শেষ দিনে ফেরে)।
 * - শূন্য = "শেষ" লেখা থাকে।
 * - চাবি `sales_intel.report` ছাড়া 403; অন্য কোম্পানির মজুদ দেখা যায় না।
 */
final class TheNsmSeesEachDepotsStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $rahman;

    private Distributor $karim;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $this->karim = Distributor::query()->create(['code' => 'D-0218', 'name' => 'করিম এন্টারপ্রাইজ', 'territory_id' => $territory->id]);
        [$this->a, $this->b] = Product::query()->whereNotNull('code')->orderBy('id')->limit(2)->get()->all();
    }

    private function recordCount(Distributor $d, Product $p, string $day, string $qty): void
    {
        StockCount::query()->create(['distributor_id' => $d->id, 'product_id' => $p->id, 'as_of' => $day, 'qty' => $qty]);
    }

    public function test_by_default_each_depot_shows_its_own_last_day_only(): void
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $older = now()->subDays(3)->toDateString();
        // ⓘ পুরোনো দিনের সংখ্যা স্বতন্ত্র — "911" পাতার যেকোনো টোকেন বা ফাইলের নামেও থাকতে পারত (sdp6-এ তাই লাল হয়েছিল)
        $this->recordCount($this->rahman, $this->a, $older, '9173.25');
        $this->recordCount($this->rahman, $this->a, $yesterday, '120');
        $this->recordCount($this->rahman, $this->b, $yesterday, '0');
        $this->recordCount($this->karim, $this->a, $today, '44.5');

        $page = $this->get(route('sales_intel.stock.index'))->assertOk();

        $page->assertSee('রহমান ট্রেডার্স')->assertSee('করিম এন্টারপ্রাইজ');
        $page->assertSee('120')->assertSee('44.5')->assertSee(__('sales_intel::stock.out'));
        $page->assertDontSee('9,173.25', false)->assertDontSee('9173.25', false);
        $this->assertSame(3, $page->viewData('rows')->total(), '⛔ শেষ দিনের ছবিতে পুরোনো দিনের সারি ঢুকল, বা এক ডিপোর শেষ দিন অন্যটাকে ঢাকল');
    }

    public function test_a_picked_day_shows_only_that_day(): void
    {
        $older = now()->subDays(3)->toDateString();
        $this->recordCount($this->rahman, $this->a, $older, '911');
        $this->recordCount($this->rahman, $this->a, now()->toDateString(), '120');

        $page = $this->get(route('sales_intel.stock.index', ['on' => $older]))->assertOk();
        $this->assertSame(1, $page->viewData('rows')->total());
        $page->assertSee('911');
    }

    public function test_a_wrong_or_future_day_falls_back_to_the_last_day(): void
    {
        $this->assertNull(DepotStockController::day('2026-02-30'));
        $this->assertNull(DepotStockController::day('yesterday'));
        $this->assertNull(DepotStockController::day(['x']));
        $this->assertNull(DepotStockController::day(now()->addDay()->toDateString()));
        $this->assertSame(now()->toDateString(), DepotStockController::day(now()->toDateString())?->toDateString());

        $this->get(route('sales_intel.stock.index', ['on' => 'not-a-day']))->assertOk();
    }

    public function test_without_the_report_key_the_page_is_shut(): void
    {
        $clerk = User::factory()->create();
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($clerk)->get(route('sales_intel.stock.index'))->assertForbidden();
    }

    public function test_another_companys_stock_never_shows(): void
    {
        $this->recordCount($this->rahman, $this->a, now()->toDateString(), '120');

        $other = Company::query()->where('code', '!=', 'TDEPOT')->orderBy('id')->firstOrFail();
        CompanyContext::set($other->id, $other->defaultBranch()?->id);
        $this->assertSame(0, StockCount::query()->count(), '⛔ অন্য কোম্পানির ঘরে এই কোম্পানির মজুদ দেখা গেল');
    }
}
