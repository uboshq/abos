<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Tip;
use App\Modules\Beauty\Reports\BeautyDayEnd;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মালিকের দিন-শেষ ([[DayEndController]], [[BeautyDayEnd]]): এক শাখার এক দিন — টিপ (কেবল খাতায় বসা), কমিশনের দায়
 *   (খোলা আর অনুমোদিত, ভাড়া নয়), আসেননি/বাতিল, কালকের বুকিং; পাতা খোলে, নাগালের বাইরের শাখা বা ভবিষ্যতের দিন নয়।
 */
final class TheOwnersDayEndShowsOneBranchOnOneScreenTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        $this->branch = (int) CompanyContext::branchId();
    }

    private function booking(string $state, CarbonImmutable $at): void
    {
        Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => $state,
            'starts_at' => $at->utc()->format('Y-m-d H:i:s'), 'ends_at' => $at->addHour()->utc()->format('Y-m-d H:i:s')]);
    }

    public function test_the_day_end_gathers_tips_commission_owed_missed_guests_and_tomorrow(): void
    {
        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $pro = Professional::query()->create(['display_name' => 'Rumi', 'engagement' => 'staff', 'home_branch_id' => $this->branch]);

        // ⓘ খাতায় বসা টিপ গোনা হয়, ধরে রাখা বিলের টিপ নয়
        $vouchers = app(VoucherService::class);
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::RECEIPT, 'trx_date' => $today->toDateString(), 'branch_id' => $this->branch, 'narration' => 'Tip'],
            $vouchers->twoLineEntry(type: Voucher::RECEIPT, fromAccountId: (int) StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id,
                toAccountId: (int) $vouchers->moneyAccounts()->first()->id, amount: '200')));
        Tip::query()->create(['branch_id' => $this->branch, 'professional_id' => null, 'professional_name' => 'Pool', 'amount' => '200', 'voucher_id' => $voucher->id, 'posted_on' => $today->toDateString()]);
        Tip::query()->create(['branch_id' => $this->branch, 'professional_id' => $pro->id, 'professional_name' => 'Rumi', 'amount' => '999']);

        $line = fn (string $ref, string $amount, string $state, string $source = 'service') => CommissionLine::query()->create(['professional_id' => $pro->id,
            'source' => $source, 'source_ref' => $ref, 'base' => '0', 'amount' => $amount, 'period' => $today->format('Y-m'), 'state' => $state]);
        $line('d:1', '150', 'open');
        $line('d:2', '50', 'approved');
        $line('d:3', '-1000', 'open', 'rent');
        $line('d:4', '70', 'paid');

        $this->booking('no_show', $today->setTime(11, 0));
        $this->booking('cancelled', $today->setTime(15, 0));
        $this->booking('confirmed', $today->addDay()->setTime(10, 0));
        $this->booking('cancelled', $today->addDay()->setTime(12, 0));

        $d = app(BeautyDayEnd::class)->for($this->branch, $today);
        $this->assertSame(['n' => 1, 'total' => '200.0000', 'pooled' => '200.0000'], $d['tips'], '⛔ ধরে রাখা বিলের টিপ গোনা হলো।');
        $this->assertSame([['professional_id' => $pro->id, 'professional' => 'Rumi', 'open' => '150.0000', 'approved' => '50.0000', 'total' => '200.0000']], $d['commission']);
        $this->assertSame(['no_show', 'cancelled'], array_column($d['missed'], 'state'));
        $this->assertSame(1, $d['tomorrow']['bookings'], '⛔ বাতিল বুকিং কালকের গোনায়।');

        $this->get(route('beauty.report.day_end'))->assertOk()
            ->assertSee('data-day-end-money', false)->assertSee('data-day-end-tills', false)->assertSee('data-day-end-commission', false)
            ->assertSee('data-day-end-missed', false)->assertSee('data-day-end-tomorrow', false);

        // ⓘ ভবিষ্যতের দিন চাইলে আজ; অচেনা শাখা নয়
        $this->get(route('beauty.report.day_end', ['day' => $today->addDays(5)->toDateString()]))->assertOk()->assertSee($today->format('d/m/Y'));
        $this->get(route('beauty.report.day_end', ['branch' => 999999]))->assertSessionHasErrors('branch');
    }
}
