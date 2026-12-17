<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\DuplicateDismissal;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ লিডের পাতায় CRM (১৭ ডিসেম্বর ২০২৬): স্কোর, "একই মানুষ হতে পারে", দুই লিড এক করা আর "আলাদা" বলা।
 * ⛔ বিক্রয়কর্মী অন্যের লিড তালিকায় দেখেন না, আর এক করতে পারেন না (কেবল sales.lead.manage)।
 */
final class TheLeadPageKnowsItsScoreAndItsTwinTest extends TestCase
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

    private function lead(string $name, string $phone, ?User $by = null): Lead
    {
        $by ??= $this->owner;

        return app(LeadService::class)->create(['name' => $name, 'phone' => $phone, 'source' => 'other', 'status' => Lead::NEW, 'owner_user_id' => $by->id], $by);
    }

    public function test_the_page_shows_the_twin_and_the_manager_merges_it_into_this_one(): void
    {
        $keep = $this->lead('Rahim Store', '01711000555');
        $drop = $this->lead('Rahim Stores', '+8801711000555');

        $this->get(route('sales.lead.show', $keep->id))->assertOk()
            ->assertSee(__('crm::lead.score'))->assertSee(__('crm::lead.maybe_same'))->assertSee($drop->document_no);

        $this->post(route('crm.lead.merge', [$keep->id, $drop->id]))->assertRedirect(route('sales.lead.show', $keep->id));
        $this->assertSame(Lead::LOST, $drop->fresh()->status);
        $this->assertStringContainsString((string) $keep->document_no, (string) $drop->fresh()->lost_reason);
    }

    public function test_not_the_same_is_remembered_and_a_salesperson_neither_sees_another_s_lead_nor_merges(): void
    {
        $keep = $this->lead('Karim Traders', '01811000666');
        $twin = $this->lead('Karim Trading', '01811000666');
        $this->post(route('crm.lead.dismiss', [$keep->id, $twin->id]))->assertRedirect();
        $this->assertSame(1, DuplicateDismissal::query()->count());
        $this->get(route('sales.lead.show', $keep->id))->assertOk()->assertDontSee(__('crm::lead.maybe_same'));

        $seller = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id, 'view_all_branches' => false]);
        $seller->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('sales.lead.view', 'web');
        $seller->givePermissionTo('sales.lead.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $seller = $seller->fresh();

        $mine = $this->lead('Selim Mart', '01911000777', $seller);
        $theirs = $this->lead('Selim Mart 2', '01911000777');

        $this->actingAs($seller);
        $this->get(route('sales.lead.show', $mine->id))->assertOk()->assertDontSee((string) $theirs->document_no);
        $this->post(route('crm.lead.merge', [$mine->id, $theirs->id]))->assertForbidden();
        $this->post(route('crm.lead.dismiss', [$mine->id, $theirs->id]))->assertNotFound();
        $this->assertSame(Lead::NEW, $theirs->fresh()->status);
    }
}
