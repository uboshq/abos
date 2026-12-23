<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Services\SettingsService;
use App\Core\Services\SettingsWriter;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⛔ ব্যবসার নিয়ম ভাঙার খোঁজ, ২৩ ডিসেম্বর ২০২৬: গ্রহণে পরিকল্পিত পরিমাণের কোনো ছাদ ছিল না। আদর্শ খরচে প্রতিটা গ্রহণ
 *   "আদর্শ × পরিমাণ" দরে মজুদে তোলে, তাই এক মুঠো কাঁচামাল দিয়ে আদেশ চালু করে ১০-এর আদেশে ১০,০০০ একক তোলা যেত —
 *   মজুদে ভূতের মাল, তার দামে চলতি কাজ ঋণাত্মক, আর বিক্রিও করা যেত। ⭐ এখন পরিকল্পনার ওপরে [[ProductionOrders::OVER_RECEIPT_PERCENT]]%
 *   পর্যন্ত (ফলন একটু বেশি হয়); তার বেশি হলে আগে আদেশের পরিমাণ বাড়াতে হয়।
 */
final class NoMoreGoodsComeOffAnOrderThanItWasPlannedForTest extends TestCase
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

    private function product(string $code): Product
    {
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');

        return Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]);
    }

    private function stockOf(Product $product): string
    {
        return app(StockService::class)->availableQty($product, $this->warehouse);
    }

    /** ১০০ ময়দা @৫০, রুটির BOM (ফলন ১০, ময়দা ২০), আর জারি-করা ১০-এর আদেশ */
    private function issuedOrder(string $tag, ?int $ownPercent = null): ProductionOrder
    {
        $flour = $this->product($tag.'-FLOUR');
        app(StockService::class)->move(product: $flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: '100');
        app(CostLayerService::class)->receive(product: $flour, qty: '100', unitCost: '50', sourceType: 'opening', sourceId: 1);
        $bread = $this->product($tag.'-BREAD');
        $bom = Bom::query()->create(['product_id' => $bread->id, 'code' => $tag.'-BREAD', 'yield_qty' => '10', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '0']);

        $orders = app(ProductionOrders::class);

        return $orders->issue($orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10',
            'over_receipt_percent' => $ownPercent])));
    }

    /** ⭐ কোম্পানির সেটিং ০ — পরিকল্পনার এক কণাও বেশি নয়; আর আদেশের নিজের ঘর সেটিংকে হারায় */
    public function test_the_company_setting_sets_the_ceiling_and_the_order_own_value_wins(): void
    {
        app(SettingsService::class)->set('production.over_receipt_percent', 0);
        $orders = app(ProductionOrders::class);

        $tight = $this->issuedOrder('OT');
        $this->assertSame(0, $orders->overReceiptPercent($tight));
        try {
            $orders->receive($tight, '10.5');
            $this->fail('⛔ সেটিং ০, তবু পরিকল্পনার ওপরে মাল উঠল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('qty', $e->errors());
        }

        $own = $this->issuedOrder('OW', 30);
        $this->assertSame(30, (int) $own->over_receipt_percent);
        $done = $orders->receive($own, '13');
        $this->assertSame(ProductionOrder::DONE, $done->status, '⛔ আদেশের নিজের ৩০% মানা হয়নি');
    }

    /** ⛔ সেটিংয়ের পর্দা ০–৫০-এর বাইরে কিছু রাখে না — "যা ছিল তাই থাক" */
    public function test_the_settings_screen_keeps_the_ceiling_between_zero_and_fifty(): void
    {
        $settings = app(SettingsService::class);
        $definition = $settings->definitions()['production.over_receipt_percent'] ?? null;
        $this->assertNotNull($definition, '⛔ সেটিংয়ের ঘোষণা নেই');
        $editable = ['production.over_receipt_percent' => $definition];
        $writer = app(SettingsWriter::class);
        $user = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $writer->apply($editable, ['production.over_receipt_percent' => '60'], $user);
        $this->assertSame(10, (int) $settings->get('production.over_receipt_percent'));
        $writer->apply($editable, ['production.over_receipt_percent' => '-1'], $user);
        $this->assertSame(10, (int) $settings->get('production.over_receipt_percent'));
        $writer->apply($editable, ['production.over_receipt_percent' => '25'], $user);
        $this->assertSame(25, (int) $settings->get('production.over_receipt_percent'));
    }

    public function test_an_order_for_ten_does_not_put_ten_thousand_on_the_shelf(): void
    {
        $flour = $this->product('OR-FLOUR');
        app(StockService::class)->move(product: $flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: '100');
        app(CostLayerService::class)->receive(product: $flour, qty: '100', unitCost: '50', sourceType: 'opening', sourceId: 1);
        $bread = $this->product('OR-BREAD');
        $bom = Bom::query()->create(['product_id' => $bread->id, 'code' => 'OR-BREAD', 'yield_qty' => '10', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '0']);

        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));
        $order = $orders->issue($order);
        $this->assertSame(ProductionOrder::IN_PROGRESS, $order->status);

        try {
            $orders->receive($order, '10000');
            $this->fail('⛔ ১০-এর আদেশে ১০,০০০ একক মজুদে উঠল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('qty', $e->errors());
        }
        $this->assertSame(0, bccomp($this->stockOf($bread), '0', 4), '⛔ ফেরানো গ্রহণেও মাল উঠেছে');

        // ⓘ ফলন একটু বেশি — পরিকল্পনার ১০% পর্যন্ত চলে, দুই ধাপে মিলিয়েও তার বেশি নয় (শেষ গ্রহণে আদেশ "শেষ", তারপর আর গ্রহণ নেই)
        $order = $orders->receive($order->fresh(), '8');
        try {
            $orders->receive($order->fresh(), '4');
            $this->fail('⛔ ৮-এর পরে আরও ৪ — পরিকল্পনার ১০%-এর বেশি');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('qty', $e->errors());
        }
        $order = $orders->receive($order->fresh(), '3');
        $this->assertSame(0, bccomp($this->stockOf($bread), '11', 4));
        $this->assertSame(ProductionOrder::DONE, $order->status);
    }
}
