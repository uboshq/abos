<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৪ — কাজের লাভ: আয় (কর বাদে) − যন্ত্রাংশ − ঘড়ির সময় × ঘণ্টার মজুরি − প্রণোদনা;
 *    বিলহীন (ওয়ারেন্টি, খসড়া বিল) কাজ শূন্য আয়ে, মজুদ থেকে যাওয়া যন্ত্রাংশের খরচসহ; কম লাভ আগে; টেকনিশিয়ান আর যন্ত্রের ধরন ধরে; রিপোর্ট পাতায় দেখায়।
 */
final class TheJobShowsWhatItEarnedTest extends TestCase
{
    use RefreshDatabase;

    private int $here;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->here);
        app(SettingsService::class)->set('service.enabled', true);
        app(SettingsService::class)->set('service.labour_cost_per_hour', 300);
    }

    public function test_profit_is_revenue_less_parts_labour_and_incentive(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $tech = Technician::query()->create(['branch_id' => $this->here, 'user_id' => $owner->id, 'is_active' => true]);
        // ⓘ sv22: ডেমোর এই শাখায় বিক্রির বিল নেই — টেস্ট নিজের তিনটা বানায়
        $buyer = \App\Modules\Customer\Models\Customer::query()->create(['code' => 'PRF-C1', 'name_en' => 'Profit Buyer', 'branch_id' => $this->here, 'is_active' => true]);
        [$a, $b, $c] = collect(range(1, 3))->map(fn () => SalesInvoice::query()->create(['document_no' => 'SI-PRF-'.uniqid(), 'customer_id' => $buyer->id,
            'branch_id' => $this->here, 'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '0', 'discount' => '0', 'tax' => '0', 'total' => '0', 'status' => DocumentStatus::DRAFT]))->all();
        $a->forceFill(['status' => DocumentStatus::POSTED[0], 'total' => '1150', 'tax' => '150', 'cost_of_goods' => '400'])->save();
        $b->forceFill(['status' => DocumentStatus::POSTED[0], 'total' => '500', 'tax' => '0', 'cost_of_goods' => '600'])->save();
        $c->forceFill(['status' => DocumentStatus::DRAFT, 'total' => '9000', 'tax' => '0', 'cost_of_goods' => '0'])->save();

        $good = $this->job(['sales_invoice_id' => $a->id, 'work_minutes' => 60, 'technician_id' => $tech->id]);
        $bad = $this->job(['sales_invoice_id' => $b->id, 'work_minutes' => 30, 'device_type' => 'laptop']);
        $this->job(['sales_invoice_id' => $c->id, 'work_minutes' => 10]); // ⓘ খসড়া বিল — আয় শূন্য, মজুরি ৫০
        // ⓘ abos-64 — বিলহীন ওয়ারেন্টি কাজও: আয় শূন্য, মজুদ থেকে যাওয়া যন্ত্রাংশ ২০০ + মজুরি ৩০০
        $warranty = $this->job(['intake_kind' => JobCard::OWN_REPAIR, 'parts_issue_cost' => '200', 'work_minutes' => 60]);

        $p = app(ServiceReports::class)->profit(now()->subDay(), now()->addDay());
        $this->assertSame(0, bccomp($p['rate'], '300', 2));
        $this->assertSame(4, $p['total']['jobs']);
        $this->assertSame(0, bccomp($p['total']['revenue'], '1500', 2));
        $this->assertSame(0, bccomp($p['total']['profit'], '-500', 2));

        $first = $p['jobs']->first();
        $this->assertSame((int) $warranty->id, $first['id']);
        $this->assertSame(0, bccomp($first['parts'], '200', 2));
        $this->assertSame(0, bccomp($first['profit'], '-500', 2));
        $badRow = $p['jobs']->firstWhere('id', (int) $bad->id);
        $this->assertSame(0, bccomp($badRow['labour'], '150', 2));
        $this->assertSame(0, bccomp($badRow['profit'], '-250', 2));
        $mine = $p['jobs']->firstWhere('id', (int) $good->id);
        $this->assertSame(0, bccomp($mine['revenue'], '1000', 2));
        $this->assertSame(0, bccomp($mine['profit'], '300', 2));

        $this->assertSame($tech->name(), $p['technicians']->first()['name']);
        $this->assertSame('30.0', $p['technicians']->first()['margin']);
        $this->assertCount(2, $p['types']);

        $this->actingAs($owner)->get(route('service.report.index'))->assertOk()->assertSee('data-job-profit', false)->assertSee('data-profit-jobs', false);
    }

    /** @param  array<string, mixed>  $extra */
    /** ⭐ ফাঁক ১৫৭ — এই মডেলে আগের কাজের বিল: নিশ্চিত বিলই গোনা, খসড়া নয়, অন্য মডেল নয়, এই কাজ নয় */
    public function test_the_model_history_gives_a_price_hint(): void
    {
        $buyer = \App\Modules\Customer\Models\Customer::query()->create(['code' => 'MH-C1', 'name_en' => 'History Buyer', 'branch_id' => $this->here, 'is_active' => true]);
        $bill = fn (string $total, string $status) => SalesInvoice::query()->create(['document_no' => 'SI-MH-'.uniqid(), 'customer_id' => $buyer->id,
            'branch_id' => $this->here, 'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => $total, 'discount' => '0', 'tax' => '0', 'total' => $total, 'status' => $status]);
        $this->job(['sales_invoice_id' => $bill('1000', DocumentStatus::POSTED[0])->id, 'model' => 'm157']);
        $this->job(['sales_invoice_id' => $bill('2000', DocumentStatus::POSTED[0])->id, 'model' => 'M157']);
        $this->job(['sales_invoice_id' => $bill('9000', DocumentStatus::DRAFT)->id, 'model' => 'M157']);
        $this->job(['sales_invoice_id' => $bill('5000', DocumentStatus::POSTED[0])->id, 'model' => 'Other']);
        $now = $this->job(['model' => 'M157', 'status' => JobCard::DIAGNOSING, 'delivered_at' => null]);

        $h = app(ServiceReports::class)->modelHistory($now);
        $this->assertSame(['jobs' => 2, 'avg' => '1500.00', 'min' => '1000.00', 'max' => '2000.00'], $h);
        $this->assertNull(app(ServiceReports::class)->modelHistory($this->job(['model' => 'Never', 'status' => JobCard::DIAGNOSING, 'delivered_at' => null])));
    }

    private function job(array $extra): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => $this->here, 'document_no' => 'JOB-P-'.uniqid(), 'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED,
            'customer_name' => 'Test', 'customer_phone' => '01700000000', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(), 'received_at' => now()->subDay(), 'delivered_at' => now(), ...$extra,
        ]);
    }
}
