<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Services\PurchaseOrderService;
use App\Modules\Purchase\Services\PurchaseReceiptService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * আদেশ ধরে চালানের সারি আদেশের সারির সাথে জোড়া (১৮ অক্টোবরের নিরীক্ষা ⚠️ ক্রয়; বাগ-সারাংশ, ২ ডিসেম্বর ২০২৬;
 * [[PurchaseReceiptService::resolveOrderLine()]])।
 *
 * ⛔ আগে জোড়ার ঘর খালি রাখলে সারিটা আদেশের বাইরে বসত — আদেশের ১০-এর জায়গায় ১০০ নেওয়া যেত, সীমা বা দামের মিল ছাড়াই।
 */
final class AnOrderedReceiptLineFindsItsOrderLineTest extends TestCase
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
        app(StandardChart::class)->install();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
    }

    public function test_a_blank_link_pairs_with_the_only_order_line_of_that_product(): void
    {
        [$a] = $this->products(1);
        $order = $this->order([[$a, '10']]);

        $receipt = $this->receive($order, [['product_id' => $a->id, 'received_qty' => '10', 'rate' => '100']]);

        $this->assertSame((int) $order->lines()->firstOrFail()->id, (int) $receipt->lines()->firstOrFail()->purchase_order_line_id,
            '⛔ জোড়ার ঘর খালি — সারিটা আদেশের সারির সাথে জোড়া হয়নি।');
    }

    public function test_a_blank_link_still_meets_the_orders_ceiling(): void
    {
        [$a] = $this->products(1);
        $order = $this->order([[$a, '10']]);

        $this->expectException(ValidationException::class);
        $this->receive($order, [['product_id' => $a->id, 'received_qty' => '100', 'rate' => '100']]);
    }

    public function test_a_product_on_two_order_lines_asks_which(): void
    {
        [$a] = $this->products(1);
        $order = $this->order([[$a, '5'], [$a, '5']]);

        try {
            $this->receive($order, [['product_id' => $a->id, 'received_qty' => '5', 'rate' => '100']]);
            $this->fail('⛔ দুই সারির কোনটা, না জিজ্ঞেস করেই নিল।');
        } catch (ValidationException $e) {
            $this->assertSame(__('purchase::validation.line_needs_order_line'), $e->errors()['lines'][0] ?? null);
        }
    }

    public function test_a_product_not_on_the_order_is_refused_unless_it_is_free(): void
    {
        [$a, $b] = $this->products(2);
        $order = $this->order([[$a, '10']]);

        try {
            $this->receive($order, [
                ['product_id' => $a->id, 'received_qty' => '10', 'rate' => '100'],
                ['product_id' => $b->id, 'received_qty' => '3', 'rate' => '50'],
            ]);
            $this->fail('⛔ আদেশে নেই এমন পণ্য দামে নেওয়া গেল।');
        } catch (ValidationException $e) {
            $this->assertSame(__('purchase::validation.product_not_in_order'), $e->errors()['lines'][0] ?? null);
        }

        // ⓘ সরবরাহকারীর ফ্রি মাল (দর 0) — টাকা নেই, চলে
        $receipt = $this->receive($order, [
            ['product_id' => $a->id, 'received_qty' => '10', 'rate' => '100'],
            ['product_id' => $b->id, 'received_qty' => '3', 'rate' => '0'],
        ]);
        $this->assertSame(2, $receipt->lines()->count());
    }

    /** @return list<Product> */
    private function products(int $n): array
    {
        return Product::query()->whereNull('tax_id')->where('track_batch', false)->where('track_serial', false)
            ->where('qc_required', false)->orderBy('id')->limit($n)->get()->all();
    }

    /** @param list<array{0: Product, 1: string}> $lines */
    private function order(array $lines): PurchaseOrder
    {
        $orders = app(PurchaseOrderService::class);

        return $orders->confirm($orders->create(
            ['supplier_id' => Supplier::query()->orderBy('id')->value('id'), 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString()],
            array_map(fn (array $l) => ['product_id' => $l[0]->id, 'ordered_qty' => $l[1], 'rate' => '100'], $lines),
        )->fresh());
    }

    /** @param list<array<string, mixed>> $lines */
    private function receive(PurchaseOrder $order, array $lines): \App\Modules\Purchase\Models\PurchaseReceipt
    {
        return app(PurchaseReceiptService::class)->create(
            ['purchase_order_id' => $order->id, 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString()],
            $lines,
        );
    }
}
