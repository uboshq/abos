<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\OpeningStockService;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ স্ক্যান করে খোলা মজুদ (মালিক, ১৪ ডিসেম্বর ২০২৬: "সফটওয়্যার ডিরেক্ট স্ক্যান করে করে ঢোকাবো")।
 *
 * ⛔ পাহারা: প্রতি লাইনে এক পিস; দুই-IMEI চালু থাকলে পরপর দুই স্ক্যান এক ফোন; মজুদের সংখ্যা = পিসের সংখ্যা; একই নম্বর
 *   দুইবার হলে কিছুই বসে না — মজুদও না, নম্বরও না।
 */
/**
 * ⭐ খোলা মজুদের কার্টে সারি ধরে IMEI-১, IMEI-২, সিরিয়াল আর রং (মালিক, ১৬ ডিসেম্বর ২০২৬: "IMEI নাম্বার, সিরিয়াল নাম্বার,
 *   কালার … স্ক্যান করে সংরক্ষণ")। পিস = পরিমাণ + ফ্রি; একটা নম্বর ভুল/দুইবার/আগেই খাতায় থাকলে কার্টের কিছুই বসে না।
 */
final class OpeningCartKeepsEachPiecesNumbersAndColourTest extends TestCase
{
    use RefreshDatabase;

    private const A1 = '356938035643809';

    private const A2 = '356938035643817';

    private const B1 = '860123456789014';

    private const B2 = '860123456789022';

    private Product $phone;

    private Warehouse $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->phone = Product::query()->create(['code' => 'PH-SCAN', 'name_en' => 'Scan probe', 'name_bn' => 'স্ক্যানের ফোন',
            'unit_id' => Unit::query()->where('code', 'PCS')->firstOrFail()->id, 'is_active' => true, 'track_serial' => true]);
        $this->store = Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'SCAN-1', 'name_en' => 'Scan store', 'is_active' => true]);
    }

    private function cart(array $rows): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('inventory.stock.opening.cart'), ['warehouse_id' => $this->store->id, 'rows' => $rows]);
    }

    public function test_the_cart_row_puts_both_imeis_the_box_serial_and_the_colour_on_each_phone(): void
    {
        $this->get(route('inventory.stock.opening'))->assertOk()->assertSee('data-cart-pieces', false)->assertSee('data-scan-panel', false);

        $this->cart([0 => ['product_id' => (string) $this->phone->id, 'product' => 'PH-SCAN', 'qty' => '2', 'unit_cost' => '15000', 'pieces' => [
            ['imei1' => self::A1, 'imei2' => self::A2, 'serial' => 'r58n-box-1', 'color' => 'কালো'],
            ['imei1' => self::B1, 'imei2' => self::B2, 'serial' => '', 'color' => 'নীল'],
        ]]])->assertSessionHasNoErrors();

        $first = SerialNumber::query()->numbered(self::A1)->firstOrFail();
        $this->assertSame($first->id, SerialNumber::query()->numbered(self::A2)->value('id'), '⛔ IMEI-২ অন্য পিসে গেল।');
        $this->assertSame($first->id, SerialNumber::query()->numbered('R58N-BOX-1')->value('id'), '⛔ বাক্সের সিরিয়াল ফোনে বসেনি।');
        $this->assertSame('কালো', $first->color);
        $this->assertSame('নীল', SerialNumber::query()->numbered(self::B1)->value('color'));
        $this->assertSame($this->store->id, (int) $first->warehouse_id);
        $this->assertSame(OpeningStockService::SOURCE_TYPE, $first->in_source_type);
        $this->assertSame(2.0, (float) StockMovement::query()->where('product_id', $this->phone->id)->where('source_type', OpeningStockService::SOURCE_TYPE)->sum('floor_change'));
    }

    public function test_a_serial_only_piece_is_kept_by_its_serial(): void
    {
        $this->cart([0 => ['product_id' => (string) $this->phone->id, 'product' => 'PH-SCAN', 'qty' => '1', 'unit_cost' => '900', 'pieces' => [
            ['imei1' => '', 'imei2' => '', 'serial' => 'SN-WATCH-7', 'color' => 'সাদা'],
        ]]])->assertSessionHasNoErrors();

        $this->assertSame('সাদা', SerialNumber::query()->numbered('SN-WATCH-7')->value('color'));
    }

    public function test_pieces_must_match_quantity_and_free(): void
    {
        $this->cart([0 => ['product_id' => (string) $this->phone->id, 'product' => 'PH-SCAN', 'qty' => '3', 'unit_cost' => '15000', 'pieces' => [
            ['imei1' => self::A1, 'imei2' => '', 'serial' => '', 'color' => ''],
        ]]])->assertSessionHasErrors('rows.0.pieces');

        $this->assertSame(0, StockMovement::query()->where('product_id', $this->phone->id)->count(), '⛔ পিস কম, অথচ মজুদ বসল।');
    }

    public function test_a_number_twice_in_the_cart_or_a_bad_imei_puts_nothing_in(): void
    {
        $this->cart([0 => ['product_id' => (string) $this->phone->id, 'product' => 'PH-SCAN', 'qty' => '2', 'unit_cost' => '15000', 'pieces' => [
            ['imei1' => self::A1, 'imei2' => '', 'serial' => '', 'color' => ''],
            ['imei1' => self::A1, 'imei2' => '', 'serial' => '', 'color' => ''],
        ]]])->assertSessionHasErrors('rows.0.pieces');

        $this->cart([0 => ['product_id' => (string) $this->phone->id, 'product' => 'PH-SCAN', 'qty' => '1', 'unit_cost' => '15000', 'pieces' => [
            ['imei1' => '356938035643800', 'imei2' => '', 'serial' => '', 'color' => ''],
        ]]])->assertSessionHasErrors('rows.0.pieces');

        $this->assertSame(0, SerialNumber::query()->where('product_id', $this->phone->id)->count());
        $this->assertSame(0, StockMovement::query()->where('product_id', $this->phone->id)->count());
    }

    public function test_a_number_already_in_the_books_stops_the_whole_cart(): void
    {
        $this->cart([0 => ['product_id' => (string) $this->phone->id, 'product' => 'PH-SCAN', 'qty' => '1', 'unit_cost' => '15000', 'pieces' => [
            ['imei1' => self::A1, 'imei2' => '', 'serial' => '', 'color' => ''],
        ]]])->assertSessionHasNoErrors();

        $this->cart([0 => ['product_id' => (string) $this->phone->id, 'product' => 'PH-SCAN', 'qty' => '1', 'unit_cost' => '15000', 'pieces' => [
            ['imei1' => self::A1, 'imei2' => '', 'serial' => '', 'color' => ''],
        ]]])->assertSessionHasErrors('rows.0.pieces');

        $this->assertSame(1.0, (float) StockMovement::query()->where('product_id', $this->phone->id)->sum('floor_change'));
    }

    public function test_a_product_without_number_tracking_refuses_pieces(): void
    {
        $this->phone->forceFill(['track_serial' => false])->save();

        $this->cart([0 => ['product_id' => (string) $this->phone->id, 'product' => 'PH-SCAN', 'qty' => '1', 'unit_cost' => '15000', 'pieces' => [
            ['imei1' => self::A1, 'imei2' => '', 'serial' => '', 'color' => ''],
        ]]])->assertSessionHasErrors('rows.0.pieces');
    }
}
