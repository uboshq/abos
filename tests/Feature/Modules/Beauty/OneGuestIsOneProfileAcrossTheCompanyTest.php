<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\FamilyMember;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\ProfileMerge;
use App\Modules\Beauty\Models\Wallet;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ বিউটির এক প্রোফাইল ([[CustomerByPhoneLookup]], [[CustomerProfiles]]): ফোনে কোম্পানি-জোড়া একজন, প্রথম দেখার শাখা
 * "নিজের শাখা"; দুটো প্রোফাইল মেলালে বিউটির জিনিস সরে কিন্তু গ্রাহকের সারি থাকে; পরিবার; সম্মতি — নতুনটা মানা, না বলা মানে না।
 */
final class OneGuestIsOneProfileAcrossTheCompanyTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchA;

    private int $branchB;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchA = (int) $company->defaultBranch()->id;
        $this->branchB = (int) (Branch::query()->where('company_id', $this->companyId)->whereKeyNot($this->branchA)->value('id') ?? $this->branchA);
        CompanyContext::set($this->companyId, $this->branchA);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_the_phone_finds_one_profile_and_the_first_branch_is_home(): void
    {
        $lookup = app(CustomerByPhone::class);
        $id = $lookup->forPhone($this->companyId, '01719-000111', 'Nadia', $this->branchA);

        $this->assertSame($id, $lookup->forPhone($this->companyId, '+8801719000111', null, $this->branchB));
        $this->assertSame($this->branchA, (int) Customer::query()->whereKey($id)->value('home_branch_id'));
    }

    public function test_two_profiles_become_one_for_beauty_only(): void
    {
        $lookup = app(CustomerByPhone::class);
        $keep = $lookup->forPhone($this->companyId, '01719000222', 'Rumana', $this->branchA);
        $drop = $lookup->forPhone($this->companyId, '01819000333', 'Rumana B', $this->branchB);
        $kid = $lookup->forPhone($this->companyId, '01919000444', 'Tisha', $this->branchA);

        $plan = PackagePlan::query()->create(['name_en' => 'Hair spa x2', 'price' => '2000', 'lines' => ['10' => 2]]);
        $package = Package::query()->create(['plan_id' => $plan->id, 'customer_id' => $drop, 'sold_branch_id' => $this->branchB,
            'price' => '2000', 'units_total' => 2, 'units_left' => 2, 'lines' => ['10' => 2], 'starts_on' => now()->toDateString()]);
        Wallet::query()->create(['customer_id' => $keep, 'sold_branch_id' => $this->branchA, 'loaded' => '500', 'released' => '100']);
        Wallet::query()->create(['customer_id' => $drop, 'sold_branch_id' => $this->branchB, 'loaded' => '300', 'released' => '50']);
        $profiles = app(CustomerProfiles::class);
        $profiles->addFamily($drop, $kid, 'daughter', true, $this->owner);

        try {
            $profiles->merge($keep, $drop, $this->owner, '  ');
            $this->fail('merged without a reason');
        } catch (ValidationException) {
        }

        $moved = $profiles->merge($keep, $drop, $this->owner, 'same person, second phone');

        $this->assertSame(1, $moved['bw_packages']);
        $this->assertSame($keep, (int) $package->fresh()->customer_id);
        // ⓘ জের = রাখা ওয়ালেটের (500 − 100) + মেশানোটার বাকি (300 − 50) = 650; ভরা ঘরে 750, খরচ 100
        $kept = Wallet::query()->where('customer_id', $keep)->firstOrFail();
        $this->assertSame('650.0000', bcsub((string) $kept->loaded, (string) $kept->released, 4));
        $this->assertSame('merged', Wallet::query()->where('customer_id', $drop)->value('state'));
        $this->assertTrue(FamilyMember::query()->where('head_customer_id', $keep)->where('member_customer_id', $kid)->exists());
        $this->assertSame($keep, $lookup->forPhone($this->companyId, '01819000333', null, $this->branchA), 'the merged phone leads to the kept profile');
        $this->assertTrue(Customer::query()->whereKey($drop)->exists(), 'the customer row and its books stay');
        $this->assertSame(1, ProfileMerge::query()->count());

        $this->expectException(ValidationException::class);
        $profiles->merge($keep, $drop, $this->owner, 'again');
    }

    public function test_consent_is_no_until_said_and_the_newest_word_counts(): void
    {
        $id = app(CustomerByPhone::class)->forPhone($this->companyId, '01719000555', 'Lima', $this->branchA);
        $profiles = app(CustomerProfiles::class);

        $this->assertFalse($profiles->may($id, 'sms'));
        $profiles->consent($id, 'sms', true, 'reception', $this->branchA, $this->owner->id);
        $this->assertTrue($profiles->may($id, 'sms'));
        $profiles->consent($id, 'sms', false, 'phone', $this->branchA, $this->owner->id);
        $this->assertFalse($profiles->may($id, 'sms'));
        $this->assertFalse($profiles->may($id, 'email'));
    }
}
