<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\DayEnd;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৯ — দিনশেষ: সেদিন জমা আর ফেরত; কাজের বিলের নিশ্চিত রসিদ মাধ্যম আর টেকনিশিয়ান ধরে;
 *    খসড়া রসিদ, অন্য দিনের রসিদ আর কাজের নয় এমন বিলের রসিদ বাদ; হেডারে অন্য শাখা বাছলে এই শাখার কিছু নয়; পাতা খোলে।
 */
final class TheCounterClosesTheDayWithItsCountsAndMoneyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $here;

    private int $yearId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->here);
        app(SettingsService::class)->set('service.enabled', true);
        $this->yearId = (int) FinancialYear::query()->where('company_id', $this->company->id)->value('id');
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_day_counts_jobs_and_splits_the_money(): void
    {
        $tech = Technician::query()->create(['branch_id' => $this->here, 'user_id' => $this->owner->id, 'is_active' => true]);
        [$billA, $billB, $billC] = [$this->bill(), $this->bill(), $this->bill()];

        $this->job(['received_at' => now()]);
        $this->job(['received_at' => now()->subDays(3), 'status' => JobCard::DELIVERED, 'delivered_at' => now(), 'sales_invoice_id' => $billA, 'technician_id' => $tech->id]);
        $this->job(['received_at' => now()->subDays(2), 'status' => JobCard::DELIVERED, 'delivered_at' => now()->subDay(), 'sales_invoice_id' => $billB]);

        $this->receipt($billA, 'cash', '500');
        $this->receipt($billA, 'bkash', '300');
        $this->receipt($billB, 'cash', '200');
        $this->receipt($billB, 'cash', '999', DocumentStatus::DRAFT);   // ⓘ খসড়া — নয়
        $this->receipt($billA, 'cash', '777', DocumentStatus::CONFIRMED, now()->subDay()); // ⓘ অন্য দিন — নয়
        $this->receipt($billC, 'cash', '888');                          // ⓘ কাজের বিল নয় — নয়

        $eod = app(DayEnd::class)->for(Carbon::today());
        $this->assertSame(1, $eod['received'], 'ⓘ sv23: আজ জমা কেবল প্রথম কাজটা — বাকি দুটো ৩ আর ২ দিন আগের');
        $this->assertSame(1, $eod['delivered']);
        $this->assertSame(0, bccomp('1000', $eod['total'], 4));
        $this->assertSame(3, $eod['receipts']);

        $byMethod = collect($eod['methods'])->keyBy('code');
        $this->assertSame(0, bccomp('700', $byMethod['cash']['amount'], 4));
        $this->assertSame(0, bccomp('300', $byMethod['bkash']['amount'], 4));

        $byTech = collect($eod['technicians'])->keyBy('name');
        $this->assertSame(0, bccomp('800', $byTech[$tech->name()]['amount'], 4));
        $this->assertSame(0, bccomp('200', $byTech[__('service::field.eod_no_technician')]['amount'], 4));

        $this->actingAs($this->owner)->get(route('service.report.day'))->assertOk()->assertSee('data-day-end', false)->assertSee('data-method="bkash"', false);
    }

    public function test_another_branch_in_the_header_sees_none_of_this_branch(): void
    {
        $bill = $this->bill();
        $this->job(['received_at' => now(), 'sales_invoice_id' => $bill]);
        $this->receipt($bill, 'cash', '400');

        $away = Branch::query()->create(['company_id' => $this->company->id, 'code' => 'SV-EOD', 'name_en' => 'Away', 'is_active' => true]);
        $this->owner->forceFill(['view_all_branches' => false, 'current_branch_id' => $away->id])->save();
        $this->actingAs($this->owner->fresh());
        CompanyContext::set($this->company->id, (int) $away->id);

        $eod = app(DayEnd::class)->for(Carbon::today());
        $this->assertSame(0, $eod['received']);
        $this->assertSame(0, bccomp('0', $eod['total'], 4));
    }

    /** ⓘ sv22: ডেমোর এই শাখায় বিক্রির বিল নেই — টেস্ট নিজের বিল বানায় */
    private function bill(): int
    {
        $customer = \App\Modules\Customer\Models\Customer::query()->firstOrCreate(['code' => 'EOD-C1'], ['name_en' => 'Day End Buyer', 'branch_id' => $this->here, 'is_active' => true]);

        return (int) SalesInvoice::query()->create(['document_no' => 'SI-EOD-'.uniqid(), 'customer_id' => $customer->id, 'branch_id' => $this->here,
            'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(), 'subtotal' => '1000', 'discount' => '0', 'tax' => '0', 'total' => '1000',
            'status' => DocumentStatus::CONFIRMED])->id;
    }

    /** @param  array<string, mixed>  $extra */
    private function job(array $extra): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => $this->here, 'document_no' => 'JOB-E-'.uniqid(), 'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED,
            'customer_name' => 'Test', 'customer_phone' => '01700000000', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(), ...$extra,
        ]);
    }

    private function receipt(int $billId, string $instrument, string $amount, string $status = DocumentStatus::CONFIRMED, ?Carbon $on = null): Voucher
    {
        return Voucher::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->here, 'financial_year_id' => $this->yearId,
            'type' => Voucher::RECEIPT, 'document_no' => 'RV-E-'.uniqid(), 'trx_date' => ($on ?? now())->toDateString(),
            'amount' => $amount, 'status' => $status, 'instrument' => $instrument,
            'against_type' => SalesInvoice::drillSourceType(), 'against_id' => $billId,
        ]);
    }
}
