<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseReturn;
use App\Modules\Purchase\Services\PurchaseBillService;
use App\Modules\Purchase\Services\PurchaseReturnService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PartReturn;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobParts;
use App\Modules\Service\Services\PartReturns;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৭১ — নষ্ট/DOA যন্ত্রাংশ সরবরাহকারীর কাছে: ক্রয়-ফেরতের নিয়মিত পথে খসড়া (শেষ বিলের সারি ধরে),
 *   নষ্ট মাল খসড়ার সময় বেচা যায় না, পাকা হলে গুদাম ছাড়ে, বাতিলে আবার খালি; কাজ আবার ভালো যন্ত্রাংশ ধরে।
 */
final class ADeadPartGoesBackToItsSupplierTest extends TestCase
{
    use RefreshDatabase;

    private Product $part;

    private Warehouse $here;

    private Supplier $supplier;

    /** ⓘ sv23: ডেমোর গুদামে এই পণ্য আগে থেকেই থাকতে পারে — গোনা হয় তার ওপরে যা যোগ হলো */
    private string $baseFree = '0';

    private string $baseFloor = '0';

    private PurchaseBill $bill;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.parts.reserve', true);

        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->part = Product::query()->where('track_batch', false)->where('track_serial', false)->orderBy('id')->get()
            ->first(fn (Product $p) => ! $p->isService());
        $this->supplier = Supplier::query()->orderBy('id')->firstOrFail();
        $this->baseFree = bcadd(app(StockService::class)->availableQty($this->part, $this->here), '0', 4);
        $this->baseFloor = bcadd((string) app(StockService::class)->statesFor($this->part, $this->here)['floor'], '0', 4);

