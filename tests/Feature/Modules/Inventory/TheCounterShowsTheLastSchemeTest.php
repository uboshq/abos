<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\FreeRatio;
use App\Modules\Inventory\Services\StockService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * কোম্পানির স্কিম — পণ্যটা **শেষবার** কত কিনে কত ফ্রি এসেছিল ([[FreeRatio::lastArrival()]])।
 *
 * ⭐ মালিক, ২৯ নভেম্বর ২০২৬: বিক্রয়ের কাউন্টারে ফ্রি-র বাক্সে "স্কিম 20 + 1" — "বেশি দরকার তো সেলসে"।
 */
final class TheCounterShowsTheLastSchemeTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        // ⓘ নতুন পণ্য — ডেমোর পণ্যে আগে থেকেই মজুদ ঢোকা আছে (প্রথম পণ্যে 160), তাই "কখনো আসেনি" মিথ্যা হত
        $this->product = Product::query()->orderBy('id')->firstOrFail()->replicate(['public_id']);
        $this->product->forceFill(['code' => 'ZSCHEME-1', 'barcode' => null])->save();
    }

    private function arrived(int $bill, string $paid, string $free): void
    {
        $stock = app(StockService::class);
        $stock->move(product: $this->product, warehouse: $this->warehouse, sourceType: 'purchase_bill', sourceId: $bill, unplaced: $paid);
        if (bccomp($free, '0', 4) > 0) {
            $stock->move(product: $this->product, warehouse: $this->warehouse, sourceType: 'purchase_bill:free', sourceId: $bill, unplacedFree: $free);
        }
    }

    /** ⭐ শেষ বিলটাই — আগের বিলের অন্য স্কিম নয়; ফ্রি-র সারি নিজের উৎস-নামে (`:free`) এলেও গোনা হয়। */
    public function test_the_last_bill_gives_the_scheme(): void
    {
        $this->arrived(8001, '100', '10');
        $this->arrived(8002, '144', '6');

        $this->assertSame(['paid' => '144.0000', 'free' => '6.0000'], app(FreeRatio::class)->lastArrival($this->product->id),
            'শেষবারের স্কিম (144 + 6 → 24 + 1) আসেনি।');
    }

    /** ⛔ শেষবার ফ্রি না এলে ফ্রি শূন্য — পর্দা তখন কিছু দেখায় না, আগের স্কিম টেনে আনে না। */
    public function test_no_free_last_time_means_no_scheme(): void
    {
        $this->arrived(8001, '100', '10');
        $this->arrived(8002, '50', '0');

        $this->assertSame(['paid' => '50.0000', 'free' => '0.0000'], app(FreeRatio::class)->lastArrival($this->product->id));
    }

    /** ⛔ বদলিতে ঢোকা মাল "কেনা" নয় — বিলের পরে বদলি এলেও স্কিম বিলেরটাই (Infection, ২৯ নভেম্বর ২০২৬: আসার-উৎসের ছাঁকনি বাদেও সবুজ ছিল)। */
    public function test_a_later_transfer_in_is_not_an_arrival(): void
    {
        $this->arrived(8001, '144', '6');
        app(StockService::class)->move(product: $this->product, warehouse: $this->warehouse, sourceType: 'stock_transfer', sourceId: 8101, floor: '30');

        $this->assertSame(['paid' => '144.0000', 'free' => '6.0000'], app(FreeRatio::class)->lastArrival($this->product->id),
            'বদলির মালকে শেষ কেনা ধরা হয়েছে।');
    }

    /** ⭐ লেজওয়ালা আসার উৎস (`opening:corrected`) শেষবারের আসা হলে সেটাই — লেজের মিল (`উৎস:%`) বাদ গেলে আগের বিলে ফিরে যেত। */
    public function test_a_tailed_arrival_source_is_the_last_arrival(): void
    {
        $this->arrived(8001, '100', '10');
        app(StockService::class)->move(product: $this->product, warehouse: $this->warehouse, sourceType: 'opening:corrected', sourceId: 8201, floor: '40');

        $this->assertSame(['paid' => '40.0000', 'free' => '0.0000'], app(FreeRatio::class)->lastArrival($this->product->id),
            'খোলা মজুদের সংশোধন শেষ আসা হিসেবে ধরা পড়েনি।');
    }

    /** ⓘ কখনো আসেইনি — শূন্য, ভুল নয়। */
    public function test_a_product_that_never_came_has_no_scheme(): void
    {
        $this->assertSame(['paid' => '0', 'free' => '0'], app(FreeRatio::class)->lastArrival($this->product->id));
    }

    /** ⭐ বিক্রয়ের দরজা — কেবল পড়ে, আর অন্য কোম্পানির পণ্য চিনে না। */
    public function test_the_sale_counter_door_answers(): void
    {
        $this->arrived(8001, '1200', '100');

        $this->getJson(route('sales.direct.scheme', ['product_id' => $this->product->id]))
            ->assertOk()->assertJsonPath('data.paid', '1200.0000')->assertJsonPath('data.free', '100.0000');

        $this->getJson(route('sales.direct.scheme', ['product_id' => 999999]))->assertStatus(422);
    }
}
