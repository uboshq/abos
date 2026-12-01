<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\TeamMember;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * বিক্রয় দল — সেলস ইন্টেলিজেন্স ধাপ ২ (নমুনা "এলাকা ও দল", মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - তালিকা খোলে, পদ আর উপরওয়ালা দেখায়; নিচের পট্টিতে পদ ধরে গোনা; মেনু আর "শীঘ্রই আসছে"-তে যায় না।
 * - উপরওয়ালা কড়াভাবে উঁচু পদের — সমান বা নিচু ফেরত; DSM আর DDSM একই ধাপ।
 * - কেউ নিজের বা নিজের অধীনের কারো অধীনে নন; অধীনে সমান/উঁচু হয়ে যাবে এমন কেউ থাকলে পদ নামে না।
 * - কোড কোম্পানিতে একটাই; লগইন ঐচ্ছিক, একজন ব্যবহারকারী একজন সদস্যের, আর কেবল এই কোম্পানির ব্যবহারকারী।
 * - চাবি ছাড়া কেউ দেখেন না, বদলাতে পারেন না।
 */
final class TheSalesTeamReportsOnlyUpwardsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_the_list_opens_and_counts_by_position(): void
    {
        [$rsm, $am] = $this->aChain();
        TeamMember::query()->create(['code' => 'T-101', 'name' => 'আরিফ হোসেন', 'position' => 'sr', 'reports_to_id' => $am->id]);

        $page = $this->get(route('sales_intel.team.index'))->assertOk()
            ->assertSee('T-101')->assertSee('আরিফ হোসেন')->assertSee('জাহিদ হাসান')
            // ⭐ মূল ক্রম পদ ধরে, উঁচু আগে (নমুনা) — নামের ক্রমে হলে SR আগে আসত
            ->assertSeeInOrder(['T-031', 'T-041', 'T-101']);

        $counts = collect($page->viewData('positionCounts'))->pluck('value', 'label')->all();
        $this->assertSame(['RSM' => '1', 'AM' => '1', 'SR' => '1'], $counts, '⛔ নিচের পট্টির পদ-গোনা ভুল');

        $this->get('/sales-intel/team')->assertDontSee('শীঘ্রই আসছে');
    }

    public function test_a_member_is_saved_under_a_higher_position_with_an_optional_login(): void
    {
        [, $am] = $this->aChain();

        $this->post(route('sales_intel.team.store'), [
            'code' => 'T-104', 'name' => 'নাঈম ইসলাম', 'position' => 'sr', 'reports_to_id' => $am->id,
            'joined_on' => '2026-12-01', 'is_active' => '1',
        ])->assertRedirect(route('sales_intel.team.index'));

        $saved = TeamMember::query()->where('code', 'T-104')->firstOrFail();
        $this->assertSame($am->id, $saved->reports_to_id);
        $this->assertNull($saved->user_id, '⛔ লগইন ঐচ্ছিক — খালি থাকার কথা');

        // ⓘ DSM-এর উপরে DDSM নয় (একই ধাপ), NSM চলে
        $dsm = TeamMember::query()->create(['code' => 'T-021', 'name' => 'ডি', 'position' => 'dsm']);
        $this->post(route('sales_intel.team.store'), ['code' => 'T-022', 'name' => 'ডিডি', 'position' => 'ddsm', 'reports_to_id' => $dsm->id])
            ->assertSessionHasErrors('reports_to_id');
    }

    public function test_an_equal_or_lower_boss_is_refused(): void
    {
        [$rsm, $am] = $this->aChain();

        $this->post(route('sales_intel.team.store'), ['code' => 'T-X', 'name' => 'X', 'position' => 'am', 'reports_to_id' => $am->id])
            ->assertSessionHasErrors('reports_to_id');
        $this->post(route('sales_intel.team.store'), ['code' => 'T-Y', 'name' => 'Y', 'position' => 'rsm', 'reports_to_id' => $am->id])
            ->assertSessionHasErrors('reports_to_id');

        $this->assertFalse(TeamMember::query()->whereIn('code', ['T-X', 'T-Y'])->exists(), '⛔ নিচু উপরওয়ালার অধীনে সদস্য বসে গেল');
    }

    public function test_nobody_reports_to_their_own_report_and_a_boss_with_reports_keeps_the_rank(): void
    {
        [$rsm, $am] = $this->aChain();
        $nsm = TeamMember::query()->create(['code' => 'T-010', 'name' => 'এন', 'position' => 'nsm']);
        $rsm->forceFill(['reports_to_id' => $nsm->id])->save();

        // ⛔ NSM-কে নিজের অধীনের RSM-এর নিচে — পদ GM করেও নয়
        $this->put(route('sales_intel.team.update', $nsm), ['code' => 'T-010', 'name' => 'এন', 'position' => 'nsm', 'reports_to_id' => $rsm->id])
            ->assertSessionHasErrors('reports_to_id');

        // ⛔ RSM-কে AM বানালে তার অধীনের AM সমান হয়ে যেত
        $this->put(route('sales_intel.team.update', $rsm), ['code' => $rsm->code, 'name' => $rsm->name, 'position' => 'am', 'reports_to_id' => $nsm->id])
            ->assertSessionHasErrors('position');
        $this->assertSame('rsm', $rsm->fresh()?->position);
    }

    public function test_the_code_is_unique_and_a_login_belongs_to_one_member_of_this_company(): void
    {
        [$rsm, $am] = $this->aChain();

        $this->post(route('sales_intel.team.store'), ['code' => $am->code, 'name' => 'আবার', 'position' => 'sr'])
            ->assertSessionHasErrors('code');

        $am->forceFill(['user_id' => $this->owner->id])->save();
        $this->post(route('sales_intel.team.store'), ['code' => 'T-201', 'name' => 'দুই', 'position' => 'sr', 'user_id' => $this->owner->id])
            ->assertSessionHasErrors('user_id');

        $stranger = User::factory()->create();
        $this->post(route('sales_intel.team.store'), ['code' => 'T-202', 'name' => 'তিন', 'position' => 'sr', 'user_id' => $stranger->id])
            ->assertSessionHasErrors('user_id');
    }

    public function test_someone_without_the_key_can_neither_see_nor_change(): void
    {
        [, $am] = $this->aChain();
        $stranger = User::factory()->create();
        $stranger->companies()->attach($this->company->id, ['is_active' => true]);

        $this->actingAs($stranger);
        $this->get(route('sales_intel.team.index'))->assertForbidden();
        $this->put(route('sales_intel.team.update', $am), ['code' => $am->code, 'name' => 'হ্যাক', 'position' => 'am'])->assertForbidden();
        $this->assertSame('জাহিদ হাসান', $am->fresh()?->name);
    }

    /** @return list<TeamMember> RSM, তার অধীনে AM */
    private function aChain(): array
    {
        $rsm = TeamMember::query()->create(['code' => 'T-031', 'name' => 'সাইফুল ইসলাম', 'position' => 'rsm']);
        $am = TeamMember::query()->create(['code' => 'T-041', 'name' => 'জাহিদ হাসান', 'position' => 'am', 'reports_to_id' => $rsm->id]);

        return [$rsm, $am];
    }
}
