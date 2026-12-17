<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobParts;
use App\Modules\Service\Services\JobWorkflow;
use App\Core\Services\SmsOutboxService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * ⭐ সার্ভিস ধাপ ৩ বাইরের দিক থেকে — ধরা যন্ত্রাংশ ([[JobParts]]) কাউন্টারে বিক্রি হয় না, আর শেষ মাল দুই কাজে ধরা যায় না।
 *
 * ⓘ যা ধরে: কাজ শেষ মালটুকু ধরলে কাউন্টার সেটা বেচতে পারে না, বিক্রয়যোগ্য ঋণাত্মক হয় না; শেষ এককটা প্রথম কাজ পায়,
 *   দ্বিতীয় কাজ "যন্ত্রাংশের অপেক্ষা"-য় যায়, কিছু ধরে না, মাল ঋণাত্মক হয় না; একই কাজ দুবার ধরলে দ্বিগুণ ধরা হয় না;
 *   ছাড়লে মাল আবার কাউন্টারে বিক্রয়যোগ্য।
 * ⓘ "একসাথে" এখানে পরপর — দুই সংযোগে সত্যিকারের একসাথে ধরা Two…-ধাঁচের আলাদা টেস্টের কাজ।
 */
final class TheKeptPartsCannotBeSoldOrTakenTwiceTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Warehouse $warehouse;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();

        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.stages', '');
        $settings->set('service.quote_signature', false);
        $settings->set('service.parts.reserve', true);
        $settings->set('sales.screen_pos', true);

        $this->mock(SmsOutboxService::class, function (MockInterface $m): void {
            $m->shouldReceive('hasPhone')->andReturn(true);
            $m->shouldReceive('queue')->andReturn(new SmsOutbox);
        });

        $this->stock = app(StockService::class);
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('is_service', false)->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->stock->move(product: $this->product, warehouse: $this->warehouse, sourceType: StockService::ADJUSTMENT,
            sourceId: (int) $this->product->id, floor: '5');

        $till = app(CashTillService::class)->create(['name_en' => 'Counter S', 'name_bn' => 'কাউন্টার S', 'holder_id' => $owner->id]);
        app(ShiftService::class)->open($till, '0');
    }

    public function test_parts_a_job_keeps_cannot_be_sold_at_the_counter(): void
    {
        $have = $this->available();
        $this->assertSame(1, bccomp($have, '0', 4), 'প্রস্তুতিটাই ভুল — মাল নেই।');
        $job = app(JobWorkflow::class)->consent($this->quoted($have), true, 'phone', null);
        $this->assertSame(JobCard::IN_REPAIR, $job->status);
        $this->assertSame(0, bccomp($this->available(), '0', 4));

        $bills = SalesInvoice::query()->count();
        $sold = true;
        try {
            $this->sell('1', 'kp-1');
        } catch (\Throwable) {
            $sold = false;
        }

        $this->assertFalse($sold, '⛔ কাজের জন্য ধরা মাল কাউন্টারে বিক্রি হলো।');
        $this->assertSame($bills, SalesInvoice::query()->count());
        $this->assertSame(0, bccomp($this->available(), '0', 4), '⛔ বিক্রয়যোগ্য মাল ঋণাত্মক হলো।');
        $this->assertSame(0, bccomp($have, $this->held($job), 4), 'কাজের ধরা মাল কমে গেল।');
    }

    public function test_the_last_unit_goes_to_one_job_and_the_other_waits_for_parts(): void
    {
        $have = $this->available();
        $first = app(JobWorkflow::class)->consent($this->quoted($have), true, 'phone', null);
        $second = app(JobWorkflow::class)->consent($this->quoted('1'), true, 'phone', null);

        $this->assertSame(JobCard::IN_REPAIR, $first->status);
        $this->assertSame(JobCard::AWAITING_PARTS, $second->status, '⛔ মাল নেই, অথচ দ্বিতীয় কাজ মেরামতে গেল।');
        $this->assertSame(0, bccomp($this->held($second), '0', 4), '⛔ দ্বিতীয় কাজ নেই-মাল ধরল।');
        $this->assertSame(0, bccomp($this->available(), '0', 4), '⛔ মাল ঋণাত্মক হলো।');
    }

    public function test_keeping_twice_for_one_job_does_not_keep_double(): void
    {
        $job = app(JobWorkflow::class)->consent($this->quoted('2'), true, 'phone', null);
        $after = $this->available();

        app(JobParts::class)->reserve(JobCard::query()->findOrFail($job->id));
        app(JobParts::class)->reserve(JobCard::query()->findOrFail($job->id));

        $this->assertSame(0, bccomp($this->held($job), '2', 4));
        $this->assertSame(0, bccomp($this->available(), $after, 4));
    }

    public function test_let_go_parts_can_be_sold_again(): void
    {
        $have = $this->available();
        $job = app(JobWorkflow::class)->consent($this->quoted($have), true, 'phone', null);
        app(JobWorkflow::class)->move($job, JobCard::CANCELLED, 'customer left');

        $this->assertSame(0, bccomp($this->available(), $have, 4));
        $this->sell('1', 'kp-2');
        $this->assertSame(0, bccomp($this->available(), bcsub($have, '1', 4), 4));
    }

    private function available(): string
    {
        return $this->stock->availableQty($this->product->fresh(), $this->warehouse);
    }

    private function held(JobCard $job): string
    {
        return (string) (app(JobParts::class)->held($job)[(int) $this->product->id] ?? '0');
    }

    private function sell(string $qty, string $key): void
    {
        app(PosService::class)->checkout(
            ['warehouse_id' => $this->warehouse->id, 'paid' => '1000', 'idempotency_key' => $key],
            [['product_id' => $this->product->id, 'qty' => $qty, 'rate' => '1000']],
        );
    }

    private function quoted(string $qty): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => $this->warehouse->branch_id ?? CompanyContext::branchId(), 'document_no' => 'JOB-K-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::AWAITING_CONSENT, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'quote_version' => 1, 'quote_total' => '1500', 'diagnosis' => 'Broken screen',
        ]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->product->id, 'description' => 'Part',
            'qty' => $qty, 'unit_price' => '1500', 'amount' => '1500', 'line_no' => 1]);

        return $job->fresh();
    }
}
