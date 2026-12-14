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
final class OpeningStockIsScannedPieceByPieceTest extends TestCase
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

    public function test_two_scans_in_a_row_make_one_phone_and_the_stock_counts_the_phones(): void
    {
        $this->get(route('inventory.stock.opening'))->assertOk()->assertSee('data-opening-scan', false);

        $this->post(route('inventory.stock.opening.scan'), [
            'warehouse_id' => $this->store->id, 'product' => 'PH-SCAN — Scan probe', 'unit_cost' => '15000',
            'pieces' => self::A1."\r\n".self::A2."\r\n\r\n".self::B1."\n".self::B2."\n", 'two_imei' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, SerialNumber::query()->where('product_id', $this->phone->id)->where('warehouse_id', $this->store->id)->count(), '⛔ দুই ফোন বসেনি।');
        $this->assertSame(SerialNumber::query()->numbered(self::A1)->value('id'), SerialNumber::query()->numbered(self::A2)->value('id'), '⛔ পরপর দুই স্ক্যান এক ফোন হয়নি।');
        $this->assertTrue(SerialIdentifier::query()->where('kind', SerialIdentifier::IMEI2)->where('value', self::B2)->exists());
        $this->assertSame(2.0, (float) StockMovement::query()->where('product_id', $this->phone->id)->where('source_type', OpeningStockService::SOURCE_TYPE)->sum('floor_change'));
    }

    public function test_a_number_scanned_twice_puts_nothing_in(): void
    {
        $this->post(route('inventory.stock.opening.scan'), [
            'warehouse_id' => $this->store->id, 'product' => 'PH-SCAN', 'unit_cost' => '15000',
            'pieces' => self::A1."\n".self::B1."\n".self::A1,
        ])->assertSessionHasErrors('pieces');

        $this->assertSame(0, SerialNumber::query()->where('product_id', $this->phone->id)->count());
        $this->assertSame(0, StockMovement::query()->where('product_id', $this->phone->id)->count(), '⛔ নম্বর ভুল, অথচ মজুদ বসে গেল।');
    }
}
