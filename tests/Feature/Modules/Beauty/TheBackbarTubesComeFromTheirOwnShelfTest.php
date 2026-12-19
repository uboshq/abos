<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ ব্যাকবারের মাল আলাদা গুদামে (পরিকল্পনা §13-66): শাখার "ব্যাকবারের গুদাম" দেওয়া থাকলে সেবার মাল ওখান থেকে কাটে, খুচরার
 *   প্রধান গুদাম ছোঁয় না; ব্যাকবারে তোলার পাতা কম-পড়া মাল দেখায়, আর সংখ্যা লিখলে Inventory-র নিজের স্থানান্তর (খসড়া) বসে —
 *   মাল সরে রওনা/বুঝে নেওয়ার পরে, Inventory-র পথে।
 */
final class TheBackbarTubesComeFromTheirOwnShelfTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    private int $branch;

    private Warehouse $main;

    private Warehouse $backbar;

    private Product $dye;

    private Service $service;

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

        $this->main = Warehouse::query()->withoutGlobalScopes()->where('company_id', $this->company)->whereNull('deleted_at')->where('branch_id', $this->branch)
            ->orderByDesc('is_default')->orderBy('id')->firstOrFail();
        $this->backbar = $this->main->replicate(['public_id']);
        $this->backbar->forceFill(['code' => 'BW-BACKBAR', 'name_en' => 'Backbar shelf', 'name_bn' => 'ব্যাকবার', 'is_default' => false])->save();

        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->firstOrFail();
        $this->dye = Product::query()->create(['code' => 'BW-DYE66', 'name_en' => 'Dye 66', 'is_service' => false, 'sale_price' => '0',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        app(StockAdjustmentService::class)->settle($this->dye, $this->main, '500', $reason, null, null, '2');
        app(StockAdjustmentService::class)->settle($this->dye, $this->backbar, '100', $reason, null, null, '2');
        $this->service = Service::query()->create(['code' => 'COL66', 'name_en' => 'Colour 66', 'duration_min' => 60, 'price' => '3000']);
        ServiceRecipe::query()->create(['service_id' => $this->service->id, 'product_id' => $this->dye->id, 'qty' => '60', 'unit' => 'g']);
    }

    private function serve(): void
    {
        $at = Carbon::today()->setTime(11, 0);
        $a = Appointment::query()->forceCreate(['company_id' => $this->company, 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour()]);
        AppointmentLine::query()->forceCreate(['company_id' => $this->company, 'appointment_id' => $a->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '3000']);
        app(BookingFlow::class)->move((int) $a->id, BookingFlow::COMPLETED, null);
    }

    private function onHand(Warehouse $w): string
    {
        return bcadd(app(StockService::class)->floorQty($this->dye, $w), '0', 2);
    }

    public function test_with_a_backbar_warehouse_the_service_takes_from_it_and_the_retail_shelf_is_untouched(): void
    {
        BranchProfile::query()->updateOrCreate(['branch_id' => $this->branch], ['backbar_warehouse_id' => $this->backbar->id]);
        $this->serve();
        $this->assertSame('40.00', $this->onHand($this->backbar));
        $this->assertSame('500.00', $this->onHand($this->main), '⛔ সেবার মাল খুচরার তাক থেকে কাটল।');

        $this->get(route('beauty.branch.edit', Branch::query()->findOrFail($this->branch)->public_id))->assertOk()->assertSee('name="backbar_warehouse_id"', false);
    }

    public function test_without_one_the_main_warehouse_is_used_as_before(): void
    {
        $this->serve();
        $this->assertSame('440.00', $this->onHand($this->main));
        $this->assertSame('100.00', $this->onHand($this->backbar));
        $this->get(route('beauty.backbar.restock'))->assertOk()->assertSee(__('beauty::backbar.no_backbar'));
    }

    public function test_the_restock_page_flags_a_low_shelf_and_drafts_an_inventory_transfer(): void
    {
        BranchProfile::query()->updateOrCreate(['branch_id' => $this->branch], ['backbar_warehouse_id' => $this->backbar->id]);
        $this->serve();
        $this->get(route('beauty.backbar.restock'))->assertOk()->assertSee('Dye 66')->assertSee(__('beauty::backbar.short'));

        $this->post(route('beauty.backbar.restock.store'), ['branch_id' => $this->branch, 'qty' => [$this->dye->id => '200']])->assertRedirect();
        $transfer = StockTransfer::query()->latest('id')->firstOrFail();
        $this->assertSame([$this->main->id, $this->backbar->id, DocumentStatus::DRAFT], [(int) $transfer->from_warehouse_id, (int) $transfer->to_warehouse_id, $transfer->status]);
        $this->assertSame('40.00', $this->onHand($this->backbar), '⛔ খসড়াতেই মাল সরে গেল — রওনা/বুঝে নেওয়া Inventory-র কাজ।');

        $other = Product::query()->create(['code' => 'BW-RETAIL', 'name_en' => 'Retail only', 'is_service' => false, 'sale_price' => '0',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->post(route('beauty.backbar.restock.store'), ['branch_id' => $this->branch, 'qty' => [$other->id => '5']])->assertNotFound();
        $this->post(route('beauty.backbar.restock.store'), ['branch_id' => $this->branch, 'qty' => [$this->dye->id => '0']])->assertSessionHasErrors('qty');
    }
}
