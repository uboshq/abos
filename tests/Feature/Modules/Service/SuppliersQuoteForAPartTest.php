<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchase\Models\PurchaseRequisition;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PartQuote;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪২ — যন্ত্রাংশে সরবরাহকারীদের দর ([[PartQuoteController]], [[JobParts::specialOrder()]])।
 *
 * ⓘ যা ধরে: জবের কোটেশনে নেই এমন যন্ত্রাংশ আর অচেনা সরবরাহকারী ফেরে; দুটো দর, একটা বাছলে আরেকটা বাছা থাকে না;
 *   বিশেষ অর্ডারের চাহিদার লাইনে বাছা দর আর সরবরাহকারীর নাম।
 */
final class SuppliersQuoteForAPartTest extends TestCase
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
        $settings->set('service.sms.stages', '');
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.quote_signature', false);
    }

    public function test_the_chosen_quote_goes_on_the_special_order(): void
    {
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $product = Product::query()->where('track_batch', false)->where('is_service', false)->where('is_active', true)->orderBy('id')->firstOrFail();
        // ⓘ sv23: সরবরাহকারী খোঁজা হয় কাজের শাখায় (d67df44e8) — ডেমোর সরবরাহকারীতে শাখা নাও থাকতে পারে, তাই কাজের শাখায় বসানো
        $branch = $warehouse->branch_id ?? CompanyContext::branchId();
        $suppliers = Supplier::query()->whereNotNull('code')->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch))->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $suppliers, 'ⓘ ডেমোতে দুটো সরবরাহকারী লাগে');
        $suppliers->each(fn (Supplier $s) => $s->forceFill(['branch_id' => $branch])->save());
        $have = app(StockService::class)->availableQty($product, $warehouse);

        $job = JobCard::query()->create([
            'branch_id' => $warehouse->branch_id ?? CompanyContext::branchId(), 'document_no' => 'JOB-PQ-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::AWAITING_CONSENT, 'customer_name' => 'Test', 'customer_phone' => '01700000142',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'quote_version' => 1, 'quote_total' => '1500', 'diagnosis' => 'Broken screen',
        ]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $product->id, 'description' => 'Display',
            'qty' => bcadd($have, '2', 4), 'unit_price' => '1500', 'amount' => '1500', 'line_no' => 1]);
        $job = app(JobWorkflow::class)->consent($job->fresh(), true, 'phone', null);
        $url = route('service.job.part_quote', ['job' => $job->id]);

        $other = Product::query()->where('is_service', false)->whereKeyNot($product->id)->firstOrFail();
        $this->post($url, ['product_id' => $other->id, 'supplier_code' => $suppliers[0]->code, 'rate' => '900'])->assertSessionHasErrors('product_id');
        $this->post($url, ['product_id' => $product->id, 'supplier_code' => 'NO-SUCH', 'rate' => '900'])->assertSessionHasErrors('supplier_code');
        $this->post($url, ['product_id' => $product->id, 'supplier_code' => $suppliers[0]->code, 'rate' => '900', 'lead_days' => 3])->assertSessionHasNoErrors();
        $this->post($url, ['product_id' => $product->id, 'supplier_code' => $suppliers[1]->code, 'rate' => '850.5'])->assertSessionHasNoErrors();
        [$first, $second] = PartQuote::query()->orderBy('id')->get()->all();

        $this->post(route('service.job.part_quote.choose', ['job' => $job->id, 'quote' => $first->id]))->assertSessionHasNoErrors();
        $this->post(route('service.job.part_quote.choose', ['job' => $job->id, 'quote' => $second->id]))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $first->fresh()->chosen);
        $this->assertTrue((bool) $second->fresh()->chosen);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-part-quote="'.$second->id.'"', false);

        $this->post(route('service.job.special_order', ['job' => $job->id]))->assertSessionHasNoErrors();
        $line = PurchaseRequisition::query()->with('lines')->findOrFail($job->fresh()->special_order_id)->lines->first();
        $this->assertSame(0, bccomp('850.5', (string) $line->estimated_rate, 4));
        $this->assertStringContainsString($suppliers[1]->name(), (string) $line->narration);
    }
}
