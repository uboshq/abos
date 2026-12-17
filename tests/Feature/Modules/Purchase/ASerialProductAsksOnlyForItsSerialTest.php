<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Inventory\Support\Imei;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ পিসের নম্বরের ধরন — IMEI না সিরিয়াল (মালিক, ১৭ ডিসেম্বর ২০২৬: "যেটা সিলেক্ট থাকবে এটা চাবে শুধু")।
 *
 * ⓘ সিরিয়াল-পণ্যে কেনার সময় IMEI-২ আর শেষ অঙ্কের (Luhn) যাচাই নেই; IMEI-পণ্যে আগের মতোই আছে। পর্দা অন্য ধরন পাঠালেও
 *   সার্ভার পণ্যের ধরনই মানে ([[PurchaseSerials::forLine()]])। পিস হয়ে গেলে ধরন আর বদলায় না ([[ProductService::update()]])।
 */
final class ASerialProductAsksOnlyForItsSerialTest extends TestCase
{
    use RefreshDatabase;

    private Product $phone;

    private Product $laptop;

    private Warehouse $warehouse;

    private Supplier $supplier;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->supplier = Supplier::query()->orderBy('id')->firstOrFail();
        $plain = Product::query()->whereNull('tax_id')->where('track_batch', false)->where('qc_required', false)->orderBy('id');
        $this->phone = (clone $plain)->firstOrFail();
        $this->phone->forceFill(['track_serial' => true, 'serial_kind' => 'imei', 'sale_price' => '150'])->save();
        $this->laptop = (clone $plain)->where('id', '>', $this->phone->id)->firstOrFail();
        $this->laptop->forceFill(['track_serial' => true, 'serial_kind' => 'serial', 'sale_price' => '900'])->save();
    }

    public function test_a_serial_product_is_bought_with_one_serial_and_no_luhn_even_when_the_screen_says_imei(): void
    {
        // ⓘ "imei" পাঠানো হলেও — পণ্য সিরিয়াল, তাই শেষ অঙ্ক দেখা হয় না, দ্বিতীয় নম্বর ফেলে দেওয়া
        $bill = $this->buy([[
            'product_id' => $this->laptop->id, 'qty' => '2', 'rate' => '700', 'sales_price' => '900',
            'serials' => [['no' => 'LT-5CD1234XYZ', 'no2' => '356938035643809'], 'LT-5CD1234XZA'], 'serial_kind' => 'imei',
        ]]);

        $pieces = SerialNumber::query()->where('product_id', $this->laptop->id)->orderBy('id')->get();
        $this->assertSame(['LT-5CD1234XYZ', 'LT-5CD1234XZA'], $pieces->pluck('serial_no')->map(fn ($n) => (string) $n)->all(), '⛔ সিরিয়াল-পণ্যের পিস খাতায় আসেনি।');
        $this->assertFalse(
            SerialNumber::query()->where('serial_no', '356938035643809')->exists(),
            '⛔ সিরিয়াল-পণ্যে দ্বিতীয় নম্বর (IMEI-২) নেওয়া হয়েছে।',
        );
        $this->assertInstanceOf(PurchaseBill::class, $bill);
    }

    public function test_the_piece_check_on_the_counter_skips_luhn_for_a_serial_product(): void
    {
        $this->postJson(route('pos.purchase.piece'), ['product_id' => $this->laptop->id, 'no' => 'SN-0001-AB', 'kind' => 'imei'])
            ->assertOk()->assertJson(['ok' => true]);
    }

    public function test_an_imei_product_still_wants_fifteen_digits_and_the_check_digit_even_when_the_screen_says_serial(): void
    {
        $good = $this->imei();
        $bad = substr($good, 0, 14).(((int) $good[14] + 1) % 10);

        $this->postJson(route('pos.purchase.piece'), ['product_id' => $this->phone->id, 'no' => $bad, 'kind' => 'serial'])
            ->assertStatus(422)->assertJson(['ok' => false]);

        try {
            $this->buy([['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'sales_price' => '150', 'serials' => ['SN-NOT-AN-IMEI'], 'serial_kind' => 'serial']]);
            $this->fail('⛔ IMEI-পণ্য শেষ অঙ্ক না মিলিয়ে নম্বর নিয়েছে।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('serials', $e->errors());
        }

        // ⓘ দুই IMEI-ই আগের মতো খাতায়
        $second = $this->imei();
        $this->buy([['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'sales_price' => '150', 'serials' => [['no' => $good, 'no2' => $second]]]]);
        $this->assertTrue(SerialNumber::query()->where('product_id', $this->phone->id)->where('serial_no', $good)->exists(), '⛔ IMEI-পণ্যের পিস খাতায় আসেনি।');
    }

    public function test_the_number_type_is_locked_once_the_product_has_pieces(): void
    {
        $service = app(ProductService::class);

        // ⓘ পিস নেই — বদলানো যায়
        $fresh = Product::query()->whereNull('tax_id')->where('track_batch', false)->where('qc_required', false)
            ->where('id', '>', $this->laptop->id)->orderBy('id')->firstOrFail();
        $fresh->forceFill(['track_serial' => true, 'serial_kind' => 'imei'])->save();
        $service->update($fresh, $fresh->only(['name_en', 'name_bn']) + ['serial_kind' => 'serial']);
        $this->assertSame('serial', (string) $fresh->fresh()?->serial_kind, '⛔ পিস ছাড়া পণ্যের ধরন বদলায়নি।');

        // ⛔ পিস হয়ে গেলে — আর নয়
        $this->buy([['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'sales_price' => '150', 'serials' => [$this->imei()]]]);

        try {
            $service->update($this->phone, $this->phone->only(['name_en', 'name_bn']) + ['serial_kind' => 'serial']);
            $this->fail('⛔ পিস থাকা পণ্যের নম্বরের ধরন বদলে গেছে।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('serial_kind', $e->errors());
        }

        $this->assertSame('imei', (string) $this->phone->fresh()?->serial_kind);
    }

    public function test_the_counter_page_tells_the_screen_each_products_number_type(): void
    {
        $extras = $this->get(route('pos.purchase'))->assertOk()->viewData('extras');

        $this->assertSame('serial', $extras[(string) $this->laptop->id]['kind'] ?? null, '⛔ পর্দা সিরিয়াল-পণ্যের ধরন জানে না।');
        $this->assertSame('imei', $extras[(string) $this->phone->id]['kind'] ?? null, '⛔ পর্দা IMEI-পণ্যের ধরন জানে না।');
    }

    /** @param list<array<string, mixed>> $lines */
    private function buy(array $lines): PurchaseBill
    {
        return app(DirectPurchaseService::class)->complete([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'SK-'.(++$this->n),
            'unload_mode' => 'supplier',
        ], $lines)['bill'];
    }

    private function imei(): string
    {
        $body = '35'.str_pad((string) (++$this->n * 7919 + 5000), 12, '0', STR_PAD_LEFT);

        return $body.Imei::checkDigit($body);
    }
}
