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
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobParts;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৩: গ্রাহক "হ্যাঁ" বললে কোটেশনের যন্ত্রাংশ শাখার গুদামে ধরা।
 *
 * ⓘ যা ধরে: মাল থাকলে ধরা হয় আর কাজ মেরামতে যায়; কম থাকলে যতটা আছে ততটা ধরা আর কাজ "যন্ত্রাংশের অপেক্ষা"-য়,
 *   ঘাটতি লেখা থাকে; বাতিলে ধরা ছাড়ে; সেটিং বন্ধে কিছুই ধরা হয় না।
 */
final class TheApprovedPartsAreKeptAsideTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Warehouse $warehouse;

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
        $settings->set('service.quote_signature', false);


        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('is_service', false)->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    public function test_parts_in_stock_are_kept_aside_and_the_repair_starts(): void
    {
        $this->stock('5');
        $before = app(StockService::class)->availableQty($this->product, $this->warehouse);
        $job = $this->quoted('2');

        $job = app(JobWorkflow::class)->consent($job, true, 'phone', null);

        $this->assertSame(JobCard::IN_REPAIR, $job->status);
        $this->assertSame([(int) $this->product->id => '2.0000'], $this->held($job));
        $this->assertSame(0, bccomp(bcsub($before, '2', 4), app(StockService::class)->availableQty($this->product, $this->warehouse), 4),
            '⛔ ধরা মাল কাউন্টারে বিক্রয়যোগ্য থেকে বাদ যায়নি।');
    }

    public function test_a_short_part_sends_the_job_to_wait_for_parts(): void
    {
        $have = app(StockService::class)->availableQty($this->product, $this->warehouse);
        $want = bcadd($have, '3', 4);
        $job = $this->quoted($want);
        $desk = $this->desk();

        $job = app(JobWorkflow::class)->consent($job, true, 'phone', null);

        $this->assertSame(JobCard::AWAITING_PARTS, $job->status, '⛔ মাল কম, অথচ কাজ মেরামতে গেল।');
        $this->assertStringContainsString(__('service::message.parts_short', ['list' => '']), (string) $job->events()->latest('id')->value('note'));
        // ⭐ ফাঁক ২২ — ঘাটতির খবর ডেস্কে (মালিক সব চাবির মালিক)
        $this->assertTrue(\App\Models\Notification::query()->where('type', 'service.parts_short')
            ->where('user_id', $desk->id)->exists(), '⛔ মাল কম, অথচ কাউকে জানানো হয়নি।');
        if (bccomp($have, '0', 4) > 0) {
            $this->assertSame(0, bccomp($have, $this->held($job)[(int) $this->product->id] ?? '0', 4), 'যতটা আছে ততটা ধরা হয়নি।');
        }
    }

    public function test_cancelling_lets_the_parts_go(): void
    {
        $this->stock('5');
        $job = app(JobWorkflow::class)->consent($this->quoted('1'), true, 'phone', null);
        $this->assertNotSame([], $this->held($job));

        // ⓘ মেরামত চলার পরে বাতিলের পথ নেই (JobWorkflow::NEXT) — সারাই ছাড়াই প্রস্তুত হলে মাল ছাড়ে (ম্যাক ts19)
        app(JobWorkflow::class)->move($job, JobCard::READY, 'customer left', JobCard::UNREPAIRABLE);

        $this->assertSame([], $this->held($job), '⛔ বাতিলের পরেও মাল ধরা রয়ে গেল।');
    }

    /** ⭐ ফাঁক ৩৬ — কোটেশনের চেয়ে কম লাগলে বাকিটা মজুদে ফেরে */
    public function test_what_was_not_used_goes_back_to_stock(): void
    {
        $this->stock('5');
        $job = app(JobWorkflow::class)->consent($this->quoted('2'), true, 'phone', null);
        $available = app(StockService::class)->availableQty($this->product, $this->warehouse);
        $line = $job->lines()->firstOrFail();

        app(\App\Modules\Service\Services\JobBilling::class)->recordUse($job, [$line->id => '1']);

        $this->assertSame([(int) $this->product->id => '1.0000'], $this->held($job), '⛔ না-লাগা যন্ত্রাংশ এখনো ধরা।');
        $this->assertSame(0, bccomp(bcadd($available, '1', 4), app(StockService::class)->availableQty($this->product, $this->warehouse), 4));
    }

    /** ⛔ abos-64 — একই সংখ্যা আবার সংরক্ষণে মজুদের খাতায় নতুন সারি নয় */
    public function test_saving_the_same_use_writes_no_stock_rows(): void
    {
        $this->stock('5');
        $job = app(JobWorkflow::class)->consent($this->quoted('2'), true, 'phone', null);
        $line = $job->lines()->firstOrFail();
        $rows = \App\Modules\Inventory\Models\StockMovement::query()->withoutGlobalScopes()->count();

        app(\App\Modules\Service\Services\JobBilling::class)->recordUse($job, [$line->id => '2']);

        $this->assertSame($rows, \App\Modules\Inventory\Models\StockMovement::query()->withoutGlobalScopes()->count(), '⛔ অকারণ ছাড়া-ধরার সারি।');
        $this->assertSame([(int) $this->product->id => '2.0000'], $this->held($job));
    }

    /** ⛔ abos-64 — ঘাটতির কাজে সংরক্ষণে আবার ধরা নয়, ঘাটতির খবর আবার নয় */
    public function test_a_short_job_saved_again_rings_nothing_new(): void
    {
        $have = app(StockService::class)->availableQty($this->product, $this->warehouse);
        $job = app(JobWorkflow::class)->consent($this->quoted(bcadd($have, '3', 4)), true, 'phone', null);
        $job->forceFill(['status' => JobCard::IN_REPAIR])->save();
        $notes = \App\Models\Notification::query()->where('type', 'service.parts_short')->count();
        $rows = \App\Modules\Inventory\Models\StockMovement::query()->withoutGlobalScopes()->count();
        $line = $job->lines()->firstOrFail();

        app(\App\Modules\Service\Services\JobBilling::class)->recordUse($job, [$line->id => (string) $line->qty]);

        $this->assertSame($notes, \App\Models\Notification::query()->where('type', 'service.parts_short')->count());
        $this->assertSame($rows, \App\Modules\Inventory\Models\StockMovement::query()->withoutGlobalScopes()->count());
    }

    /** ⭐ ফাঁক ৫৮ — ৯০ দিনে লাগা বনাম মজুদ, রিপোর্টের পাতায় */
    public function test_the_report_shows_how_long_the_stock_lasts(): void
    {
        $this->stock('5');
        $job = $this->quoted('13');
        $job->forceFill(['status' => JobCard::DELIVERED, 'delivered_at' => now()->subDays(3)])->save();

        $rows = app(\App\Modules\Service\Services\ServiceReports::class)->partsDemand();
        $row = $rows->firstWhere('product_id', (int) $this->product->id);
        $this->assertNotNull($row, '⛔ লাগা যন্ত্রাংশ রিপোর্টে নেই।');
        $this->assertSame(0, bccomp('13', $row['used'], 4));
        $this->assertNotNull($row['weeks']);
        $this->get(route('service.report.index'))->assertOk()->assertSee('data-parts-demand', false);

        // ⭐ ফাঁক ১২৭ — আনার প্রস্তাব: ১২ সপ্তাহের লাগা − হাতে, ওপরের পূর্ণ সংখ্যায়
        app(\App\Core\Services\SettingsService::class)->set('service.reorder_cover_weeks', 12);
        $row = app(\App\Modules\Service\Services\ServiceReports::class)->partsDemand()->firstWhere('product_id', (int) $this->product->id);
        $expected = max(0, (int) ceil(13 * 84 / 90 - (float) $row['available']));
        $this->assertSame((string) $expected, $row['suggest']);
        $this->get(route('service.report.index'))->assertOk()->assertSee('data-reorder', false);
        $this->post(route('service.report.reorder'), ['product_ids' => [999999]])->assertSessionHasErrors('product_ids');
    }

    /** ⛔ abos-64 — মজুদ পড়া দেখা-শাখার গুদাম থেকে; "সব শাখা"-তে সব */
    public function test_the_stock_follows_the_viewed_branch(): void
    {
        $here = (int) ($this->warehouse->branch_id ?? CompanyContext::branchId());
        $away = \App\Models\Branch::query()->create(['company_id' => CompanyContext::id(), 'code' => 'SV-STK', 'name_en' => 'Stock away', 'is_active' => true]);
        $far = Warehouse::query()->create(['company_id' => CompanyContext::id(), 'branch_id' => $away->id, 'code' => 'W-AWAY', 'name_en' => 'Away store', 'is_active' => true]);
        app(StockService::class)->move(product: $this->product, warehouse: $far, sourceType: StockService::ADJUSTMENT, sourceId: (int) $this->product->id, floor: '100');
        $job = $this->quoted('1');
        $job->forceFill(['status' => JobCard::DELIVERED, 'delivered_at' => now()->subDay()])->save();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $owner->forceFill(['view_all_branches' => false, 'current_branch_id' => $here])->save();
        $this->actingAs($owner->fresh());
        app(\App\Core\Services\DataScope::class)->forget();
        $one = app(\App\Modules\Service\Services\ServiceReports::class)->partsDemand()->firstWhere('product_id', (int) $this->product->id);

        $owner->forceFill(['view_all_branches' => true])->save();
        $this->actingAs($owner->fresh());
        app(\App\Core\Services\DataScope::class)->forget();
        $all = app(\App\Modules\Service\Services\ServiceReports::class)->partsDemand()->firstWhere('product_id', (int) $this->product->id);

        $this->assertNotNull($one);
        // ⓘ "সব শাখা"-তে ডেমোর অন্য শাখার মজুদও থাকে (sv22) — তাই অন্তত দূরের ১০০ বেশি; শাখার রিপোর্টে দূরেরটা নেই
        $this->assertGreaterThanOrEqual(0, bccomp(bcsub($all['available'], $one['available'], 4), '100', 4), '⛔ শাখার রিপোর্টে অন্য শাখার মজুদ ঢুকেছে।');
    }

    public function test_nothing_is_kept_aside_when_the_setting_is_off(): void
    {
        app(SettingsService::class)->set('service.parts.reserve', false);
        $this->stock('5');

        $job = app(JobWorkflow::class)->consent($this->quoted('1'), true, 'phone', null);

        $this->assertSame(JobCard::IN_REPAIR, $job->status);
        $this->assertSame([], $this->held($job));
    }

    /** ⭐ ফাঁক ৮৩ — ঘাটতির বিশেষ অর্ডার = ক্রয়-চাহিদা (কেবল ঘাটতিটুকু, একবারই); মাল এলে কাজ নিজে মেরামতে আর গ্রাহককে SMS */
    public function test_a_special_order_buys_the_missing_part_and_the_job_moves_when_it_comes(): void
    {
        $have = app(StockService::class)->availableQty($this->product, $this->warehouse);
        $job = app(JobWorkflow::class)->consent($this->quoted(bcadd($have, '2', 4)), true, 'phone', null);
        $this->assertSame(JobCard::AWAITING_PARTS, $job->status);

        $this->post(route('service.job.special_order', ['job' => $job->id]), ['note' => 'urgent'])->assertSessionHasNoErrors()->assertRedirect();
        $job = $job->fresh();
        $pr = \App\Modules\Purchase\Models\PurchaseRequisition::query()->with('lines')->findOrFail($job->special_order_id);
        $this->assertCount(1, $pr->lines);
        $this->assertSame(0, bccomp('2', (string) $pr->lines[0]->qty, 4), '⛔ চাহিদায় ঘাটতির বেশি বা কম।');

        $this->post(route('service.job.special_order', ['job' => $job->id]))->assertSessionHasErrors('special_order');

        $this->assertSame(0, app(JobParts::class)->arrived(), '⛔ মাল আসার আগেই কাজ চালু হলো।');
        $this->stock('2');
        $this->assertSame(1, app(JobParts::class)->arrived());
        $job = $job->fresh();
        $this->assertSame(JobCard::IN_REPAIR, $job->status);
        $this->assertNotNull($job->special_order_arrived_at);
        $this->assertSame(0, app(JobParts::class)->arrived(), '⛔ একই কাজ দুবার চালু হলো।');
    }

    /** ⭐ ফাঁক ৮১ — চাওয়া অগ্রিম জমা না থাকলে "হ্যাঁ"-র পরেও কাজ আটকে (কারণসহ); সেটিং বন্ধে কিছুই নয় */
    public function test_a_deposit_not_yet_paid_holds_the_job_after_the_yes(): void
    {
        $this->stock('5');
        $job = app(JobWorkflow::class)->consent($this->quoted('1'), true, 'phone', null);
        $this->assertNull($job->hold_reason, '⛔ সেটিং বন্ধ, অথচ কাজ আটকে গেল।');

        app(SettingsService::class)->set('service.deposit_percent', 30);
        $walkIn = $this->quoted('1');
        $this->assertSame('0.0000', JobWorkflow::deposit($walkIn)['need'], '⛔ হাঁটা-গ্রাহকেও অগ্রিম চাওয়া হলো (নেওয়ার পথ নেই)।');
        $customer = \App\Modules\Customer\Models\Customer::query()->get()->first(fn ($c) => bccomp((string) $c->outstanding(), '0', 4) >= 0);
        $job = $this->quoted('1');
        $job->forceFill(['customer_id' => $customer->id])->save();
        $job = $job->fresh();
        $this->assertSame('450.0000', JobWorkflow::deposit($job)['need']);
        $job = app(JobWorkflow::class)->consent($job, true, 'phone', null);
        $this->assertSame(JobCard::IN_REPAIR, $job->status);
        $this->assertNotNull($job->hold_since);
        $this->assertStringContainsString('450', (string) $job->hold_reason, '⛔ অগ্রিম ছাড়াই কাজ চালু থাকল।');
        try {
            app(JobWorkflow::class)->move($job->fresh(), JobCard::QC);
            $this->fail('⛔ অগ্রিম ছাড়াই ধাপ বদলে আটকানো খুলে গেল।');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('to', $e->errors());
        }
    }

    private function stock(string $qty): void
    {
        app(StockService::class)->move(product: $this->product, warehouse: $this->warehouse, sourceType: StockService::ADJUSTMENT,
            sourceId: (int) $this->product->id, floor: $qty);
    }

    /** @return array<int, string> */
    private function held(JobCard $job): array
    {
        return array_map(fn (string $q): string => bcadd($q, '0', 4), app(JobParts::class)->held($job));
    }

    /** ⓘ খবর পাওয়ার ডেস্কের মানুষ — নিজের কাজের খবর নিজে পান না (NotificationService), তাই মালিক নয়, আলাদা জন (sv22) */
    private function desk(): User
    {
        $desk = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $desk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        foreach (['service.view', 'service.job.view', 'service.job.assign'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $desk->givePermissionTo(['service.view', 'service.job.view', 'service.job.assign']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $desk;
    }

    private function quoted(string $qty): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => $this->warehouse->branch_id ?? CompanyContext::branchId(), 'document_no' => 'JOB-P-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::AWAITING_CONSENT, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'quote_version' => 1, 'quote_total' => '1500', 'diagnosis' => 'Broken screen',
        ]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->product->id, 'description' => 'Display',
            'qty' => $qty, 'unit_price' => '1500', 'amount' => '1500', 'line_no' => 1]);

        return $job->fresh();
    }
}