        $bills = app(PurchaseBillService::class);
        $this->bill = $bills->confirm($bills->create(
            ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->here->id, 'trx_date' => now()->toDateString(), 'supplier_bill_no' => 'DOA-1'],
            [['product_id' => $this->part->id, 'qty' => '10', 'rate' => '400']],
        ));
        app(StockService::class)->place($this->part, $this->here, '10', \App\Modules\Purchase\Models\PurchaseBill::STOCK_SOURCE, (int) $this->bill->id);
    }

    private function job(array $extra = []): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => $this->here->branch_id ?? CompanyContext::branchId(), 'document_no' => 'JOB-DOA-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ...$extra,
        ])->fresh();
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->part->id,
            'description' => 'Display', 'qty' => '1', 'unit_price' => '900', 'amount' => '900', 'line_no' => 1]);
        app(JobParts::class)->reserve($job);

        return $job;
    }

    private function free(): string
    {
        return bcsub(app(StockService::class)->availableQty($this->part, $this->here), $this->baseFree, 4);
    }

    private function line(JobCard $job): int
    {
        return (int) QuoteLine::query()->where('job_card_id', $job->id)->value('id');
    }

    public function test_a_dead_part_makes_a_draft_return_on_its_bill_is_set_aside_and_leaves_stock_when_sent(): void
    {
        $job = $this->job();
        $this->assertSame('9.0000', $this->free());

        $row = app(PartReturns::class)->open($job, ['quote_line_id' => $this->line($job), 'qty' => '1', 'reason' => 'doa', 'outcome' => 'replacement'], (int) $this->owner->id);

        $return = PurchaseReturn::acrossBranches()->with('lines')->findOrFail($row->purchase_return_id);
        $this->assertSame([DocumentStatus::DRAFT, (int) $this->supplier->id, (int) $this->bill->id],
            [$return->status, (int) $return->supplier_id, (int) $return->purchase_bill_id]);
        $this->assertSame((int) $this->bill->lines()->value('id'), (int) $return->lines->first()->purchase_bill_line_id);
        $this->assertSame('8.0000', $this->free(), 'the dead one is set aside and the job holds a good one');
        $this->assertSame(['1.0000'], array_values(array_map(fn ($q) => bcadd((string) $q, '0', 4), app(JobParts::class)->held($job))));

        app(PurchaseReturnService::class)->confirm($return);

        $this->assertSame(DocumentStatus::CONFIRMED, $return->fresh()->status);
        $this->assertSame('9.0000', bcsub((string) app(StockService::class)->statesFor($this->part, $this->here)['floor'], $this->baseFloor, 4), 'the dead part left the warehouse');
        $this->assertSame('8.0000', $this->free(), 'nothing set aside is left over');
        $this->assertSame('confirmed', $row->fresh()->state());
    }

    /** ⛔ abos-64 (৭১ ক) — একই সারির দ্বিতীয় ফেরত নয়: খসড়া খোলা থাকতে নয়, পাঠানোর পরেও যতটা বিল ততটার বেশি নয় */
    public function test_the_same_part_cannot_go_back_twice(): void
    {
        $job = $this->job();
        $data = ['quote_line_id' => $this->line($job), 'qty' => '1', 'reason' => 'doa', 'outcome' => 'replacement'];
        $row = app(PartReturns::class)->open($job, $data, (int) $this->owner->id);

        try {
            app(PartReturns::class)->open($job->fresh(), $data, (int) $this->owner->id);
            $this->fail('a second return while the first is a draft');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quote_line_id', $e->errors());
        }
        $this->assertSame('8.0000', $this->free(), 'the good part the job holds is not touched');

        app(PurchaseReturnService::class)->confirm(PurchaseReturn::acrossBranches()->findOrFail($row->purchase_return_id));
        try {
            app(PartReturns::class)->open($job->fresh(), $data, (int) $this->owner->id);
            $this->fail('the one part on the job is already returned');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('qty', $e->errors());
        }
        $this->assertSame(1, PartReturn::query()->where('job_card_id', $job->id)->count());
    }

    /** ⛔ abos-64 (৭১ খ) — যে বিলের সারি পুরো ফেরত হয়ে গেছে, সেটা নয়; ফেরতযোগ্য আগের বিলটা */
    public function test_a_fully_returned_bill_line_is_passed_over(): void
    {
        $bills = app(PurchaseBillService::class);
        $newer = $bills->confirm($bills->create(
            ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->here->id, 'trx_date' => now()->toDateString(), 'supplier_bill_no' => 'DOA-2'],
            [['product_id' => $this->part->id, 'qty' => '1', 'rate' => '450']],
        ));
        app(StockService::class)->place($this->part, $this->here, '1', \App\Modules\Purchase\Models\PurchaseBill::STOCK_SOURCE, (int) $newer->id);
        $returns = app(PurchaseReturnService::class);
        $returns->confirm($returns->create(
            ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->here->id, 'purchase_bill_id' => $newer->id, 'trx_date' => now()->toDateString()],
            [['product_id' => $this->part->id, 'qty' => '1', 'purchase_bill_line_id' => $newer->lines()->value('id')]],
        ));

        $job = $this->job();
        $row = app(PartReturns::class)->open($job, ['quote_line_id' => $this->line($job), 'qty' => '1', 'reason' => 'doa', 'outcome' => 'credit'], (int) $this->owner->id);

        $this->assertSame((int) $this->bill->id, (int) PurchaseReturn::acrossBranches()->findOrFail($row->purchase_return_id)->purchase_bill_id);
    }

    /** ⛔ abos-64 (৭১ গ) — নম্বর-রাখা যন্ত্রাংশ এখান থেকে নয় */
    public function test_a_serial_part_is_refused_with_a_clear_word(): void
    {
        $job = $this->job();
        $this->part->forceFill(['track_serial' => true])->save();

        try {
            app(PartReturns::class)->open($job, ['quote_line_id' => $this->line($job), 'qty' => '1', 'reason' => 'doa', 'outcome' => 'credit'], (int) $this->owner->id);
            $this->fail('a serial part needs its piece picked');
        } catch (ValidationException $e) {
            $this->assertSame([__('service::validation.part_return_serial')], $e->errors()['quote_line_id']);
        }
    }

    public function test_a_cancelled_draft_frees_what_was_set_aside(): void
    {
        $job = $this->job();
        $row = app(PartReturns::class)->open($job, ['quote_line_id' => $this->line($job), 'qty' => '1', 'reason' => 'failed', 'outcome' => 'credit'], (int) $this->owner->id);
        $this->assertSame('8.0000', $this->free());

        app(PurchaseReturnService::class)->cancel(PurchaseReturn::acrossBranches()->findOrFail($row->purchase_return_id), 'Supplier took it back on the phone');

        $this->assertSame('9.0000', $this->free());
        $this->assertSame('cancelled', $row->fresh()->state());
    }

    public function test_a_billed_job_and_a_part_without_stock_line_are_refused(): void
    {
        $billed = $this->job(['sales_invoice_id' => \Illuminate\Support\Facades\DB::table('sal_invoices')->value('id')]);
        if ($billed->sales_invoice_id !== null) {
            try {
                app(PartReturns::class)->open($billed, ['quote_line_id' => $this->line($billed), 'qty' => '1', 'reason' => 'doa', 'outcome' => 'credit'], (int) $this->owner->id);
                $this->fail('a billed job sent a part back');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('job', $e->errors());
            }
        }

        $job = $this->job();
        $this->expectException(ValidationException::class);
        app(PartReturns::class)->open($job, ['quote_line_id' => $this->line($job), 'qty' => '2', 'reason' => 'doa', 'outcome' => 'credit'], (int) $this->owner->id);
    }

    public function test_the_job_page_form_needs_the_part_return_key(): void
    {
        $job = $this->job();
        $tech = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $tech->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        foreach (['service.view', 'service.job.view', 'service.job.update'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $tech->givePermissionTo(['service.view', 'service.job.view', 'service.job.update']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $body = ['quote_line_id' => $this->line($job), 'qty' => '1', 'reason' => 'doa', 'outcome' => 'credit'];

        $this->actingAs($tech->fresh())->post(route('service.job.part_return', ['job' => $job->id]), $body)->assertForbidden();
        $this->assertSame(0, PartReturn::query()->count());

        $this->actingAs($this->owner)->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-part-returns', false);
        $this->post(route('service.job.part_return', ['job' => $job->id]), $body)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, PartReturn::query()->count());
    }
}
