<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৪ — বদলি যন্ত্র: কেবল খোলা ওয়ারেন্টির কাজে ফর্ম দেখায়; টাকার কাজে, অচেনা কোডে, সিরিয়ালের পণ্যে
 *    সিরিয়াল ছাড়া, আর ওয়ারেন্টির কারণ-কোড না থাকলে ফেরায় — কিছুই মজুদ থেকে বেরোয় না।
 */
final class AGoodUnitGoesHomeWhileTheBadOneWaitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    public function test_the_exchange_is_only_for_an_open_warranty_job_and_refuses_bad_input(): void
    {
        $warehouse = (int) Warehouse::query()->value('id');
        $product = Product::query()->get()->first(fn (Product $p) => ! $p->isService());
        $this->assertNotNull($product);
        $paid = $this->job(JobCard::OWN_PAID);
        $warranty = $this->job(JobCard::OWN_REPAIR);

        $this->get(route('service.job.show', ['job' => $warranty->id]))->assertOk()->assertSee('data-exchange-form', false);
        $this->get(route('service.job.show', ['job' => $paid->id]))->assertOk()->assertDontSee('data-exchange-form', false);

        $form = ['exchange_product' => $product->code, 'warehouse_id' => $warehouse];
        $this->post(route('service.job.exchange', ['job' => $paid->id]), $form)->assertSessionHasErrors('exchange_product');
        $this->post(route('service.job.exchange', ['job' => $warranty->id]), ['exchange_product' => 'NO-SUCH-CODE', 'warehouse_id' => $warehouse])
            ->assertSessionHasErrors('exchange_product');

        $product->forceFill(['track_serial' => true])->save();
        $this->post(route('service.job.exchange', ['job' => $warranty->id]), $form)->assertSessionHasErrors('exchange_serial');

        app(SettingsService::class)->set('service.warranty_reason', '');
        $this->post(route('service.job.exchange', ['job' => $warranty->id]), $form + ['exchange_serial' => 'X1'])->assertSessionHasErrors('exchange_product');
        $this->assertNull($warranty->fresh()->exchange_at);
    }

    private function job(string $kind): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-X-'.uniqid(), 'received_at' => now(),
            'intake_kind' => $kind, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'dead', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
