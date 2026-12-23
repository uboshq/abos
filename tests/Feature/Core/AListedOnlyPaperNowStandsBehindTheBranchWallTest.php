<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Restaurant\Models\DiningTable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ শাখার দেয়াল (২২ ডিসেম্বর ২০২৬): ২৭টা কাগজ এতদিন কেবল তালিকায় শাখা ধরে ছাঁকত (ListedInViewedBranch) — সরাসরি ঠিকানায়
 *   বা খোঁজায় এক শাখায় সীমিত মানুষ অন্য শাখার কাগজ পেতেন। এখন মডেলেই দেয়াল (ScopedToUserBranch); ভিতরের তালা-দেওয়া
 *   আবার-পড়া acrossBranches() দিয়ে ([[ARowInHandIsLockedAcrossBranchesTest]])।
 * ⓘ গিফট কার্ড ইচ্ছা করে বাইরে: এক শাখায় বিক্রি হওয়া কার্ড যেকোনো শাখায় খরচ হয়।
 */
final class AListedOnlyPaperNowStandsBehindTheBranchWallTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<class-string> */
    private const WALLED = [
        \App\Modules\Accounts\Models\ComplianceObligation::class,
        \App\Modules\Commerce\Models\Storefront::class,
        \App\Modules\Crm\Models\RecordRule::class,
        \App\Modules\Finance\Models\BankFacility::class,
        \App\Modules\Finance\Models\CapitalEntry::class,
        \App\Modules\Finance\Models\Deposit::class,
        \App\Modules\Finance\Models\HandLoanAccount::class,
        \App\Modules\Finance\Models\InsuranceClaim::class,
        \App\Modules\Finance\Models\InsurancePolicy::class,
        \App\Modules\Finance\Models\ProfitShare::class,
        \App\Modules\Finance\Models\RentalContract::class,
        \App\Modules\Finance\Models\Tenancy::class,
        \App\Modules\Finance\Models\Withdrawal::class,
        \App\Modules\Hr\Models\ExpenseClaim::class,
        \App\Modules\Pos\Models\Feedback::class,
        \App\Modules\Restaurant\Models\DiningTable::class,
        \App\Modules\Restaurant\Models\KitchenTicket::class,
        \App\Modules\Restaurant\Models\RestOrder::class,
        \App\Modules\Restaurant\Models\TableBooking::class,
        \App\Modules\Restaurant\Models\Wastage::class,
        \App\Modules\Sales\Models\DepositClaim::class,
        \App\Modules\Service\Models\Booking::class,
        \App\Modules\Service\Models\EwasteLot::class,
        \App\Modules\Service\Models\Loaner::class,
        \App\Modules\Service\Models\Recall::class,
        \App\Modules\Service\Models\ShiftNote::class,
        \App\Modules\Service\Models\Technician::class,
    ];

    public function test_every_listed_only_paper_now_carries_the_wall(): void
    {
        foreach (self::WALLED as $model) {
            $this->assertContains(\App\Core\Concerns\ScopedToUserBranch::class, class_uses_recursive($model), "⛔ {$model}: শাখার দেয়াল নেই");
        }

        $this->assertNotContains(\App\Core\Concerns\ScopedToUserBranch::class, class_uses_recursive(\App\Modules\Pos\Models\GiftCard::class),
            '⛔ গিফট কার্ড শাখায় আটকালে অন্য শাখায় খরচ করা যায় না');
    }

    public function test_a_person_kept_to_one_branch_does_not_find_another_branchs_table(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $mms = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        $ntk = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'NTK')->firstOrFail();
        CompanyContext::set($company->id, $mms->id);

        $here = DiningTable::query()->create(['branch_id' => $mms->id, 'code' => 'WALL-1', 'seats' => 4, 'is_active' => true]);
        $there = DiningTable::query()->create(['branch_id' => $ntk->id, 'code' => 'WALL-2', 'seats' => 4, 'is_active' => true]);

        $clerk = User::factory()->create(['current_company_id' => $company->id, 'current_branch_id' => $mms->id]);
        $clerk->companies()->attach($company->id, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $company->id, 'user_id' => $clerk->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $mms->id]);
        app(DataScope::class)->forget();
        $this->actingAs($clerk);

        $this->assertNotNull(DiningTable::query()->find($here->id), '⛔ নিজের শাখার টেবিলই পাওয়া গেল না');
        $this->assertNull(DiningTable::query()->find($there->id), '⛔ এক শাখায় সীমিত মানুষ অন্য শাখার টেবিল পেলেন');
        $this->assertNotNull(DiningTable::acrossBranches()->find($there->id), 'ভিতরের কাজ (তালা-দেওয়া আবার-পড়া) সব শাখা দেখে');
    }
}
