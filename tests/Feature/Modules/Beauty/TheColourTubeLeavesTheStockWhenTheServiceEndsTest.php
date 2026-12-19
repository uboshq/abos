<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Backbar\BackbarEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BackbarUse;
use App\Modules\Beauty\Models\ColourFormula;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ বিউটি — ব্যাকবারের মাল খরচ (abos-64): সেবা শেষ হলে রেসিপির মাল শাখার গুদাম থেকে বেরোয় ([[BackbarEngine]])।
 *
 * দাবি:
 * - বুকিং completed ([[BookingFlow::move()]] → ServiceDone) হলে রেসিপির প্রতিটা মাল মজুদ থেকে কমে, Inventory-র আসল পথে (চলাচলের সারি থাকে)।
 * - আবার ডাকলে কিছু বাড়ে না — প্রতি লাইন-মালে একবারই।
 * - রঙের ফর্মুলায় আসল গ্রাম থাকলে রং/ডেভেলপার সারি রেসিপির বদলে সেই গ্রাম নেয়; বাকি সারি রেসিপিতে।
 * - মজুদ কম হলে মাল বেরোয় না, "short" সারি আর আজকের পাতায় সতর্কতা — সেবা থামে না।
 */
final class TheColourTubeLeavesTheStockWhenTheServiceEndsTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    private int $branch;

    private Warehouse $warehouse;

    private Service $service;

    /** @var array<string, Product> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->company = (int) $company->id;
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->withoutGlobalScopes()->where('company_id', $this->company)->whereNull('deleted_at')->where('branch_id', $this->branch)->orderByDesc('is_default')->orderBy('id')->first()
            ?? Warehouse::query()->withoutGlobalScopes()->where('company_id', $this->company)->whereNull('deleted_at')->orderByDesc('is_default')->orderBy('id')->firstOrFail();
        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->firstOrFail();
        foreach (['DYE' => '500', 'DEV' => '1000', 'SHAMPOO' => '10'] as $code => $stock) {
            $this->p[$code] = Product::query()->create(['code' => 'BW-'.$code, 'name_en' => $code, 'is_service' => false, 'sale_price' => '0',
                'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            app(StockAdjustmentService::class)->settle($this->p[$code], $this->warehouse, $stock, $reason, null, null, '2');
        }
        $this->service = Service::query()->create(['code' => 'COLOUR', 'name_en' => 'Colour', 'duration_min' => 60, 'price' => '3000']);
        foreach ([['DYE', '60', 'colour'], ['DEV', '90', 'developer'], ['SHAMPOO', '20', null]] as [$code, $qty, $role]) {
            ServiceRecipe::query()->create(['service_id' => $this->service->id, 'product_id' => $this->p[$code]->id, 'qty' => $qty, 'unit' => 'g', 'role' => $role]);
        }
    }

    private function booking(): Appointment
    {
        $at = Carbon::today()->setTime(11, 0);
        $a = Appointment::query()->forceCreate(['company_id' => $this->company, 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour()]);
        AppointmentLine::query()->forceCreate(['company_id' => $this->company, 'appointment_id' => $a->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '3000']);

        return $a;
    }

    private function onHand(string $code): string
    {
        return bcadd(app(StockService::class)->floorQty($this->p[$code], $this->warehouse), '0', 2);
    }

    public function test_the_recipe_leaves_the_stock_once_and_a_short_shelf_only_warns(): void
    {
        $a = $this->booking();
        app(BookingFlow::class)->move((int) $a->id, BookingFlow::COMPLETED, null);

        $this->assertSame('440.00', $this->onHand('DYE'));
        $this->assertSame('910.00', $this->onHand('DEV'));
        $this->assertSame('10.00', $this->onHand('SHAMPOO'), 'তাকে ১০, লাগে ২০ — বেরোয় না');
        $this->assertSame(2, BackbarUse::query()->where('appointment_id', $a->id)->where('state', BackbarUse::USED)->whereNotNull('stock_movement_id')->count());
        $this->assertSame(1, BackbarUse::query()->where('appointment_id', $a->id)->where('state', BackbarUse::SHORT)->count());

        app(BackbarEngine::class)->consume((int) $a->id);
        $this->assertSame('440.00', $this->onHand('DYE'), 'দ্বিতীয়বার নয়');
        $this->assertSame(3, BackbarUse::query()->where('appointment_id', $a->id)->count());

        $this->get(route('beauty.today'))->assertOk()->assertSee('data-backbar-short', false)->assertSee('BW-SHAMPOO');
    }

    public function test_the_colour_formula_grams_win_over_the_recipe(): void
    {
        $a = $this->booking();
        ColourFormula::query()->forceCreate(['company_id' => $this->company, 'customer_id' => 1, 'branch_id' => $this->branch, 'appointment_id' => $a->id,
            'done_on' => Carbon::today()->toDateString(), 'shades' => '6.1 + 7.0', 'shade_grams' => '45', 'developer_grams' => '67.5']);

        app(BookingFlow::class)->move((int) $a->id, BookingFlow::COMPLETED, null);

        $this->assertSame('455.00', $this->onHand('DYE'), 'ফর্মুলার ৪৫ গ্রাম, রেসিপির ৬০ নয়');
        $this->assertSame('932.50', $this->onHand('DEV'));
        $this->assertSame(2, BackbarUse::query()->where('appointment_id', $a->id)->where('source', 'formula')->count());
    }
}
