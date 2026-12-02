<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\IncentivePayout;
use App\Modules\SalesIntel\Models\IncentiveRule;
use App\Modules\SalesIntel\Models\TargetPlan;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\EntryService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * লক্ষ্য ও বাজেট, আর ইনসেনটিভ — নমুনা v3 পর্দা ১০–১১ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - মাসের সারি নমুনার হাতে মেলানো সংখ্যা দেয়: ৳1,16,659.20 এ পর্যন্ত → অর্জন 4.7%, মাস শেষে ৳36,16,435.20 (১ ডিসেম্বর)।
 * - কেবল অনুমোদিত এন্ট্রি গোনা হয়।
 * - অনুমোদিত সংস্করণে তালা: সারি বদলায় না; নতুন সংস্করণ আগের সারি নকল করে, আগেরটা যেমন ছিল তেমনই থাকে।
 * - যিনি পাঠালেন তিনি নিজে অনুমোদন দেন না; চাবি ছাড়া সিদ্ধান্ত নয়; প্রত্যাখ্যানে কারণ লাগে।
 * - ইনসেনটিভ: 2,280 পিস, প্রতি ১০০-তে ৳200 → 22 গুচ্ছ, ৳4,400; অপেক্ষার এন্ট্রি গোনা হয় না; আবার চালালে একই সারি;
 *   হিসাবের দিনের নিয়ম জমা থাকে — পরে নিয়ম বদলালেও পুরনো হিসাব বদলায় না।
 * - লক্ষ্যের % ধাপে: ১১০% অর্জনে ১০০%-এর ধাপের টাকা।
 * - চাবি ছাড়া কেউ নিয়ম লেখেন না, সংস্করণ বানান না।
 */
