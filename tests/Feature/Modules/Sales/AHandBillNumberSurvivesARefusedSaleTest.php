<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterFeatures;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ হাতের বিলের নম্বর (manual_no) আর ইউনিক ইনডেক্স — মোছা সারিও ইনডেক্সে থাকে (Apollo রিভিউ, ১৮ ডিসেম্বর ২০২৬)।
 * ⛔ ফেরানো বিক্রি খসড়াটা মোছে; নম্বরটা থেকে গেলে একই হাতের বিল আবার তুলতে গেলে ভুলের বার্তা নয়, ৫০০ আসত।
 * ⛔ আগে মোছা বিলের নম্বর আবার দিলে — খোঁজা মোছা সারি দেখত না, ইনডেক্স দেখত: আবার ৫০০; এখন স্পষ্ট "আগেই তোলা"।
 */
final class AHandBillNumberSurvivesARefusedSaleTest extends TestCase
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
        $settings = app(SettingsService::class);
        $settings->set('sales.screen_pos', true);
        $settings->set(CounterFeatures::key('manual_bill'), true);

        // ⓘ খুচরা গ্রাহক — বাকির সীমা শূন্য, তাই টাকা ছাড়া বিল ফেরে
        $walkIn = Customer::query()->orderBy('id')->firstOrFail();
        $walkIn->forceFill(['credit_limit' => 0])->save();
        $settings->set('sales.walkin_customer_id', $walkIn->id);
    }

    private function sell(string $no, string $paid, string $key): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'paid' => $paid,
            'idempotency_key' => $key,
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
            'manual' => ['no' => $no, 'date' => now()->toDateString()],
        ]);
    }

    public function test_a_refused_sale_gives_its_hand_number_back(): void
    {
        $this->sell('HB-201', '0', 'mbr-1')->assertSessionHasErrors();
        $this->assertSame(0, SalesInvoice::query()->withTrashed()->where('manual_no', 'HB-201')->count(), '⛔ ফেরানো বিক্রির মোছা খসড়া হাতের নম্বর ধরে রাখল।');

        $this->sell('HB-201', '100000', 'mbr-2')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, SalesInvoice::query()->where('manual_no', 'HB-201')->count());
    }

    public function test_a_deleted_bills_hand_number_is_refused_with_a_message_not_a_crash(): void
    {
        $this->sell('HB-202', '100000', 'mbr-3')->assertSessionHasNoErrors();
        SalesInvoice::query()->where('manual_no', 'HB-202')->update(['deleted_at' => now()]);

        $this->sell('HB-202', '100000', 'mbr-4')->assertSessionHasErrors('manual.no');
    }
}
