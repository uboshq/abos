<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BackbarUse;
use App\Modules\Beauty\Models\BackbarUseBatch;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Beauty\Reports\BeautyCenterReports;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\MasterData\Models\ReasonCode;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ ব্যাকবারের ব্যাচ (পরিকল্পনা §13 সারি 97; CO 19 ডিসেম্বর 2026) — রঙের একটা ব্যাচ ফেরত ডাকা হলে কার গায়ে সেটা লেগেছিল।
 *
 * দাবি:
 * - সেবা শেষে মাল আগে-মেয়াদ-আগে নিয়মে দুই ব্যাচে ভাগ হলে দুটো ব্যাচই ব্যবহারের সাথে লেখা থাকে, কতটা করে (প্রথমটা কেবল নয়)।
 * - "কে কোন ব্যাচ পেলেন" রিপোর্ট ব্যাচ ধরে ছাঁকলে সেই অতিথি আর ফোন দেয়; পাতা খোলে।
 */
final class ARecalledBatchNamesEveryGuestItTouchedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tube_split_over_two_batches_names_both_and_the_report_finds_the_guest(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);

        $warehouse = Warehouse::query()->withoutGlobalScopes()->where('company_id', $company->id)->whereNull('deleted_at')->where('branch_id', $branch)->orderByDesc('is_default')->orderBy('id')->first()
            ?? Warehouse::query()->withoutGlobalScopes()->where('company_id', $company->id)->whereNull('deleted_at')->orderByDesc('is_default')->orderBy('id')->firstOrFail();
        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->firstOrFail();
        $dye = Product::query()->create(['code' => 'BW-DYE', 'name_en' => 'Dye', 'is_service' => false, 'sale_price' => '0',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $dye->forceFill(['track_batch' => true])->save();
        $old = Batch::query()->create(['product_id' => $dye->id, 'batch_no' => 'LOT-OLD', 'expiry_date' => now()->addMonth()->toDateString()]);
        $new = Batch::query()->create(['product_id' => $dye->id, 'batch_no' => 'LOT-NEW', 'expiry_date' => now()->addYear()->toDateString()]);
        app(StockAdjustmentService::class)->settle($dye, $warehouse, '30', $reason, null, null, '2', $old);
        app(StockAdjustmentService::class)->settle($dye, $warehouse, '100', $reason, null, null, '2', $new);

        $service = Service::query()->create(['code' => 'COLOUR', 'name_en' => 'Colour', 'duration_min' => 60, 'price' => '3000']);
        ServiceRecipe::query()->create(['service_id' => $service->id, 'product_id' => $dye->id, 'qty' => '60', 'unit' => 'g', 'role' => 'colour']);
        $guest = Customer::query()->firstOrFail();
        $guest->forceFill(['phone' => '01711000777'])->save();

        $at = Carbon::today()->setTime(11, 0);
        $a = Appointment::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $branch, 'customer_id' => $guest->id, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour()]);
        AppointmentLine::query()->forceCreate(['company_id' => $company->id, 'appointment_id' => $a->id, 'service_id' => $service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '3000']);
        app(BookingFlow::class)->move((int) $a->id, BookingFlow::COMPLETED, null);

        $use = BackbarUse::query()->where('appointment_id', $a->id)->where('state', BackbarUse::USED)->firstOrFail();
        $split = BackbarUseBatch::query()->where('backbar_use_id', $use->id)->orderBy('id')->get()
            ->map(fn (BackbarUseBatch $b) => [(int) $b->batch_id, bcadd((string) $b->qty, '0', 2)])->all();
        $this->assertSame([[(int) $old->id, '30.00'], [(int) $new->id, '30.00']], $split, 'আগে-মেয়াদ ব্যাচ আগে, বাকিটা পরেরটা থেকে — দুটোই লেখা');

        $today = now()->toDateString();
        $rows = app(ReportEngine::class)->run(BeautyCenterReports::BATCH_TRACE, ['from' => $today, 'to' => $today, 'batch_id' => $new->id])->rows;
        $this->assertCount(1, $rows);
        $row = (array) $rows[0];
        $this->assertSame(['LOT-NEW', '01711000777'], [$row['batch_no'], $row['phone']]);

        $this->get(route('beauty.report.show', ['slug' => 'batch-trace', 'from' => $today, 'to' => $today]))
            ->assertOk()->assertSee('LOT-OLD')->assertSee('LOT-NEW');
    }
}