final class TheTargetsLockAndTheIncentivePaysOnlyApprovedSalesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $manager;

    private User $writer;

    private Distributor $distributor;

    private TeamMember $sr;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-01 18:00:00');

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->manager = $this->person(['sales_intel.view', 'sales_intel.target.manage', 'sales_intel.incentive.manage']);
        $this->writer = $this->person(['sales_intel.view', 'sales_intel.entry.create']);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $am = TeamMember::query()->create(['code' => 'T-041', 'name' => 'জাহিদ হাসান', 'position' => 'am', 'geo_unit_id' => $area->id]);
        $this->sr = TeamMember::query()->create(['code' => 'T-101', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr', 'reports_to_id' => $am->id, 'geo_unit_id' => $territory->id]);
        $this->product = Product::query()->firstOrFail();
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_month_row_gives_the_hand_checked_numbers_of_the_sample(): void
    {
        $plan = $this->approvedPlan();
        $this->valueEntry('primary', '116659.20', true);
        $this->valueEntry('secondary', '46500', true);
        $this->valueEntry('secondary', '999999', false);

        $rows = collect($this->actingAs($this->owner)->get(route('sales_intel.targets.index', ['year' => 2026, 'month' => 12]))->assertOk()->viewData('rows')->items())->keyBy('kind');

        $this->assertSame('116659.2000', $rows['lifting']['done']);
        $this->assertSame('4.6663', $rows['lifting']['percent']);
        $this->assertSame('3616435.2000', $rows['lifting']['pace'], '⛔ দিনের গতিতে মাস শেষে নমুনার ৳36,16,435.20 নয়');
        $this->assertSame('46500.0000', $rows['secondary']['done'], '⛔ অপেক্ষার এন্ট্রি গোনা হল');
        $this->assertSame('1441500.0000', $rows['secondary']['pace']);
        $this->assertSame(1, $plan->version);
    }

    public function test_an_approved_version_is_locked_and_a_new_one_copies_it_and_leaves_it_as_it_was(): void
    {
        $plan = $this->approvedPlan();

        $this->actingAs($this->manager)->put(route('sales_intel.targets.update', $plan), [
            'month' => 12, 'targets' => [['kind' => 'lifting', 'distributor_id' => $this->distributor->id, 'amount' => '1']],
        ])->assertSessionHasErrors('plan');
        $this->assertSame('2500000.0000', (string) $plan->targets()->where('kind', 'lifting')->value('amount'), '⛔ অনুমোদিত সংস্করণের সারি বদলে গেল');

        $this->actingAs($this->manager)->post(route('sales_intel.targets.versions.store'), ['year' => 2026])->assertRedirect();
        $v2 = TargetPlan::query()->where('year', 2026)->where('version', 2)->firstOrFail();
        $this->assertSame('draft', $v2->status);
        $this->assertSame($plan->id, $v2->supersedes_id);
        $this->assertSame(2, $v2->targets()->count(), 'নতুন সংস্করণে আগের সারি নকল হয়নি');

        $this->actingAs($this->manager)->put(route('sales_intel.targets.update', $v2), [
            'month' => 12, 'targets' => [['kind' => 'lifting', 'distributor_id' => $this->distributor->id, 'amount' => '3000000'], ['kind' => 'lifting', 'amount' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('3000000.0000', (string) $v2->targets()->value('amount'));
        $this->assertSame('2500000.0000', (string) $plan->fresh()->targets()->where('kind', 'lifting')->value('amount'), '⛔ নতুন সংস্করণ লিখতে আগেরটা বদলে গেল');

        // ⛔ খোলা সংস্করণ থাকতে আরেকটা নয়
        $this->actingAs($this->manager)->post(route('sales_intel.targets.versions.store'), ['year' => 2026])->assertSessionHasErrors('plan');
    }

    public function test_the_sender_does_not_approve_and_a_rejection_needs_a_reason(): void
    {
        $plan = $this->draftPlanWithLines();
        $this->actingAs($this->owner)->post(route('sales_intel.targets.submit', $plan))->assertRedirect();

        // ⛔ যিনি পাঠালেন (মালিক) নিজে নন
        $this->actingAs($this->owner)->post(route('sales_intel.targets.decide', $plan), ['outcome' => 'approved'])->assertSessionHasErrors('plan');
        // ⛔ চাবি ছাড়া নয়
        $this->actingAs($this->manager)->post(route('sales_intel.targets.decide', $plan), ['outcome' => 'approved'])->assertSessionHasErrors('plan');
        $this->assertSame('submitted', $plan->fresh()->status);

        $gm = $this->person(['sales_intel.view', 'sales_intel.target.approve']);
        $this->actingAs($gm)->post(route('sales_intel.targets.decide', $plan), ['outcome' => 'rejected'])->assertSessionHasErrors('decision_note');
        $this->actingAs($gm)->post(route('sales_intel.targets.decide', $plan), ['outcome' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $plan->fresh()->status);
    }

    public function test_the_incentive_pays_whole_groups_of_approved_sales_once_and_keeps_its_rule(): void
    {
        $rule = IncentiveRule::query()->create([
            'name' => 'বিস্কুট — প্রতি ১০০ পিসে ৳200', 'type' => 'per_pieces', 'base' => 'secondary', 'payees' => ['sr'],
            'product_id' => $this->product->id, 'group_size' => '100', 'rate' => '200', 'cap' => '10000',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'is_active' => true,
        ]);
        $this->productEntry(2280, true);
        $this->productEntry(5000, false);

        $this->actingAs($this->manager)->post(route('sales_intel.incentives.calculations.store'), ['month' => '2026-12'])->assertRedirect();
        $this->actingAs($this->manager)->post(route('sales_intel.incentives.calculations.store'), ['month' => '2026-12'])->assertRedirect();

        $this->assertSame(1, IncentivePayout::query()->count(), '⛔ আবার চালালে নতুন সারি জমল');
        $payout = IncentivePayout::query()->firstOrFail();
        $this->assertSame('sr', $payout->payee_type);
        $this->assertSame($this->sr->id, (int) $payout->payee_id);
        $this->assertSame(22, $payout->groups);
        $this->assertSame('4400.0000', (string) $payout->paid, '⛔ নমুনার ৳4,400 নয় (বা অপেক্ষার এন্ট্রি গোনা হল)');
        $this->assertFalse($payout->capped);

        // ⓘ নিয়ম বদলালেও জমা হিসাব নিজের দিনের নিয়ম রাখে
        $rule->forceFill(['rate' => '300'])->save();
        $this->assertSame('200.0000', (string) $payout->fresh()?->rule_snapshot['rate']);
        $this->assertSame('4400.0000', (string) $payout->fresh()?->paid);

        $this->actingAs($this->owner)->get(route('sales_intel.incentives.index', ['tab' => 'calc', 'month' => '2026-12']))->assertOk()->assertSee('রফিকুল ইসলাম');
    }

    public function test_target_steps_pay_the_highest_step_reached(): void
    {
        $this->approvedPlan();
        IncentiveRule::query()->create([
            'name' => 'লক্ষ্য পূরণ — ধাপে ধাপে', 'type' => 'target_steps', 'base' => 'secondary', 'payees' => ['sr', 'am'],
            'steps' => [['100', '5000'], ['120', '8000']], 'cap' => '8000', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'is_active' => true,
        ]);
        // ⓘ SR-এর লক্ষ্য ৳12,00,000 — ৳13,20,000 অনুমোদিত = ১১০%
        $this->valueEntry('secondary', '1320000', true);

        $this->actingAs($this->manager)->post(route('sales_intel.incentives.calculations.store'), ['month' => '2026-12'])->assertRedirect();

        $sr = IncentivePayout::query()->where('payee_type', 'sr')->firstOrFail();
        $this->assertSame('110.0000', (string) $sr->achieved_percent);
        $this->assertSame('5000.0000', (string) $sr->paid);
        // ⓘ AM — তাঁর অধীনের SR-দের লক্ষ্য আর বিক্রি মিলিয়ে, একই ১১০%
        $this->assertSame('5000.0000', (string) IncentivePayout::query()->where('payee_type', 'am')->firstOrFail()->paid);
    }

    public function test_without_the_key_nobody_writes_a_rule_or_a_version(): void
    {
        $this->actingAs($this->writer)->get(route('sales_intel.incentives.index'))->assertOk();
        $this->actingAs($this->writer)->post(route('sales_intel.incentives.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->writer)->post(route('sales_intel.targets.versions.store'), ['year' => 2026])->assertForbidden();
        $this->actingAs($this->writer)->post(route('sales_intel.incentives.calculations.store'), ['month' => '2026-12'])->assertForbidden();
        $this->assertSame(0, TargetPlan::query()->count());
    }

    public function test_the_incentive_and_budget_reports_carry_the_same_figures(): void
    {
        $plan = $this->approvedPlan();
        $area = GeoUnit::query()->where('code', 'MIR')->firstOrFail();
        $plan->budgets()->create(['month' => 12, 'geo_unit_id' => $area->id, 'product_id' => $this->product->id, 'qty' => '5000', 'amount' => '100000']);
        $plan->budgets()->create(['month' => 12, 'geo_unit_id' => $area->id, 'product_id' => null, 'amount' => '200000']);
        IncentiveRule::query()->create([
            'name' => 'বিস্কুট — প্রতি ১০০ পিসে ৳200', 'type' => 'per_pieces', 'base' => 'secondary', 'payees' => ['sr'],
            'product_id' => $this->product->id, 'group_size' => '100', 'rate' => '200', 'cap' => '10000',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'is_active' => true,
        ]);
        $this->productEntry(2280, true);   // 2,280 × ৳20 = ৳45,600
        $this->productEntry(5000, false);  // ⛔ অপেক্ষায় — কোথাও গোনা নয়
        $this->actingAs($this->manager)->post(route('sales_intel.incentives.calculations.store'), ['month' => '2026-12'])->assertRedirect();

        $reports = app(\App\Core\Engines\Report\ReportEngine::class);
        $f = ['from' => '2026-12-01', 'to' => '2026-12-31'];

        $incentive = $reports->run('sales_intel.incentive', $f, 1, 1000)->rows;
        $this->assertCount(1, $incentive);
        $row = (array) $incentive[0];
        $this->assertSame('SR', (string) $row['payee_name']);
        $this->assertSame(0, bccomp((string) $row['base_qty'], '2280', 4));
        $this->assertSame(0, bccomp((string) $row['paid'], '4400', 4), '⛔ রিপোর্টের ইনসেনটিভ হিসাবের ৳4,400 নয়');

        $budget = collect($reports->run('sales_intel.budget', $f, 1, 1000)->rows)->map(fn ($r) => (array) $r);
        $this->assertCount(2, $budget);
        $one = $budget->first(fn (array $r) => bccomp((string) $r['budget_amount'], '100000', 4) === 0);
        $all = $budget->first(fn (array $r) => bccomp((string) $r['budget_amount'], '200000', 4) === 0);
        $this->assertNotNull($one);
        $this->assertNotNull($all);
        $this->assertSame('2026-12', (string) $one['month']);
        $this->assertSame(0, bccomp((string) $one['achieved'], '45600', 4), '⛔ পণ্যের বাজেটের অর্জন অনুমোদিত বিক্রির টাকা নয়');
        $this->assertSame('45.6', (string) $one['achieved_percent']);
        $this->assertSame(0, bccomp((string) $all['achieved'], '45600', 4), '⛔ সব পণ্যের বাজেটে এন্ট্রির নিট নয়');
        $this->assertSame('22.8', (string) $all['achieved_percent']);

        // ⓘ খসড়া সংস্করণের বাজেট রিপোর্টে নয় — কেবল সবচেয়ে নতুন অনুমোদিত
        $this->actingAs($this->manager)->post(route('sales_intel.targets.versions.store'), ['year' => 2026])->assertSessionHasNoErrors();
        $this->assertCount(2, $reports->run('sales_intel.budget', $f, 1, 1000)->rows, '⛔ খসড়া সংস্করণের বাজেট রিপোর্টে এল');

        foreach (['incentive', 'budget'] as $slug) {
            $this->actingAs($this->owner)->get(route('sales_intel.report.show', ['slug' => $slug, 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk();
        }
    }

    public function test_a_report_reader_opens_the_entry_behind_a_figure_but_cannot_write_it(): void
    {
        $this->productEntry(2280, true);
        $entry = \App\Modules\SalesIntel\Models\Entry::query()->where('kind', 'secondary')->latest('id')->firstOrFail();
        $reader = $this->person(['sales_intel.view', 'sales_intel.report']);

        // ⛔ আগে রিপোর্টের অঙ্ক লেখার পাতা খুলত — পাঠক ৪০৩ পেতেন
        $this->actingAs($reader)->get(route('sales_intel.entries.edit', $entry))->assertForbidden();
        $this->actingAs($reader)->get(route('sales_intel.entries.show', $entry))->assertOk()
            ->assertSee('রহমান ট্রেডার্স')->assertSee('45,600.00')->assertDontSee(route('sales_intel.entries.edit', $entry), false);

        $ims = (array) app(\App\Core\Engines\Report\ReportEngine::class)->run('sales_intel.daily_ims', ['from' => '2026-12-01', 'to' => '2026-12-31'], 1, 1000)->rows[0];
        $this->assertSame((int) $entry->id, (int) $ims['entry_id']);
    }

    /**
     * ⭐ সারাংশের প্রতিটা অঙ্ক তার উৎস খোলে, আর খোলা তালিকার মোট ঠিক সেই অঙ্ক — ছয় সারাংশ × পাঁচ ধরন (abos-20-এর চাওয়া, ২ ডিসেম্বর ২০২৬)।
     * ⓘ দুই ডিস্ট্রিবিউটর দুই এলাকায়, দুই মাস, আদায়ের একটা ব্যাংকে মেলেনি, একটা এন্ট্রি অপেক্ষায় — ছাঁকনি ঢিলা হলে মোট মিলত না।
     */
    public function test_every_summary_figure_opens_the_entries_that_add_up_to_it(): void
    {
        $service = app(EntryService::class);
        $region = GeoUnit::query()->where('code', 'DHK-N')->firstOrFail();
        $uttara = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'UTT', 'name_bn' => 'উত্তরা']);
        $sector = GeoUnit::query()->create(['parent_id' => $uttara->id, 'level' => 'territory', 'code' => 'UTT-7', 'name_bn' => 'সেক্টর ৭']);
        $other = Distributor::query()->create(['code' => 'D-0301', 'name' => 'করিম এন্টারপ্রাইজ', 'territory_id' => $sector->id]);

        $entry = function (Distributor $d, string $kind, string $gross, string $date, bool $approve = true) use ($service) {
            // ⓘ ডেলিভারি আর ফেরত এই কোম্পানিতে পণ্য ধরে (সেটিংস) — এক সারি, ১ পিস × টাকা
            $byProduct = in_array($kind, ['delivery', 'return'], true);
            $line = ['product_id' => $this->product->id, 'qty' => '1', 'rate' => $gross] + ($kind === 'delivery' ? ['qty_reached' => '1'] : ['reason' => 'damaged']);
            $e = $service->submit($service->save(['kind' => $kind, 'mode' => $byProduct ? 'product' : 'value', 'entry_date' => $date, 'distributor_id' => $d->id,
                'sr_member_id' => $kind === 'secondary' ? $this->sr->id : null, 'source' => 'sr'] + ($byProduct ? ['lines' => [$line]] : ['gross' => $gross])
                + ($kind === 'collection' ? ['method' => 'bank'] : []), $this->writer), $this->writer);
            if ($approve) {
                $service->decide($e, $this->owner, 'approved');
            }

            return $e;
        };
        $entry($this->distributor, 'primary', '116659.20', '2026-12-01');
        $entry($this->distributor, 'primary', '1000', '2026-11-20');
        $entry($this->distributor, 'secondary', '46500', '2026-12-01');
        $entry($this->distributor, 'secondary', '999', '2026-12-01', false);
        $entry($this->distributor, 'delivery', '30000', '2026-12-01');
        $entry($this->distributor, 'return', '1200', '2026-12-01');
        $service->match($entry($this->distributor, 'collection', '40000', '2026-12-01')->fresh(), $this->owner, true);
        $entry($this->distributor, 'collection', '5000', '2026-12-01');   // ⓘ ব্যাংকে মেলেনি — কোথাও গোনা নয়
        $entry($other, 'primary', '70000', '2026-12-01');

        $engine = app(\App\Core\Engines\Report\ReportEngine::class);
        $f = ['from' => '2026-11-01', 'to' => '2026-12-31'];
        $checked = 0;
        $nonZero = 0;

        foreach (['sales_intel.distributor_summary', 'sales_intel.sr_daily', 'sales_intel.by_area', 'sales_intel.by_region', 'sales_intel.by_division', 'sales_intel.by_month'] as $key) {
            $report = $engine->get($key);
            foreach ($engine->run($key, $f, 1, 1000)->rows as $row) {
                $row = (array) $row;
                foreach ($report->columns as $column) {
                    if (! str_ends_with($column->key, '_total')) {
                        continue;
                    }
                    $href = $column->drillHref($row, $f);
                    $this->assertNotNull($href, "⛔ {$key}.{$column->key}: অঙ্কে চাপলে কিছু খোলে না");
                    $this->assertStringContainsString('/reports/entries', (string) $href);
                    parse_str((string) parse_url((string) $href, PHP_URL_QUERY), $asked);
                    $listed = Money::sumOf($engine->run('sales_intel.entries', $asked, 1, 1000)->rows, fn ($r) => (string) ((array) $r)['amount']);
                    $this->assertSame(0, bccomp($listed, (string) $row[$column->key], 4),
                        "⛔ {$key}.{$column->key}: ঘরে ".$row[$column->key].", খোলা তালিকার মোট {$listed}");
                    $checked++;
                    $nonZero += bccomp((string) $row[$column->key], '0', 4) !== 0 ? 1 : 0;
                }
            }
        }

        $this->assertGreaterThan(30, $checked);
        $this->assertGreaterThan(10, $nonZero, 'সব ঘর শূন্য — পরীক্ষাটা কিছুই প্রমাণ করল না');

        // ⓘ শুরুর বকেয়া — ডিস্ট্রিবিউটরের নিজের পাতা, দেখার চাবিতেই খোলে
        $row = (array) collect($engine->run('sales_intel.distributor_summary', $f, 1, 1000)->rows)->first(fn ($r) => ((array) $r)['distributor_code'] === 'D-0217');
        $opening = collect($engine->get('sales_intel.distributor_summary')->columns)->firstWhere('key', 'opening_due');
        $reader = $this->person(['sales_intel.view', 'sales_intel.report']);
        $this->actingAs($reader)->get((string) $opening->drillHref($row, $f))->assertOk()->assertSee('রহমান ট্রেডার্স');
        $this->actingAs($reader)->get(route('sales_intel.report.show', ['slug' => 'entries', 'si_kind' => 'primary', 'si_distributor_id' => $this->distributor->id] + $f))
            ->assertOk()->assertViewHas('result', fn ($result) => collect($result->rows)->pluck('distributor_name')->unique()->values()->all() === ['রহমান ট্রেডার্স']);
    }

    private function approvedPlan(): TargetPlan
    {
        $plan = $this->draftPlanWithLines();
        $plan->forceFill(['status' => 'approved', 'decided_by' => $this->owner->id, 'decided_at' => now()])->save();

        return $plan;
    }

    private function draftPlanWithLines(): TargetPlan
    {
        $plan = new TargetPlan(['year' => 2026, 'version' => 1]);
        $plan->forceFill(['status' => 'draft', 'created_by' => $this->manager->id, 'updated_by' => $this->manager->id])->save();
        $plan->targets()->create(['month' => 12, 'kind' => 'lifting', 'distributor_id' => $this->distributor->id, 'amount' => '2500000']);
        $plan->targets()->create(['month' => 12, 'kind' => 'secondary', 'sr_member_id' => $this->sr->id, 'amount' => '1200000']);

        return $plan;
    }

    private function valueEntry(string $kind, string $gross, bool $approve): void
    {
        $service = app(EntryService::class);
        $e = $service->submit($service->save(['kind' => $kind, 'mode' => 'value', 'entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id,
            'sr_member_id' => $kind === 'secondary' ? $this->sr->id : null, 'source' => 'sr', 'gross' => $gross], $this->writer), $this->writer);
        if ($approve) {
            $service->decide($e, $this->owner, 'approved');
        }
    }

    private function productEntry(int $qty, bool $approve): void
    {
        $service = app(EntryService::class);
        $e = $service->submit($service->save(['kind' => 'secondary', 'mode' => 'product', 'entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id,
            'sr_member_id' => $this->sr->id, 'source' => 'sr', 'lines' => [['product_id' => $this->product->id, 'qty' => (string) $qty, 'rate' => '20']]], $this->writer), $this->writer);
        if ($approve) {
            $service->decide($e, $this->owner, 'approved');
        }
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh() ?? $user;
    }
}
