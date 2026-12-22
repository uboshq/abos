<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ লগইনের পরে নিজের শাখায় শুরু, "সব শাখা" নয়; টিক দিলে আগের মতো (মালিক, ২২ ডিসেম্বর ২০২৬; SAP/D365/NetSuite/Odoo)।
 */
final class APersonStartsInTheirOwnBranchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->owner->forceFill(['current_company_id' => $company->id, 'view_all_branches' => true])->save();
    }

    public function test_login_lands_in_the_own_branch(): void
    {
        event(new Login('web', $this->owner, false));

        $fresh = $this->owner->fresh();
        $this->assertFalse((bool) $fresh->view_all_branches, '⛔ লগইনের পরে "সব শাখা" রয়ে গেল');
        $this->assertNotNull($fresh->current_branch_id, '⛔ নিজের শাখা বসল না');
    }

    public function test_the_tick_keeps_all_branches_at_login(): void
    {
        $this->actingAs($this->owner)->post(route('branch.start_all'), ['on' => 1])->assertRedirect();
        $this->assertTrue((bool) $this->owner->fresh()->start_all_branches);

        $this->owner->fresh()->forceFill(['view_all_branches' => true])->save();
        event(new Login('web', $this->owner->fresh(), false));

        $this->assertTrue((bool) $this->owner->fresh()->view_all_branches, '⛔ টিক দেওয়া সত্ত্বেও "সব শাখা" থেকে নামল');
    }
}
