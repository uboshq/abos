<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\BranchSettings;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterFeatures;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ হাতের বিল পরে তোলা (অ্যাপোলোর Manual Billing, মালিক ১৮ ডিসেম্বর ২০২৬) — হাতের নম্বর আর আসল তারিখে বিল ([[PosController::manualBill()]])।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - আসল তারিখ না বসালে, বা হাতের নম্বর না রাখলে — প্রথম পরীক্ষা লাল।
 * - একই হাতের নম্বর দুবার নিলে — দ্বিতীয় পরীক্ষা লাল।
 * - ৭ দিনের বেশি পেছালে — তৃতীয় পরীক্ষা লাল।
 * - সুইচ বন্ধেও নিলে — চতুর্থ পরীক্ষা লাল।
 */
final class AHandWrittenBillIsEnteredLaterTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    private function sell(string $no, string $date, string $key): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
            'manual' => ['no' => $no, 'date' => $date],
        ]);
    }

    public function test_the_bill_carries_the_hand_number_and_its_real_date(): void
    {
        $day = now()->subDays(2)->toDateString();
        $this->sell('HB-101', $day, 'mb-1')->assertSessionHasNoErrors()->assertRedirect();

        $bill = SalesInvoice::query()->where('manual_no', 'HB-101')->firstOrFail();
        $this->assertSame($day, $bill->trx_date->toDateString());

        $this->get(route('sales.pos.manual_bills'))->assertOk()->assertSee('HB-101');
    }

    public function test_the_same_hand_number_is_refused_the_second_time(): void
    {
        $this->sell('HB-102', now()->toDateString(), 'mb-2')->assertSessionHasNoErrors();
        $this->sell('HB-102', now()->toDateString(), 'mb-3')->assertSessionHasErrors('manual.no');

        $this->assertSame(1, SalesInvoice::query()->where('manual_no', 'HB-102')->count());
    }

    public function test_more_than_seven_days_back_is_refused(): void
    {
        $this->sell('HB-103', now()->subDays(9)->toDateString(), 'mb-4')->assertSessionHasErrors('manual.date');
    }

    public function test_the_switch_off_refuses_it(): void
    {
        app(BranchSettings::class)->set(CounterFeatures::key('manual_bill'), (int) $this->company->defaultBranch()?->id, false);

        $this->sell('HB-104', now()->toDateString(), 'mb-5')->assertSessionHasErrors('manual.no');
    }
}
