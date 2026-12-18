<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobStep;
use App\Modules\Service\Models\JobSublet;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\ServiceInsights;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৭১–১৭৩ — কাজের ধাপ ([[JobSteps]]), ধাপের ছাঁচ, বাইরের মেরামতকারীর রিপোর্ট ([[ServiceInsights::sublets()]])।
 *
 * ⓘ যা ধরে: ধাপ যোগ আর টিক, একই নাম দুবার নয়; খোলা ধাপে "মেরামত হয়েছে" নয়; ছাঁচ থেকে কেবল নতুনগুলো;
 *   অন্য জবের ধাপ এই জবের ঠিকানায় টিক হয় না; মেরামতকারী নাম বড়-ছোট হাতের অক্ষর মিলিয়ে এক সারিতে, খরচ আর দেরি ঠিক।
 */
final class AJobFollowsItsWorkStepsTest extends TestCase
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

    private function job(string $status = JobCard::IN_REPAIR): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-ST-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000171',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'S1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    public function test_steps_are_added_ticked_and_hold_back_a_repaired_job(): void
    {
        $job = $this->job();
        $this->post(route('service.job.step', ['job' => $job->id]), ['title' => 'Replace screen'])->assertSessionHasNoErrors();
        $this->post(route('service.job.step', ['job' => $job->id]), ['title' => 'replace SCREEN'])->assertSessionHasErrors('title');
        $step = JobStep::query()->where('job_card_id', $job->id)->firstOrFail();
        $this->assertNull($step->done_at);

        try {
            app(JobWorkflow::class)->move($job, JobCard::READY);
            $this->fail('⛔ খোলা ধাপ রেখে কাজ "মেরামত হয়েছে" হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('to', $e->errors());
        }

        $this->post(route('service.job.step.toggle', ['job' => $job->id, 'step' => $step->id]))->assertSessionHasNoErrors();
        $this->assertNotNull($step->fresh()->done_at);
        $this->assertSame(0, \App\Modules\Service\Services\JobSteps::openCount((int) $job->id));

        $other = $this->job();
        $this->post(route('service.job.step.toggle', ['job' => $other->id, 'step' => $step->id]))->assertNotFound();

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('Replace screen');
    }

    public function test_the_template_adds_only_the_steps_not_there_yet(): void
    {
        app(SettingsService::class)->set('service.steps.phone', "Open the back\nReplace screen\nOpen the back\nSeal and test");
        $job = $this->job();
        $this->post(route('service.job.step', ['job' => $job->id]), ['title' => 'Replace screen'])->assertSessionHasNoErrors();
        $this->post(route('service.job.step.template', ['job' => $job->id]))->assertSessionHasNoErrors();

        $this->assertSame(['Replace screen', 'Open the back', 'Seal and test'],
            JobStep::query()->where('job_card_id', $job->id)->orderBy('position')->pluck('title')->all());

        $ready = $this->job(JobCard::READY);
        $this->post(route('service.job.step', ['job' => $ready->id]), ['title' => 'Late step'])->assertSessionHasErrors('title');
    }

    public function test_outside_repairers_are_measured_by_name(): void
    {
        $job = $this->job();
        $rows = [
            ['ABC Board Lab', '1000', now()->subDays(10), now()->subDays(6), now()->subDays(4)],   // late: back after the promised day
            ['abc board lab', '500', now()->subDays(5), now()->addDays(2), null],                  // still out, not late
            ['Xyz Repair', '300', now()->subDays(8), now()->subDays(3), null],                    // still out and late
        ];
        foreach ($rows as [$name, $cost, $sent, $expected, $back]) {
            JobSublet::query()->create(['job_card_id' => $job->id, 'vendor_name' => $name, 'work' => 'board', 'cost' => $cost,
                'expected_on' => $expected->toDateString(), 'sent_at' => $sent, 'returned_at' => $back]);
        }

        $report = app(ServiceInsights::class)->sublets(now()->subDays(30), now())->keyBy(fn ($r) => mb_strtolower($r['vendor']));
        $this->assertSame(2, $report['abc board lab']['sent'], '⛔ একই মেরামতকারী দুই সারিতে।');
        $this->assertSame(0, bccomp('1500', $report['abc board lab']['cost'], 4));
        $this->assertSame(1, $report['abc board lab']['late']);
        $this->assertSame(1, $report['abc board lab']['out']);
        $this->assertSame(1, $report['xyz repair']['late']);

        $this->get(route('service.report.insights'))->assertOk()->assertSee('Xyz Repair');
    }


    /** ⭐ ফাঁক ১৭৪ — আগে এসেছেন এমন গ্রাহক ফোন ধরে চেনা যায়; শীর্ষে বেশি কাজের গ্রাহক */
    public function test_returning_customers_are_counted(): void
    {
        $make = fn (string $phone, $when) => JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-RC-'.uniqid(), 'received_at' => $when,
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'C '.$phone, 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'R1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => $when,
        ]);
        $make('01700000174', now()->subDays(90));
        $make('01700000174', now()->subDays(3));
        $make('01700000174', now()->subDays(2));
        $make('01700000175', now()->subDays(1));
        // ⓘ abos-64: আগে "01712-880044", এখন "01712880044" — একই গ্রাহক
        $make('01712-880044', now()->subDays(60));
        $make('01712880044', now()->subDays(1));

        $r = app(ServiceInsights::class)->customers(now()->subDays(10), now());
        $this->assertSame(3, $r['customers']);
        $this->assertSame(2, $r['returning'], '⛔ ৯০ দিন আগের কাজ, বা ড্যাশ দেওয়া পুরনো নম্বর দেখে ফিরে আসা গ্রাহক চেনা গেল না।');
        $this->assertSame('01700000174', $r['top']->first()['phone']);
        $this->assertSame(2, $r['top']->first()['jobs']);
    }

    /** ⭐ ফাঁক ১৭৫, ১৭৬ — লোনারের দিন আর বুকিং থেকে কাজের হার */
    public function test_loaners_and_bookings_are_measured(): void
    {
        $job = $this->job();
        $loaner = \App\Modules\Service\Models\Loaner::query()->create(['branch_id' => CompanyContext::branchId(), 'name' => 'Loaner 175',
            'imei' => '356000000000175', 'status' => \App\Modules\Service\Models\Loaner::AVAILABLE, 'deposit_amount' => '0']);
        \App\Modules\Service\Models\LoanerIssue::query()->create(['loaner_id' => $loaner->id, 'job_card_id' => $job->id,
            'issued_at' => now()->subDays(6), 'returned_at' => now()->subDays(2), 'deposit_amount' => '0', 'damaged' => true]);

        $row = app(ServiceInsights::class)->loaners(now()->subDays(10), now())->firstWhere('name', 'Loaner 175');
        $this->assertSame(1, $row['issues']);
        $this->assertEqualsWithDelta(4.0, $row['days_out'], 0.1);
        $this->assertSame(1, $row['damaged']);
        $this->assertNull($row['out_days']);

        $before = app(ServiceInsights::class)->bookings(now()->subDays(10), now())['rows']->firstWhere('channel', 'all');
        foreach ([[false, \App\Modules\Service\Models\Booking::ACCEPTED, $job->id, null], [false, \App\Modules\Service\Models\Booking::DECLINED, null, 'Too far'],
            [true, \App\Modules\Service\Models\Booking::NEW, null, null]] as [$walkIn, $state, $jobId, $reason]) {
            \App\Modules\Service\Models\Booking::query()->create(['branch_id' => CompanyContext::branchId(), 'name' => 'B', 'phone' => '01700000176',
                'device_type' => 'phone', 'brand' => 'Test', 'model' => 'B1', 'problem' => 'x', 'preferred_on' => now()->addDay()->toDateString(),
                'preferred_slot' => 'morning', 'state' => $state, 'job_card_id' => $jobId, 'decline_reason' => $reason, 'walk_in' => $walkIn]);
        }
        $after = app(ServiceInsights::class)->bookings(now()->subDays(10), now());
        $all = $after['rows']->firstWhere('channel', 'all');
        $this->assertSame(($before['total'] ?? 0) + 3, $all['total']);
        $this->assertSame(($before['jobs'] ?? 0) + 1, $all['jobs']);
        $this->assertSame('Too far', $after['reasons']->firstWhere('reason', 'Too far')['reason'] ?? null);

        $this->get(route('service.report.insights'))->assertOk()->assertSee('Loaner 175');
    }

    /** ⭐ ফাঁক ১৭৭, ১৭৯ — এস্টিমেটের রূপান্তর সংখ্যায় আর টাকায়; জমার সময় দিন × দুই ঘণ্টার ঘরে */
    public function test_estimates_convert_and_intake_lands_in_its_hour(): void
    {
        $job = $this->job();
        $base = app(ServiceInsights::class)->estimates(now()->subDays(10), now());
        foreach ([['1000', $job->id, now()->addDays(5)], ['3000', null, now()->subDay()], ['500', null, now()->addDays(3)]] as [$total, $jobId, $until]) {
            \App\Modules\Service\Models\Estimate::query()->create(['branch_id' => CompanyContext::branchId(), 'document_no' => 'EST-T-'.uniqid(),
                'customer_name' => 'E', 'customer_phone' => '01700000177', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'E1',
                'problem' => 'x', 'lines' => [], 'total' => $total, 'valid_until' => $until->toDateString(), 'job_card_id' => $jobId]);
        }
        $e = app(ServiceInsights::class)->estimates(now()->subDays(10), now());
        $this->assertSame($base['count'] + 3, $e['count']);
        $this->assertSame($base['converted'] + 1, $e['converted']);
        $this->assertSame(0, bccomp(bcadd($base['value'], '4500', 4), $e['value'], 4));
        $this->assertSame($base['expired'] + 1, $e['expired']);

        $this->travelTo(now()->next(\Illuminate\Support\Carbon::MONDAY)->setTime(10, 30));
        $before = app(ServiceInsights::class)->intakeHeat(now()->startOfDay(), now()->endOfDay())['cells'][\Illuminate\Support\Carbon::MONDAY][10];
        $this->job();
        $heat = app(ServiceInsights::class)->intakeHeat(now()->startOfDay(), now()->endOfDay());
        $this->assertSame($before + 1, $heat['cells'][\Illuminate\Support\Carbon::MONDAY][10], '⛔ সোমবার ১০:৩০-এর কাজ ১০–১২-এর ঘরে নেই।');

        $this->get(route('service.report.insights'))->assertOk();
    }

    /** ⭐ ফাঁক ১৮০–১৮২ — চুক্তির লাভ, প্যাকেজের বাকি দায়, ব্র্যান্ড ধরে ওয়ারেন্টির নিজের খরচ */
    public function test_contracts_packages_and_warranty_are_costed(): void
    {
        $customer = \App\Modules\Customer\Models\Customer::query()->firstOrFail();
        $contract = \App\Modules\Service\Models\Contract::query()->create(['branch_id' => CompanyContext::branchId(), 'document_no' => 'SCN-T-'.uniqid(),
            'kind' => \App\Modules\Service\Models\Contract::AMC, 'customer_id' => $customer->id, 'title' => 'AMC test', 'starts_on' => now()->subDays(30)->toDateString(),
            'ends_on' => now()->addDays(335)->toDateString(), 'price' => '2000', 'covers' => \App\Modules\Service\Models\Contract::LABOUR,
            'status' => \App\Modules\Service\Models\Contract::ACTIVE]);
        $job = $this->job();
        $job->forceFill(['contract_id' => $contract->id, 'parts_issue_cost' => '300'])->save();

        $row = app(ServiceInsights::class)->contracts(now()->subDays(10), now())->firstWhere('id', $contract->id);
        $this->assertSame(1, $row['jobs']);
        $this->assertSame(0, bccomp('300', $row['cost'], 4));
        $this->assertSame(0, bccomp('1700', $row['profit'], 4));

        $package = \App\Modules\Service\Models\Package::query()->create(['code' => 'PK-T-'.uniqid(), 'name_en' => 'Pack 181', 'name_bn' => 'Pack 181',
            'uses' => 4, 'price' => '1000', 'valid_days' => 365, 'is_active' => true]);
        $sale = \App\Modules\Service\Models\PackageSale::query()->create(['branch_id' => CompanyContext::branchId(), 'customer_id' => $customer->id,
            'package_id' => $package->id, 'uses_total' => 4, 'uses_left' => 3, 'list_price' => '1000', 'discount' => '0', 'price' => '1000', 'status' => 'active']);
        \App\Modules\Service\Models\PackageUse::query()->create(['package_sale_id' => $sale->id, 'job_card_id' => $job->id, 'value' => '250']);
        \App\Modules\Service\Models\PackageUse::query()->create(['package_sale_id' => $sale->id, 'job_card_id' => $job->id, 'value' => '250', 'reversed_at' => now()]);

        $owed = app(ServiceInsights::class)->packageLiability()->firstWhere('sales', '>=', 1);
        $this->assertNotNull($owed);
        $mine = app(ServiceInsights::class)->packageLiability()->first(fn ($r) => str_contains($r['package'], '181'));
        $this->assertSame(0, bccomp('750', $mine['owed'], 4), '⛔ ফেরানো ব্যবহার দায় থেকে বাদ গেল বা দায় ভুল।');

        $w = $this->job(JobCard::DELIVERED);
        $w->forceFill(['intake_kind' => JobCard::OWN_REPAIR, 'brand' => 'warrbrand', 'delivered_at' => now(), 'parts_issue_cost' => '400',
            'claim_amount' => '400', 'claim_received' => '100'])->save();
        $brand = app(ServiceInsights::class)->warrantyCost(now()->subDay(), now()->addMinute())->firstWhere('brand', 'warrbrand'); // ⓘ আসল বানান থাকে
        $this->assertSame(1, $brand['jobs']);
        $this->assertSame(0, bccomp('300', $brand['net'], 4));

        $this->get(route('service.report.insights'))->assertOk()->assertSee('warrbrand');
    }

    /** ⭐ ফাঁক ১৮৩–১৮৫ — দক্ষতার ছক, বোর্ডের ধাপপ্রতি সীমা, কোথায় কাজ হারাই */
    public function test_skills_wip_limits_and_lost_jobs(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        \App\Modules\Service\Models\Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $owner->id, 'is_active' => true,
            'skills' => ['phone', 'battery', 'screen'], 'skill_valid_until' => ['battery' => now()->subDay()->toDateString(), 'screen' => now()->addDays(10)->toDateString()]]);
        $grid = app(ServiceInsights::class)->skills();
        $row = $grid['rows']->first(fn ($r) => $r['cells']['phone'] === 'ok' && $r['cells']['battery'] === 'expired');
        $this->assertNotNull($row, '⛔ মেয়াদ ফুরানো দক্ষতা "আছে" দেখাল।');
        $this->assertSame('soon', $row['cells']['screen']);
        $this->assertSame('none', $row['cells']['laptop']);

        app(SettingsService::class)->set('service.board.wip_limits', "in_repair=1\nroof=3\nqc=0\nreceived = 2");
        $this->assertSame(['in_repair' => 1, 'received' => 2], JobCard::wipLimits());
        $this->job();
        $this->job();
        $this->get(route('service.board'))->assertOk()->assertSee('data-wip="in_repair"', false);

        $job = $this->job(JobCard::DIAGNOSING);
        app(JobWorkflow::class)->move($job, JobCard::CANCELLED, 'Customer went abroad');
        $lost = app(ServiceInsights::class)->lost(now()->subDay(), now()->addMinute());
        $this->assertGreaterThanOrEqual(1, $lost['total']);
        $this->assertNotNull($lost['stages']->first(fn ($r) => $r['to'] === JobCard::CANCELLED && $r['from'] === JobCard::DIAGNOSING));
        $this->assertNotNull($lost['reasons']->firstWhere('reason', 'Customer went abroad'));

        $this->get(route('service.report.insights'))->assertOk()->assertSee('Customer went abroad');
    }

    /** ⭐ ফাঁক ১৭১ (abos-64) — ব্র্যান্ড থেকে ফেরার পথও ([[JobWorkflow::enter()]]) খোলা ধাপ রেখে "মেরামত হয়েছে, প্রস্তুত" করে না */
    public function test_the_brand_return_path_also_waits_for_open_steps(): void
    {
        $job = $this->job();
        $this->post(route('service.job.step', ['job' => $job->id]), ['title' => 'Check the board'])->assertSessionHasNoErrors();
        $job->forceFill(['status' => JobCard::SENT_TO_BRAND])->save();

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($job): void {
                $locked = JobCard::query()->lockForUpdate()->findOrFail($job->id);
                app(JobWorkflow::class)->enter($locked, JobCard::READY, 'back from the brand', JobCard::REPAIRED);
            });
            $this->fail('⛔ ব্র্যান্ড থেকে ফেরা কাজ খোলা ধাপ রেখে প্রস্তুত হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('to', $e->errors());
        }
        $this->assertSame(JobCard::SENT_TO_BRAND, $job->fresh()->status);

        // ⓘ রিপোর্টের সময়কাল: শুরু শেষের পরে নয়, এক বছরের বেশি নয়
        $this->get(route('service.report.insights', ['from' => now()->toDateString(), 'to' => now()->subDays(2)->toDateString()]))->assertSessionHasErrors();
        $this->get(route('service.report.insights', ['from' => now()->subYears(3)->toDateString()]))->assertSessionHasErrors('from');
    }
}
