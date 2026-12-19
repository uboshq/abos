<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনা §13 সারি 50 — কর্মীর স্তরের দাম, বুকিং আর বিল দুটোতেই ([[StaffTierPrice]]):
 * - বুকিং: লাইনের দাম কর্মী বসার পরে — মাস্টারের হাতে মাস্টারের দাম, জুনিয়রের হাতে সাধারণ দাম;
 * - হাঁটা-অতিথির বিল: হাতে দাম না লিখলে যিনি করলেন তাঁর স্তরের দাম; স্তর দাম না বদলালে আগের মতো পণ্যের দাম; হাতে লেখা দাম থাকে।
 */
final class AMastersHandCostsMoreThanAJuniorsTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $opens = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['10:00', '20:00']]);
        DB::table('bw_branch_profiles')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->branchId, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT',
            'opens' => json_encode($opens), 'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $product = Product::query()->create([
            'code' => 'BW-CUT-TIER', 'name_en' => 'Cut TIER', 'is_service' => true, 'sale_price' => '1000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $this->companyId, 'code' => 'CUT-TIER', 'name_en' => 'Cut TIER', 'duration_min' => 30, 'price' => '1000',
            'product_id' => $product->id,
        ]);
        // ⓘ শুধু মাস্টারের সারি — জুনিয়র/সিনিয়র সাধারণ দামে
        DB::table('bw_service_prices')->insert(['company_id' => $this->companyId, 'service_id' => $this->service->id, 'brand_id' => null,
            'branch_id' => null, 'tier' => 'master', 'price' => '1400', 'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pro(string $name, string $tier): Professional
    {
        $pro = Professional::query()->forceCreate(['company_id' => $this->companyId, 'display_name' => $name,
            'home_branch_id' => $this->branchId, 'tier' => $tier]);
        DB::table('bw_shifts')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'branch_id' => $this->branchId,
            'date' => '2028-03-06', 'start' => '10:00', 'end' => '20:00', 'breaks' => json_encode([]),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        return $pro;
    }

    private function money(mixed $v): string
    {
        return bcadd((string) $v, '0', 2);
    }

    public function test_the_booking_line_takes_the_price_of_the_hand_that_does_it(): void
    {
        $master = $this->pro('Master Rumana', 'master');
        $junior = $this->pro('Junior Mitu', 'junior');

        $id = app(BookingEngine::class)->book(new BookingRequest($this->companyId, $this->branchId, null, 'desk',
            CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'), [
                ['service_id' => $this->service->id, 'professional_id' => $master->id],
                ['service_id' => $this->service->id, 'professional_id' => $junior->id],
            ], true), 'tier-1');

        $prices = AppointmentLine::query()->where('appointment_id', $id)->get()
            ->mapWithKeys(fn (AppointmentLine $l) => [(int) $l->professional_id => $this->money($l->price)])->all();
        $this->assertSame('1400.00', $prices[$master->id]);
        $this->assertSame('1000.00', $prices[$junior->id]);
    }

    public function test_a_walk_in_bill_without_a_typed_rate_takes_the_tier_price_and_a_typed_rate_stays(): void
    {
        $master = $this->pro('Master Rumana', 'master');
        $junior = $this->pro('Junior Mitu', 'junior');
        $ticket = QueueTicket::query()->forceCreate(['company_id' => $this->companyId, 'branch_id' => $this->branchId,
            'day' => CarbonImmutable::today()->toDateString(), 'number' => 9, 'name' => 'Walk TIER', 'professional_id' => $master->id,
            'state' => QueueTicket::SERVING]);
        $warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');

        $bill = app(BeautyCheckout::class)->bill($ticket, $warehouse, [
            ['product_id' => $this->service->product_id],
            ['product_id' => $this->service->product_id, 'professional_id' => $junior->id],
            ['product_id' => $this->service->product_id, 'rate' => '1200'],
        ]);

        $rates = $bill['invoice']->lines()->orderBy('line_no')->pluck('rate')->map(fn ($r) => $this->money($r))->all();
        $this->assertSame(['1400.00', '1000.00', '1200.00'], $rates);
    }
}
