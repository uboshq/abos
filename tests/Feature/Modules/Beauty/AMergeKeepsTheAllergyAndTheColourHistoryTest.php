<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\BeautyProfileCard;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\ColourFormula;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Prepaid\BeautyPrepaidStore;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ নিরাপত্তা ([[CustomerProfiles::merge()]]): দুটো প্রোফাইল মেলালে এলার্জি হারায় না — দুটো জোড়া, একই হলে একবার;
 * প্যাচ টেস্ট যেটা নতুন; রঙের ইতিহাস রেখে-দেওয়াটার কার্ডে। আর প্যাকেজে যে সেবা নেই তা "ঢাকে না" — 500 নয়।
 */
final class AMergeKeepsTheAllergyAndTheColourHistoryTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()->id;
        CompanyContext::set((int) $company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_the_card_still_shows_both_allergies_the_newer_patch_test_and_the_colours_after_a_merge(): void
    {
        $lookup = app(CustomerByPhone::class);
        $companyId = (int) CompanyContext::id();
        $keep = $lookup->forPhone($companyId, '01719000611', 'Sumi', $this->branch);
        $drop = $lookup->forPhone($companyId, '01819000622', 'Sumi 2', $this->branch);

        CustomerProfile::query()->create(['customer_id' => $keep, 'allergies' => 'PPD', 'patch_test_on' => '2026-01-10',
            'patch_test_result' => 'negative', 'preferences' => 'quiet chair']);
        CustomerProfile::query()->create(['customer_id' => $drop, 'allergies' => 'Latex', 'patch_test_on' => '2026-06-01',
            'patch_test_result' => 'positive', 'preferences' => 'tea', 'sensitive_note' => 'pregnant']);
        ColourFormula::query()->create(['customer_id' => $drop, 'branch_id' => $this->branch, 'done_on' => '2026-06-01',
            'shades' => '7.1 + 8.0']);

        $moved = app(CustomerProfiles::class)->merge($keep, $drop, $this->owner, 'same guest, two phones');

        $this->assertSame(1, $moved['bw_customer_profiles']);
        $this->assertSame(1, $moved['bw_colour_formulas']);

        $card = app(BeautyProfileCard::class)->card($drop, $this->owner);
        $this->assertSame($keep, $card['customer']['id'], 'the merged profile opens the kept one');
        $this->assertFalse($card['sensitive']['locked']);
        $this->assertStringContainsString('PPD', (string) $card['sensitive']['allergies']);
        $this->assertStringContainsString('Latex', (string) $card['sensitive']['allergies'], 'the merged allergy is not lost');
        $this->assertSame('2026-06-01', $card['sensitive']['patch_test_on'], 'the newer patch test wins');
        $this->assertSame('positive', $card['sensitive']['patch_test_result']);
        $this->assertSame('pregnant', $card['sensitive']['note'], 'an empty field takes the other profile\'s value');
        $this->assertSame('quiet chair', $card['preferences'], 'the kept profile\'s value stays');
        $this->assertCount(1, $card['formulas'], 'the colour history moved');
    }

    public function test_the_same_allergy_is_written_once_and_a_lone_profile_simply_moves(): void
    {
        $lookup = app(CustomerByPhone::class);
        $companyId = (int) CompanyContext::id();
        $keep = $lookup->forPhone($companyId, '01719000633', 'Mitu', $this->branch);
        $drop = $lookup->forPhone($companyId, '01819000644', 'Mitu 2', $this->branch);
        CustomerProfile::query()->create(['customer_id' => $keep, 'allergies' => 'Nickel, PPD']);
        CustomerProfile::query()->create(['customer_id' => $drop, 'allergies' => 'ppd']);

        app(CustomerProfiles::class)->merge($keep, $drop, $this->owner, 'same guest');
        $this->assertSame('Nickel, PPD', CustomerProfile::query()->where('customer_id', $keep)->value('allergies'));

        $other = $lookup->forPhone($companyId, '01919000655', 'Mitu 3', $this->branch);
        $alone = $lookup->forPhone($companyId, '01519000666', 'Mitu 4', $this->branch);
        CustomerProfile::query()->create(['customer_id' => $alone, 'allergies' => 'Henna']);

        app(CustomerProfiles::class)->merge($other, $alone, $this->owner, 'same guest');
        $this->assertSame('Henna', CustomerProfile::query()->where('customer_id', $other)->value('allergies'));
    }

    public function test_a_service_the_package_does_not_hold_is_not_covered_instead_of_an_error(): void
    {
        $customer = app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), '01719000677', 'Rina', $this->branch);
        $plan = PackagePlan::query()->create(['name_en' => 'Facial x2', 'price' => '2000', 'lines' => ['10' => 2]]);
        $package = Package::query()->create(['plan_id' => $plan->id, 'customer_id' => $customer, 'sold_branch_id' => $this->branch,
            'price' => '2000', 'units_total' => 2, 'units_left' => 2, 'lines' => ['10' => 2], 'starts_on' => now()->toDateString()]);

        $store = app(BeautyPrepaidStore::class);
        $holding = $store->lockHolding(Holding::PACKAGE, (int) $package->id);

        $this->assertTrue($store->covers($holding, 10));
        $this->assertFalse($store->covers($holding, 99));
        $this->assertFalse($store->covers($holding, null));
    }
}
