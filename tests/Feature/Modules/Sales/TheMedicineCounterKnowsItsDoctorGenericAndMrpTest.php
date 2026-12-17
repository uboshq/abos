<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\InvoiceRx;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ওষুধের কাউন্টার (অ্যাপোলো, মালিক ১৮ ডিসেম্বর ২০২৬) — ডাক্তার/রোগী বিলের পাশে ([[InvoiceRx]]), পণ্যের জেনেরিক আর MRP তালিকায়,
 *   MRP বদলালে পুরনোটা তারিখসহ ([[Product::booted()]])।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - ডাক্তারের নাম না রাখলে, বা ফাঁকা হলেও সারি বানালে — প্রথম দুই পরীক্ষা লাল।
 * - MRP বদলে পুরনোটা না রাখলে, বা না বদলেও রাখলে — MRP-র পরীক্ষা লাল।
 * - তালিকায় জেনেরিক/MRP না পাঠালে — তালিকার পরীক্ষা লাল।
 */
final class TheMedicineCounterKnowsItsDoctorGenericAndMrpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    private function sell(array $rx, string $key): void
    {
        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
            'rx' => $rx,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_the_doctor_and_patient_stay_beside_the_bill(): void
    {
        $this->sell(['doctor' => 'Dr. Karim', 'patient' => 'Salma'], 'rx-1');

        $rx = InvoiceRx::query()->where('invoice_id', SalesInvoice::query()->latest('id')->value('id'))->firstOrFail();
        $this->assertSame('Dr. Karim', $rx->doctor);
        $this->assertSame('Salma', $rx->patient);
        $this->assertFalse($rx->has_photo);
    }

    public function test_an_empty_box_makes_no_row(): void
    {
        $this->sell(['doctor' => ' ', 'patient' => ''], 'rx-2');

        $this->assertSame(0, InvoiceRx::query()->count());
    }

    public function test_a_changed_mrp_keeps_the_old_one_with_its_date(): void
    {
        $product = Product::query()->firstOrFail();
        $product->forceFill(['mrp' => '100'])->save();
        $this->assertNull($product->fresh()->old_mrp, 'ⓘ প্রথম MRP-তে পুরনো কিছু নেই');

        $product->forceFill(['mrp' => '120'])->save();
        $fresh = $product->fresh();
        $this->assertSame(0, bccomp('100', (string) $fresh->old_mrp, 4));
        $this->assertTrue($fresh->mrp_changed_on->isToday());

        $fresh->forceFill(['name_en' => $fresh->name_en.' x'])->save();
        $this->assertSame(0, bccomp('100', (string) $fresh->fresh()->old_mrp, 4), '⛔ MRP না বদলেও পুরনোটা বদলাল');
    }

    public function test_the_counter_list_carries_generic_and_mrp(): void
    {
        $id = (int) collect($this->get(route('sales.pos.index'))->viewData('products'))->first()->id;
        $product = Product::query()->findOrFail($id);
        $product->forceFill(['generic_name' => 'Paracetamol', 'strength' => '500 mg', 'mrp' => '10', 'rx_required' => true, 'pack_size' => 10])->save();
        $product->forceFill(['mrp' => '12'])->save();

        $row = collect($this->get(route('sales.pos.index'))->assertOk()->viewData('products'))->firstWhere('id', $id);

        $this->assertSame('Paracetamol 500 mg', $row->generic);
        $this->assertSame(0, bccomp('12', (string) $row->mrp, 4));
        $this->assertSame(0, bccomp('10', (string) $row->old_mrp, 4));
        $this->assertTrue($row->rx);
        $this->assertSame(10, $row->pack);
    }
}
