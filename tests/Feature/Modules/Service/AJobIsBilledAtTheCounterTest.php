<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobBilling;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিস S4/S5 — জব কার্ড থেকে কাউন্টারের বিল আর হাতে দেওয়া ([[JobBilling]])।
 *
 * ⓘ যা ধরে: বিলের লাইন (যন্ত্রাংশ মাল, মজুরি সেবা পণ্য), মেরামত হলে ফি মাফ, টাকা না নিয়ে হাতে দেওয়া নয়, একবারই বিল,
 *   ওয়ারেন্টির কাজে বিল নেই, আর বিলে মজুদ কমে কেবল যন্ত্রাংশের।
 */
final class AJobIsBilledAtTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private Product $part;

    private Product $labour;

    private Product $fee;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->part = Product::query()->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        app(StockService::class)->move(product: $this->part, warehouse: $this->warehouse, sourceType: 'test_opening', sourceId: $this->part->id, floor: '20');

        $this->labour = $this->serviceProduct('SVC-LAB-T');
        $this->fee = $this->serviceProduct('SVC-DIAG-T');

        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.labour_code', 'SVC-LAB-T');
        $settings->set('service.diagnosis_code', 'SVC-DIAG-T');
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.sms.feedback', false);
    }

    public function test_a_repaired_paid_job_bills_parts_as_goods_and_labour_as_service_and_waives_the_fee(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $lines = app(JobBilling::class)->linesFor($job);

        $this->assertCount(2, $lines, 'যন্ত্রাংশ + মজুরি; মেরামত হলে রোগনির্ণয়ের ফি মাফ।');
        $this->assertSame($this->part->id, $lines[0]['product_id']);
        $this->assertSame($this->labour->id, $lines[1]['product_id']);
        $this->assertSame('1500.0000', app(JobBilling::class)->total($job));
    }

    public function test_a_declined_job_bills_only_the_diagnosis_fee(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::DECLINED);
        $lines = app(JobBilling::class)->linesFor($job);

        $this->assertCount(1, $lines);
        $this->assertSame($this->fee->id, $lines[0]['product_id']);
    }

    public function test_the_device_waits_until_the_counter_has_the_money(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $billing = app(JobBilling::class);

        $invoice = $billing->bill($job, $this->warehouse->id);
        $this->assertSame($invoice->id, $job->fresh()->sales_invoice_id);

        try {
            $billing->bill($job->fresh(), $this->warehouse->id);
            $this->fail('⛔ একই কাজের দ্বিতীয় বিল হয়ে গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('bill', $e->errors());
        }

        try {
            $billing->deliver($job->fresh(), 'Rahim', null);
            $this->fail('⛔ টাকা না নিয়েই যন্ত্র হাতে দেওয়া গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('deliver', $e->errors());
        }

        $floor = app(StockService::class)->floorQty($this->part, $this->warehouse);
        $paid = app(SalesInvoiceService::class)->confirm(app(PosService::class)->resume($invoice)->fresh(['lines.product']), '1500');
        $this->assertContains($paid->status, DocumentStatus::POSTED);
        $this->assertSame(0, bccomp(bcsub($floor, app(StockService::class)->floorQty($this->part, $this->warehouse), 4), '1', 4), 'যন্ত্রাংশ ১টা কমার কথা।');
        $this->assertSame(0, StockMovement::query()->where('product_id', $this->labour->id)->count(), '⛔ মজুরিতে মজুদ নড়েছে।');

        $done = $billing->deliver($job->fresh(), 'Rahim', null);
        $this->assertSame(JobCard::DELIVERED, $done->status);
        $this->assertNotNull($done->closed_at);
        $this->assertNotNull($done->repair_warranty_to, 'মেরামতের ওয়ারেন্টির দিন বসার কথা।');
    }

    /** ⭐ ফাঁক ৭৭ — বাসাতেই বিল আর টাকা: পুরো টাকা না হলে নয়; হলে বিল পাকা, কাজ বন্ধ, প্রমাণ = ভিজিটের সই */
    public function test_the_technician_bills_and_takes_the_money_at_the_house(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $visit = new \App\Modules\Service\Models\FieldVisit(['branch_id' => $job->branch_id, 'job_card_id' => $job->id, 'address' => 'Dhaka', 'scheduled_at' => now()->subHour()]);
        $visit->forceFill(['state' => \App\Modules\Service\Models\FieldVisit::DONE, 'finished_at' => now(), 'signer_name' => 'Karim',
            'signature' => 'data:image/png;base64,iVBORw0KGgo='])->save();

        $this->get(route('service.field.show', ['visit' => $visit->id]))->assertOk()->assertSee('data-collect-at-visit', false);

        try {
            app(JobBilling::class)->collectAtVisit($visit, $this->warehouse->id, '1000', null, null);
            $this->fail('⛔ বাসায় কম টাকা নিয়ে কাজ বন্ধ হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('paid', $e->errors());
        }
        $this->assertNull($job->fresh()->sales_invoice_id, '⛔ ফেরত দেওয়া চেষ্টায় বিল রয়ে গেল।');

        // ⛔ নগদ — নিজের চালু বাক্স ছাড়া নয় (ভিজিটে টেকনিশিয়ানই নেই)
        $this->post(route('service.field.collect', ['visit' => $visit->id]), ['warehouse_id' => $this->warehouse->id, 'paid' => '1500'])
            ->assertSessionHasErrors('payment_method_id');
        $this->assertSame(JobCard::READY, $job->fresh()->status);

        $bkash = \App\Modules\Accounts\Models\Account::query()->create([
            'code' => '1105-BKT', 'name_en' => 'bKash Merchant', 'name_bn' => 'বিকাশ মার্চেন্ট',
            'parent_id' => \App\Modules\Accounts\Services\StandardChart::find(\App\Modules\Accounts\Services\StandardChart::MOBILE_MONEY)->id,
            'type' => \App\Modules\Accounts\Models\Account::ASSET, 'nature' => \App\Modules\Accounts\Models\Account::DEBIT,
            'money_kind' => \App\Modules\Accounts\Models\Account::MFS, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
        $method = \App\Modules\MasterData\Models\PaymentMethod::query()->create(['code' => 'BKT', 'name_en' => 'bKash', 'name_bn' => 'বিকাশ',
            'kind' => 'mfs', 'account_id' => $bkash->id, 'needs_reference' => true, 'is_active' => true]);
        $this->post(route('service.field.collect', ['visit' => $visit->id]), ['warehouse_id' => $this->warehouse->id, 'paid' => '1500',
            'payment_method_id' => $method->id, 'reference' => 'TRX9K21'])->assertSessionHasNoErrors()->assertRedirect();

        $done = $job->fresh();
        $this->assertSame(JobCard::DELIVERED, $done->status);
        $this->assertSame('visit', $done->pickup_checked_by);
        $this->assertSame('Karim', $done->collected_by);
        $this->assertContains($done->invoice->status, DocumentStatus::POSTED);
        $this->assertSame(0, bccomp('1500', (string) $done->invoice->total, 4));
    }

    /** ⭐ ফাঁক ৩৩ — প্রণোদনা: হাতে দেওয়া, বিল নিশ্চিত কাজের মজুরির সারি × % ; বিল না হলে মজুরি গোনা হয় না */
    public function test_the_incentive_counts_the_labour_of_paid_delivered_jobs(): void
    {
        app(SettingsService::class)->set('service.incentive_percent', 10);
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => auth()->id(), 'skills' => ['phone'], 'is_active' => true]);
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $job->forceFill(['technician_id' => $tech->id])->save();
        $reports = app(ServiceReports::class);

        $row = $reports->technicians(now()->subDays(29), now()->endOfDay()->addDay())->first();
        $this->assertSame(0, bccomp((string) $row['labour'], '0', 2), '⛔ বিলের আগেই মজুরি গোনা হলো।');

        $billing = app(JobBilling::class);
        $invoice = $billing->bill($job->fresh(), $this->warehouse->id);
        $this->payInFull(app(SalesInvoiceService::class)->confirm(app(PosService::class)->resume($invoice)->fresh(['lines.product']), '1500'));
        $billing->deliver($job->fresh(), 'Rahim', null);

        $row = $reports->technicians(now()->subDays(29), now()->endOfDay()->addDay())->first();
        $this->assertSame(0, bccomp((string) $row['labour'], '500', 2), $this->billState($job));
        $this->assertSame(0, bccomp((string) $row['incentive'], '50', 2));
    }

    /** ⭐ ফাঁক ১৩৩ — কমিশনের হিসাব-পাতা: "দেওয়া হয়েছে" দিলে সেই কাজ আর কোনো পাতায় আসে না; কিছু বাকি না থাকলে চিহ্ন নেয় না */
    public function test_a_paid_commission_is_not_paid_twice(): void
    {
        app(SettingsService::class)->set('service.incentive_percent', 10);
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => auth()->id(), 'skills' => ['phone'], 'is_active' => true]);
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $job->forceFill(['technician_id' => $tech->id])->save();
        $billing = app(JobBilling::class);
        $invoice = $billing->bill($job->fresh(), $this->warehouse->id);
        $this->payInFull(app(SalesInvoiceService::class)->confirm(app(PosService::class)->resume($invoice)->fresh(['lines.product']), '1500'));
        $billing->deliver($job->fresh(), 'Rahim', null);
        $period = ['technician_id' => $tech->id, 'from' => now()->subDays(29)->toDateString(), 'to' => now()->addDay()->toDateString()];

        $this->get(route('service.report.commission', $period))->assertOk()->assertSee('data-commission-job="'.$job->id.'"', false);
        $this->post(route('service.report.commission.pay', $period + ['note' => 'cash']))->assertRedirect()->assertSessionHasNoErrors();

        $payout = \App\Modules\Service\Models\CommissionPayout::query()->sole();
        $this->assertSame(0, bccomp((string) $payout->amount, '50', 2));
        $this->assertSame(1, $payout->jobs);
        $this->assertSame((int) $payout->id, (int) $job->fresh()->commission_payout_id);
        $this->assertTrue(app(ServiceReports::class)->commissionJobs((int) $tech->id, now()->subDays(29), now()->addDay())->isEmpty(), '⛔ দেওয়া কাজ আবার পাতায়');
        $this->post(route('service.report.commission.pay', $period))->assertSessionHasErrors('technician_id');
        $this->assertSame(1, \App\Modules\Service\Models\CommissionPayout::query()->count());
    }

    /** ⭐ ফাঁক ১৪৩ — গুডউইল: সইয়ের আগে বিল লাগে, কোটেশন আটকানো; "হ্যাঁ"-তে বিল নেই; "না"-তে আবার চাওয়া যায় */
    public function test_a_free_repair_waits_for_the_signature(): void
    {
        app(\App\Modules\Approval\Services\ApprovalFlowService::class)->create(['module' => \App\Modules\Service\Services\Goodwill::MODULE, 'action' => \App\Modules\Service\Services\Goodwill::ACTION, 'is_active' => true],
            [['level' => 1, 'approver_type' => \App\Models\ApprovalFlowStep::BY_USER, 'approver_id' => User::query()->where('email', 'accounts@abos.test')->value('id'), 'requires_all' => false]]);
        $this->app->forgetInstance(\App\Core\Engines\Approval\ApprovalEngine::class);
        $billing = app(JobBilling::class);
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-goodwill', false);

        $this->post(route('service.job.goodwill', ['job' => $job->id]), ['goodwill_reason' => 'Loyal customer, our delay'])->assertSessionHasNoErrors();
        $asked = \App\Modules\Service\Models\GoodwillRequest::query()->where('job_card_id', $job->id)->sole();
        $this->assertSame('waiting', $asked->status);
        $this->assertTrue($billing->needsBill($job->fresh()), 'still billed before the signature');
        $this->assertTrue(\App\Modules\Service\Services\Goodwill::locksQuote($job->fresh()));
        $this->post(route('service.job.goodwill', ['job' => $job->id]), ['goodwill_reason' => 'again please'])->assertSessionHasErrors('goodwill_reason');

        $approval = \App\Models\Approval::query()->where('approvable_type', \App\Modules\Service\Models\GoodwillRequest::class)->where('approvable_id', $asked->id)->firstOrFail();
        $this->get(route('approval.inbox.show', $approval->id))->assertOk();
        // ⓘ রিভিউ (abos-64): আসল পথ — ইনবক্সের সিদ্ধান্ত → ApprovalDecided → GrantTheSignedGoodwill
        $signer = User::query()->where('email', 'accounts@abos.test')->firstOrFail();
        app(\App\Core\Engines\Approval\ApprovalEngine::class)->reject($approval->fresh(), $signer, 'Not this time');
        $this->assertSame('rejected', $asked->fresh()->status);
        $this->assertTrue($billing->needsBill($job->fresh()));

        $again = app(\App\Modules\Service\Services\Goodwill::class)->ask($job->fresh(), 'Second try, manager agreed');
        $yes = \App\Models\Approval::query()->where('approvable_type', \App\Modules\Service\Models\GoodwillRequest::class)->where('approvable_id', $again->id)->firstOrFail();
        app(\App\Core\Engines\Approval\ApprovalEngine::class)->approve($yes->fresh(), $signer);
        $this->assertSame('approved', $again->fresh()->status);
        $this->assertNotNull($job->fresh()->goodwill_at);
        $this->assertFalse($billing->needsBill($job->fresh()), '⛔ signed goodwill still billed');
        // ⓘ রিভিউ (abos-64): গুডউইল ওয়ারেন্টি নয় — বদলি যন্ত্র দেওয়া যায় না
        $this->assertFalse($job->fresh()->isWarrantyLike());
        $this->assertFalse(auth()->user()->can('exchange', $job->fresh()), '⛔ goodwill opened a replacement device');
    }

    /** ⭐ ফাঁক ৮৪ — দামের তালিকার কাজে নির্দিষ্ট প্রণোদনা থাকলে সেই সারিতে % নয়, সেই টাকা */
    public function test_a_fixed_incentive_on_the_price_list_replaces_the_percent_for_that_line(): void
    {
        app(SettingsService::class)->set('service.incentive_percent', 10);
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => auth()->id(), 'skills' => ['phone'], 'is_active' => true]);
        $item = \App\Modules\Service\Models\PriceItem::query()->create(['device_type' => 'phone', 'name' => 'Screen fitting', 'labour_price' => '500',
            'commission' => '80', 'is_active' => true]);
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $job->forceFill(['technician_id' => $tech->id])->save();
        // ⓘ সারি বসার দিনে তালিকার টাকা ধরা থাকে ([[JobWorkflow::quote()]]); পরে তালিকা বদলালেও হিসাব সেই দিনের (abos-64)
        QuoteLine::query()->where('job_card_id', $job->id)->where('kind', QuoteLine::LABOUR)->update(['price_item_id' => $item->id, 'commission' => '80']);
        $item->forceFill(['commission' => '200'])->save();

        $billing = app(JobBilling::class);
        $invoice = $billing->bill($job->fresh(), $this->warehouse->id);
        $this->payInFull(app(SalesInvoiceService::class)->confirm(app(PosService::class)->resume($invoice)->fresh(['lines.product']), '1500'));
        $billing->deliver($job->fresh(), 'Rahim', null);

        $row = app(ServiceReports::class)->technicians(now()->subDays(29), now()->endOfDay()->addDay())->first();
        $this->assertSame(0, bccomp((string) $row['incentive'], '80', 2), '⛔ নির্দিষ্ট প্রণোদনার বদলে % ধরা হলো। '.$this->billState($job));
        $this->get(route('service.price.edit', ['item' => $item->id]))->assertOk()->assertSee('name="commission"', false);
    }

    public function test_a_warranty_job_has_no_bill(): void
    {
        $job = $this->job(JobCard::OWN_REPAIR, JobCard::REPAIRED);

        $this->assertSame([], app(JobBilling::class)->linesFor($job));
        $this->assertFalse(app(JobBilling::class)->needsBill($job));

        try {
            app(JobBilling::class)->bill($job, $this->warehouse->id);
            $this->fail('⛔ ওয়ারেন্টির কাজে গ্রাহকের বিল হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('bill', $e->errors());
        }
    }

    public function test_a_warranty_job_with_parts_waits_for_them_to_be_booked(): void
    {
        $job = $this->job(JobCard::OWN_REPAIR, JobCard::REPAIRED);

        $this->expectException(ValidationException::class);
        app(JobBilling::class)->deliver($job, null, null);
    }

    /** ⭐ ফাঁক ৬৫ — গ্রাহকের আনা যন্ত্রাংশ: দাম নেই, বিলে ওঠে না, মজুদের পণ্য নয় */
    public function test_a_part_the_customer_brought_is_not_billed(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        \App\Modules\Service\Models\QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => \App\Modules\Service\Models\QuoteLine::PART,
            'product_id' => null, 'customer_supplied' => true, 'description' => 'Own screen', 'qty' => '1', 'unit_price' => '0', 'amount' => '0', 'line_no' => 3]);

        $lines = app(JobBilling::class)->linesFor($job->fresh());
        $this->assertCount(2, $lines, '⛔ গ্রাহকের আনা যন্ত্রাংশ বিলে উঠল (বা পণ্য নেই বলে বিল ভাঙল)।');
        $this->assertSame('1500.0000', app(JobBilling::class)->total($job->fresh()));
    }

    /** ⭐ ফাঁক ৫৫ — বিনা খরচের দিন পেরোলে দিনে ঠিক টাকা; সীমা থাকলে তার বেশি নয়; বন্ধে কিছুই নয় */
    public function test_an_uncollected_device_is_charged_for_storage_after_the_free_days(): void
    {
        $settings = app(SettingsService::class);
        $this->serviceProduct('SVC-STORE-T');
        $settings->set('service.storage_code', 'SVC-STORE-T');
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $job->forceFill(['stage_since' => now()->subDays(40)])->save();
        $billing = app(JobBilling::class);
        $before = $billing->total($job->fresh());

        $this->assertCount(2, $billing->linesFor($job->fresh()), '⛔ রাখার খরচ বন্ধ থাকলেও বিলে উঠল।');

        $settings->set('service.storage_fee_per_day', '20');
        $settings->set('service.storage_free_days', 30);
        $this->assertCount(2, $billing->linesFor($job->fresh()), '⛔ গ্রাহককে না জানিয়েই চালুর দিন পুরনো যন্ত্রে খরচ বসল।');

        // ⓘ জানানো হলো ৪০ দিন আগে, তখনকার দর ২০; পরে দর বাড়লেও এই কাজে ২০
        $job->forceFill(['storage_noticed_at' => now()->subDays(40), 'storage_rate' => '20'])->save();
        $settings->set('service.storage_fee_per_day', '50');
        $lines = $billing->linesFor($job->fresh());
        $this->assertCount(3, $lines);
        $this->assertSame('200.0000', $lines[2]['rate'], '⛔ ৪০ দিনে ৩০ দিন বিনা খরচে, বাকি ১০ দিন × ২০ = ২০০ হওয়ার কথা।');
        $this->assertSame(bcadd($before, '200', 4), $billing->total($job->fresh()), '⛔ মোটে রাখার খরচ যোগ হয়নি।');

        $settings->set('service.storage_fee_cap', '150');
        $this->assertSame('150.0000', $billing->linesFor($job->fresh())[2]['rate'], '⛔ সর্বোচ্চ সীমা মানা হয়নি।');

        $job->forceFill(['stage_since' => now()->subDays(10)])->save();
        $this->assertCount(2, $billing->linesFor($job->fresh()), '⛔ বিনা খরচের দিনের মধ্যেই খরচ ধরল।');
    }

    /** ⭐ ফাঁক ৫৫ — গ্রাহক আগে জানেন: স্লিপের শর্তে আর নিতে না আসার SMS-এ জমা খরচসহ */
    public function test_the_customer_is_told_about_the_storage_charge(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.storage_fee_per_day', '20');
        $settings->set('service.storage_free_days', 30);
        $notice = app(\App\Modules\Service\Services\StorageFee::class)->notice();
        $this->assertNotNull($notice);
        $this->assertStringContainsString('30', $notice);
        $this->assertStringContainsString('20', $notice);

        $settings->set('service.storage_fee_per_day', '0');
        $this->assertNull(app(\App\Modules\Service\Services\StorageFee::class)->notice(), '⛔ বন্ধ থাকলেও স্লিপে রাখার খরচের কথা লেখা।');
    }

    /** ⓘ sv22 — লাল হলে বিলের অবস্থা সাথে (মজুরি গোনার শর্ত: পাকা, বাকি নেই, ফেরত নেই, হাতে দেওয়া) */
    /**
     * ⓘ sv23: confirm()-এর দ্বিতীয় অঙ্ক কেবল বাকির সীমা দেখে, টাকা খাতায় বসায় না — "শোধ হওয়া" কাজের প্রণোদনা দেখতে
     *   বিলের পুরো বাকি একটা নগদ আদায়ে, সেই বিলেই বসানো (কাউন্টারের টাকা নেওয়ার মতো)।
     */
    private function payInFull(\App\Modules\Sales\Models\SalesInvoice $bill): void
    {
        $bill = $bill->fresh();
        $due = bcadd((string) $bill->dueAmount(), '0', 4);
        if (bccomp($due, '0', 4) <= 0) {
            return;
        }
        $collections = app(\App\Modules\Sales\Services\CollectionService::class);
        $collections->confirm($collections->createFrom(new \App\Modules\Sales\Services\CollectionInput(
            customerId: (int) $bill->customer_id, accountId: null, trxDate: now()->toDateString(), amount: $due, method: 'cash',
            lines: [['kind' => 'bill', 'id' => (int) $bill->id, 'amount' => $due]],
        )));
        $this->assertSame(0, bccomp((string) $bill->fresh()->dueAmount(), '0', 4), 'ⓘ আদায়ের পরেও বিলে বাকি');
    }

    private function billState(JobCard $job): string
    {
        $j = $job->fresh(['invoice']);
        $b = $j?->invoice;

        return $b === null ? 'no bill; job '.$j?->status : sprintf('job %s · bill %s total %s collected %s due %s returned %s · rows %d',
            $j->status, $b->status, $b->total, $b->collectedAmount(), $b->dueAmount(), $b->returnedAmount(),
            app(ServiceReports::class)->technicians(now()->subDays(29), now()->endOfDay()->addDay())->count());
    }

    private function job(string $kind, string $outcome): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(),
            'document_no' => 'JOB-T-'.uniqid(),
            'received_at' => now()->subDay(),
            'intake_kind' => $kind,
            'status' => JobCard::READY,
            'outcome' => $outcome,
            'customer_name' => 'Test',
            'customer_phone' => '01700000000',
            'device_type' => 'phone',
            'brand' => 'Test',
            'model' => 'T1',
            'problem' => 'screen',
            'diagnosis_fee' => '200',
            'stage_since' => now(),
        ]);

        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->part->id,
            'description' => 'Display', 'qty' => '1', 'unit_price' => '1000', 'amount' => '1000', 'line_no' => 1]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::LABOUR,
            'description' => 'Fitting', 'qty' => '1', 'unit_price' => '500', 'amount' => '500', 'line_no' => 2]);

        return $job->fresh();
    }

    private function serviceProduct(string $code): Product
    {
        $p = $this->part->replicate();
        $p->forceFill(['public_id' => null, 'code' => $code, 'barcode' => null, 'is_service' => true,
            'track_batch' => false, 'track_serial' => false, 'qc_required' => false])->save();

        return $p->fresh();
    }
}
