<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Approval\Services\ApprovalFlowService;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Package;
use App\Modules\Service\Models\PackageSale;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobBilling;
use App\Modules\Service\Services\PackageDesk;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ — আগে কেনা সার্ভিস প্যাকেজ ("৩ বার স্ক্রিন প্রোটেক্টর", ২০ ডিসেম্বর ২০২৬).
 *
 * - বিক্রির টাকা দায়ে (২১৫৭), আয়ে নয়; প্রতিবার ব্যবহারে এক ভাগ আয়ে (৪১০০), শেষ বারে যা বাকি সবটা।
 * - ঢাকা সারি বিলে শূন্য দামে; কাজের মোট থেকে বাদ।
 * - ⛔ ছাড় থাকলে সইয়ের আগে টাকা নেওয়া বা চালু নয়; "না" হলে বাতিল।
 * - ⛔ অন্য গ্রাহক-ID-র (অন্য শাখার একই মানুষ হলেও) কাজে চলে না।
 * - মেয়াদ পেরোলে বাকি দায় অন্যান্য আয়ে (৪৩০০)।
 */
final class APrepaidPackageIsUsedOneTimeAtATimeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Customer $customer;

    private Account $cash;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('service.enabled', true);
        app(SettingsService::class)->set('service.sms.on_progress', false);

        // ⓘ sv22: ডেমোর গ্রাহকে শাখা বসানো নেই — নিজের শাখার গ্রাহক নিজেই বানানো
        $this->customer = Customer::query()->create(['code' => 'PKG-C1', 'name_en' => 'Package Buyer', 'branch_id' => $company->defaultBranch()?->id, 'is_active' => true]);
        $this->cash = Account::query()->whereIn('money_kind', Account::MONEY_KINDS)->where('is_group', false)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $this->customer->branch_id))->orderBy('code')->firstOrFail();
        $this->package = Package::query()->create(['code' => 'SP3', 'name_en' => 'Screen protector x3', 'uses' => 3, 'price' => '1000', 'valid_days' => 365, 'is_active' => true]);
    }

    private function net(string $code): string
    {
        $id = (int) StandardChart::accountFor($code)->id;

        return bcadd((string) LedgerEntry::query()->where('account_id', $id)->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as n')->value('n'), '0', 4);
    }

    private function job(?int $customerId = null): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => $this->customer->branch_id, 'document_no' => 'JOB-PKG-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_id' => $customerId ?? $this->customer->id,
            'customer_name' => 'Test', 'customer_phone' => '01700000000', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(), 'outcome' => JobCard::REPAIRED,
        ])->fresh();
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::LABOUR, 'description' => 'Fit protector',
            'qty' => '1', 'unit_price' => '400', 'amount' => '400', 'line_no' => 1]);

        return $job;
    }

    private function line(JobCard $job): QuoteLine
    {
        return QuoteLine::query()->where('job_card_id', $job->id)->firstOrFail();
    }

    public function test_the_advance_is_a_liability_and_each_use_turns_a_share_into_income(): void
    {
        $sales0 = $this->net(StandardChart::SALES);
        $sale = app(PackageDesk::class)->sell($this->customer, $this->package, '0', (int) $this->cash->id);

        $this->assertSame(['active', 3], [$sale->status, $sale->uses_left]);
        $this->assertSame('-1000.0000', $this->net(StandardChart::SERVICE_PACKAGES), 'the advance sits in 2157');

        $values = [];
        foreach (range(1, 3) as $i) {
            $job = $this->job();
            $values[] = (string) app(PackageDesk::class)->use($job, $sale->fresh(), $this->line($job))->value;
            if ($i === 1) {
                $lines = app(JobBilling::class)->linesFor($job->fresh());
                $this->assertSame('0', $lines[0]['rate'], 'the covered line goes on the bill at nothing');
                $this->assertSame('0.0000', app(JobBilling::class)->total($job->fresh()));
            }
        }

        $this->assertSame(['333.3300', '333.3300', '333.3400'], $values, 'the last use takes what is left — no paisa lost');
        $this->assertSame('0.0000', $this->net(StandardChart::SERVICE_PACKAGES));
        $this->assertSame(bcsub($sales0, '1000', 4), $this->net(StandardChart::SALES));
        $this->assertSame(['used_up', 0], [$sale->fresh()->status, $sale->fresh()->uses_left]);

        $job = $this->job();
        $this->expectException(ValidationException::class);
        app(PackageDesk::class)->use($job, $sale->fresh(), $this->line($job));
    }

    public function test_a_use_can_be_undone_before_the_bill_and_never_twice_on_one_line(): void
    {
        $sale = app(PackageDesk::class)->sell($this->customer, $this->package, '0', (int) $this->cash->id);
        $job = $this->job();
        $use = app(PackageDesk::class)->use($job, $sale, $this->line($job));

        try {
            app(PackageDesk::class)->use($job->fresh(), $sale->fresh(), $this->line($job));
            $this->fail('one line, one use');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quote_line_id', $e->errors());
        }

        app(PackageDesk::class)->reverse($use);
        $this->assertSame(3, $sale->fresh()->uses_left);
        $this->assertSame('-1000.0000', $this->net(StandardChart::SERVICE_PACKAGES));
        $this->assertSame('400.0000', app(JobBilling::class)->total($job->fresh()));
    }

    public function test_another_customer_id_cannot_use_it_even_for_the_same_person(): void
    {
        $sale = app(PackageDesk::class)->sell($this->customer, $this->package, '0', (int) $this->cash->id);
        $twin = Customer::query()->whereKeyNot($this->customer->id)->orderBy('id')->firstOrFail();
        $job = $this->job((int) $twin->id);

        try {
            app(PackageDesk::class)->use($job, $sale, $this->line($job));
            $this->fail('another customer id used the package');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('package_sale_id', $e->errors());
        }
        $this->assertSame(3, $sale->fresh()->uses_left);
    }

    public function test_a_discount_waits_for_the_signature_before_any_money_or_use(): void
    {
        app(ApprovalFlowService::class)->create(['module' => PackageDesk::MODULE, 'action' => PackageDesk::ACTION, 'is_active' => true],
            [['level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => User::query()->where('email', 'accounts@abos.test')->value('id'), 'requires_all' => false]]);
        $this->app->forgetInstance(ApprovalEngine::class);
        $this->app->forgetInstance(PackageDesk::class);

        $sale = app(PackageDesk::class)->sell($this->customer, $this->package, '100', (int) $this->cash->id);
        $this->assertSame(['waiting', null], [$sale->status, $sale->sale_voucher_id]);
        $this->assertSame('0.0000', $this->net(StandardChart::SERVICE_PACKAGES), 'no money before the signature');
        $this->assertCount(0, app(PackageDesk::class)->usableFor($this->job()));

        $approval = Approval::query()->where('approvable_type', PackageSale::class)->where('approvable_id', $sale->id)->firstOrFail();
        $approval->forceFill(['status' => Approval::APPROVED])->save();
        app(PackageDesk::class)->applySigned($approval->fresh(), (int) $this->owner->id);

        $this->assertSame('active', $sale->fresh()->status);
        $this->assertSame('-900.0000', $this->net(StandardChart::SERVICE_PACKAGES), 'the paid price after the discount');
        $this->get(route('approval.inbox.show', $approval->id))->assertOk();

        $rejected = app(PackageDesk::class)->sell($this->customer, $this->package, '50', (int) $this->cash->id);
        $no = Approval::query()->where('approvable_type', PackageSale::class)->where('approvable_id', $rejected->id)->firstOrFail();
        $no->forceFill(['status' => Approval::REJECTED])->save();
        app(PackageDesk::class)->applySigned($no->fresh());
        $this->assertSame('cancelled', $rejected->fresh()->status);
    }

    public function test_what_is_left_at_the_end_date_becomes_other_income(): void
    {
        $sale = app(PackageDesk::class)->sell($this->customer, $this->package, '0', (int) $this->cash->id);
        $job = $this->job();
        app(PackageDesk::class)->use($job, $sale, $this->line($job));
        $other0 = $this->net(StandardChart::OTHER_INCOME);

        $this->assertSame(0, app(PackageDesk::class)->expireDue(Carbon::today()->addDays(365)));
        $this->assertSame(1, app(PackageDesk::class)->expireDue(Carbon::today()->addDays(366)));

        $this->assertSame('expired', $sale->fresh()->status);
        $this->assertSame('0.0000', $this->net(StandardChart::SERVICE_PACKAGES));
        $this->assertSame(bcsub($other0, '666.6700', 4), $this->net(StandardChart::OTHER_INCOME));
    }

    public function test_the_screens_open_and_the_customer_page_shows_what_is_left(): void
    {
        app(PackageDesk::class)->sell($this->customer, $this->package, '0', (int) $this->cash->id);
        $this->get(route('service.package.index', ['customer' => $this->customer->id]))->assertOk()->assertSee('Screen protector x3');
        $this->get(route('customer.show', $this->customer))->assertOk()->assertSee('3/3');
        $job = $this->job();
        $this->get(route('service.job.show', $job))->assertOk()->assertSee('data-job-packages', false);
    }
}
