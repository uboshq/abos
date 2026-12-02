<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockCountService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * পেছনের তারিখের গণনা গণনার দিনের খাতার সাথে মেলে, আজকের সাথে নয় (১৮ অক্টোবরের নিরীক্ষা ⚠️ মজুদ; বাগ-সারাংশ, ২ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে: ৩ দিন আগে তাকে ১০, গোনা হলো ১০; ১ দিন আগে ৩ বিক্রি; আজ গণনাটা লেখা হলো ৩ দিন আগের তারিখে → খাতা আজকের ৭ ধরত,
 * পার্থক্য +৩ "উদ্বৃত্ত", আর অনুমোদনে বিক্রি হওয়া ৩টা মাল খাতায় ফিরত।
 */
class ABackdatedCountMeetsThatDaysStockTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
    }

    public function test_a_backdated_count_meets_the_stock_of_its_own_day(): void
    {
        $product = $this->product(tracksLots: false);
        $this->stockUp($product, '10', now()->subDays(3)->toDateString());
        $this->sell($product, '3', now()->subDay()->toDateString());

        $count = app(StockCountService::class)->record(
            ['warehouse_id' => $this->warehouse->id, 'count_date' => now()->subDays(3)->toDateString()],
            [['product_id' => $product->id, 'counted_qty' => '10']],
        );
        $line = $count->lines->first();

        $this->assertSame(0, bccomp((string) $line->book_qty, '10', 4),
            '⛔ গণনার দিনে খাতায় ১০ ছিল, গণনা ধরেছে '.$line->book_qty.' — আজকের তাক ধরা হয়েছে।');
        $this->assertSame(0, bccomp((string) $line->difference, '0', 4),
            '⛔ সেদিন ১০ গোনা, খাতায় ১০ — পার্থক্য ০ হওয়ার কথা, এসেছে '.$line->difference.'।');

        app(StockCountService::class)->approve($count->fresh(), $this->reason());

        $this->assertSame(0, bccomp(app(StockService::class)->floorQty($product, $this->warehouse), '7', 4),
            '⛔ অনুমোদনের পরে তাকে ১০ − ৩ = ৭ থাকার কথা — বিক্রি হওয়া মাল খাতায় ফিরেছে।');
    }

    public function test_a_shortage_found_on_a_past_day_still_lands_and_the_later_sale_stays(): void
    {
        $product = $this->product(tracksLots: false);
        $this->stockUp($product, '10', now()->subDays(3)->toDateString());
        $this->sell($product, '3', now()->subDay()->toDateString());

        // ⓘ সেদিন ৮ গোনা হয়েছিল — ২টা ঘাটতি; পরের ৩ বিক্রি সত্যি, তাই আজ তাকে ৫
        $count = app(StockCountService::class)->record(
            ['warehouse_id' => $this->warehouse->id, 'count_date' => now()->subDays(3)->toDateString()],
            [['product_id' => $product->id, 'counted_qty' => '8']],
        );

        $this->assertSame(0, bccomp((string) $count->lines->first()->difference, '-2', 4), '⛔ ঘাটতি −২ হওয়ার কথা।');

        app(StockCountService::class)->approve($count->fresh(), $this->reason());

        $this->assertSame(0, bccomp(app(StockService::class)->floorQty($product, $this->warehouse), '5', 4),
            '⛔ ১০ − ২ ঘাটতি − ৩ বিক্রি = ৫ থাকার কথা, আছে '.app(StockService::class)->floorQty($product, $this->warehouse).'।');
    }

    public function test_a_movement_on_the_count_day_itself_is_inside_the_count(): void
    {
        $product = $this->product(tracksLots: false);
        $this->stockUp($product, '10', now()->subDays(3)->toDateString());
        $this->sell($product, '4', now()->subDays(2)->toDateString());

        $count = app(StockCountService::class)->record(
            ['warehouse_id' => $this->warehouse->id, 'count_date' => now()->subDays(2)->toDateString()],
            [['product_id' => $product->id, 'counted_qty' => '6']],
        );

        $this->assertSame(0, bccomp((string) $count->lines->first()->book_qty, '6', 4),
            '⛔ গণনার দিনের বিক্রি সেদিনের খাতায় — খাতা ৬ হওয়ার কথা।');
    }

    public function test_a_lot_count_takes_only_that_lots_later_moves(): void
    {
        $product = $this->product(tracksLots: true);
        $lotA = Batch::query()->create(['product_id' => $product->id, 'batch_no' => 'LOT-A', 'expiry_date' => now()->addMonths(6)->toDateString()]);
        $lotB = Batch::query()->create(['product_id' => $product->id, 'batch_no' => 'LOT-B', 'expiry_date' => now()->addMonths(3)->toDateString()]);
        $this->stockUp($product, '5', now()->subDays(3)->toDateString(), $lotA);
        $this->stockUp($product, '5', now()->subDays(3)->toDateString(), $lotB);
        $this->sell($product, '2', now()->subDay()->toDateString(), $lotB);

        $count = app(StockCountService::class)->record(
            ['warehouse_id' => $this->warehouse->id, 'count_date' => now()->subDays(3)->toDateString()],
            [['product_id' => $product->id, 'batch_no' => 'LOT-A', 'counted_qty' => '5']],
        );

        $this->assertSame(0, bccomp((string) $count->lines->first()->book_qty, '5', 4),
            '⛔ লট A-র কেউ নড়েনি — খাতা ৫, অন্য লটের বিক্রি এখানে বাদ পড়েছে।');
    }

    // ── সহায়ক ─────────────────────────────────────────────────────────

    private function product(bool $tracksLots): Product
    {
        return Product::query()->create([
            'code' => 'BDC-'.mb_substr(md5(microtime()), 0, 8),
            'name_en' => 'Backdated count probe',
            'name_bn' => 'পেছনের গণনার নমুনা',
            'unit_id' => Unit::query()->orderBy('id')->firstOrFail()->id,
            'is_active' => true,
            'track_batch' => $tracksLots,
        ]);
    }

    private function stockUp(Product $product, string $qty, string $date, ?Batch $batch = null): void
    {
        app(StockService::class)->move(
            product: $product, warehouse: $this->warehouse,
            sourceType: 'test.opening', sourceId: $product->id, floor: $qty, batch: $batch, date: $date,
        );

        app(CostLayerService::class)->receive(
            product: $product, qty: $qty, unitCost: '10.00',
            sourceType: 'test.opening', sourceId: $product->id,
        );
    }

    private function sell(Product $product, string $qty, string $date, ?Batch $batch = null): void
    {
        app(StockService::class)->move(
            product: $product, warehouse: $this->warehouse,
            sourceType: 'test.sale', sourceId: $product->id, floor: '-'.$qty, batch: $batch, date: $date,
        );
    }

    private function reason(): ReasonCode
    {
        return ReasonCode::query()->inContext(ReasonCode::STOCK_ADJUSTMENT)->active()->orderBy('id')->firstOrFail();
    }
}
