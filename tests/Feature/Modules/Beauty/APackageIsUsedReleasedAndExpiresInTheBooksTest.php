<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Models\FamilyMember;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Wallet;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ বিউটির আগাম জিনিস আসল টেবিল আর খাতায় ([[BeautyPrepaidStore]], [[BeautyPrepaidBooks]], [[PrepaidEngine]]):
 * সেশনের ভাগ দায় (২১৫৭) থেকে বিক্রিতে, পরিবারের সদস্য ব্যবহার করেন, ফেরানো নতুন সারিতে, মেয়াদের বাকিটা অন্যান্য আয়ে,
 * ওয়ালেট গিফট/স্টোর ক্রেডিটের দায় (২১৫১) থেকে; খাতার সারি বদলানো যায় না।
 */
final class APackageIsUsedReleasedAndExpiresInTheBooksTest extends TestCase
{
    use RefreshDatabase;

    private int $branchId;

    private int $service;

    private int $mother;

    private int $daughter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set((int) $company->id, $this->branchId);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        // ⓘ আসল সেবা — ব্যবহারের সারি নেই এমন সেবায় ইঙ্গিত করতে পারে না ([[SafeForeignKeys]])
        $this->service = (int) Service::query()->create(['code' => 'FACIAL', 'name_en' => 'Facial', 'duration_min' => 60, 'price' => '1000'])->id;
        [$this->mother, $this->daughter] = Customer::query()->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function package(string $price, int $sessions, ?string $expires): Package
    {
        $plan = PackagePlan::query()->create(['name_en' => 'Facial x'.$sessions, 'price' => $price, 'lines' => [(string) $this->service => $sessions]]);

        return Package::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->mother, 'sold_branch_id' => $this->branchId, 'price' => $price,
            'units_total' => $sessions, 'units_left' => $sessions, 'lines' => [(string) $this->service => $sessions],
            'starts_on' => now()->toDateString(), 'expires_on' => $expires, 'state' => 'active',
        ]);
    }

    private function moved(string $code, string $side): string
    {
        return bcadd((string) LedgerEntry::query()->where('account_id', StandardChart::accountFor($code)->id)->sum($side), '0', 4);
    }

    public function test_sessions_move_from_the_liability_to_sales_and_the_rest_breaks_on_expiry(): void
    {
        $engine = app(PrepaidEngine::class);
        $package = $this->package('3000.0000', 3, now()->addMonth()->toDateString());
        FamilyMember::query()->create(['head_customer_id' => $this->mother, 'member_customer_id' => $this->daughter, 'relation' => 'daughter']);

        $first = $engine->use(Holding::PACKAGE, $package->id, $this->mother, $this->branchId, $this->service, 'appt-1-line-1');
        $engine->use(Holding::PACKAGE, $package->id, $this->daughter, $this->branchId, $this->service, 'appt-2-line-1');
        $this->assertSame($first, $engine->use(Holding::PACKAGE, $package->id, $this->mother, $this->branchId, $this->service, 'appt-1-line-1'));

        $package->refresh();
        $this->assertSame(1, (int) $package->units_left);
        $this->assertSame(1, (int) $package->lines[(string) $this->service]);
        $this->assertSame('2000.0000', $this->moved(StandardChart::SERVICE_PACKAGES, 'debit'));
        $this->assertSame('2000.0000', $this->moved(StandardChart::SALES, 'credit'));

        try {
            $engine->use(Holding::PACKAGE, $package->id, $this->mother, $this->branchId, $this->service + 1, 'other-service');
            $this->fail('a service the package does not cover was taken');
        } catch (PrepaidRefused $e) {
            $this->assertSame('not_covered', $e->reason);
        }

        $engine->reverse($first, 'booked on the wrong guest');
        $package->refresh();
        $this->assertSame(2, (int) $package->units_left);
        $this->assertSame('1000.0000', bcadd((string) $package->released, '0', 4));
        $this->assertSame(3, PrepaidUse::query()->count());

        $package->forceFill(['expires_on' => now()->subDay()->toDateString()])->save();
        $this->assertSame(1, $engine->expire());
        $this->assertSame('expired', $package->fresh()->state);
        $this->assertSame('2000.0000', $this->moved(StandardChart::OTHER_INCOME, 'credit'));

        $this->expectException(LogicException::class);
        PrepaidUse::query()->firstOrFail()->update(['value' => '1']);
    }

    public function test_a_wallet_is_spent_from_the_store_credit_liability_and_shows_in_one_balance(): void
    {
        $engine = app(PrepaidEngine::class);
        $wallet = Wallet::query()->create(['customer_id' => $this->mother, 'sold_branch_id' => $this->branchId]);
        $engine->topUp($wallet->id, '1500');
        $engine->use(Holding::WALLET, $wallet->id, $this->mother, $this->branchId, null, 'pay-1', amount: '400.25');

        $this->assertSame('400.2500', $this->moved(StandardChart::GIFT_CARD_LIABILITY, 'debit'));

        $balances = $engine->balances($this->mother);
        $mine = collect($balances['holdings'])->firstWhere('kind', Holding::WALLET);
        $this->assertSame('1099.7500', $mine->left());
        $this->assertArrayHasKey('gift_cards', $balances);
        $this->assertArrayHasKey('points', $balances);
    }
}
