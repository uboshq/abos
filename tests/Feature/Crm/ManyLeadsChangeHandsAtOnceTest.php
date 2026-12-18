<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৪ — লিড আর সুযোগ একসাথে বদলানো ([[BulkChangeController]], [[PipelineBulk]])।
 *
 * ⛔ যা ধরে: টিক দেওয়া লিডের মালিক আর অবস্থা বদলায়; হারানোয় কারণ না দিলে সেই সারি বাদ, কারণসহ, বাকিগুলো চলে; "মেলা সব"
 *   সার্ভারে আবার খোঁজে; সুযোগের বিক্রয়কর্মী বদলায়; চাবি ছাড়া পাতা বন্ধ।
 */
final class ManyLeadsChangeHandsAtOnceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $colleague;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->colleague = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch]);
        $this->colleague->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('crm.bulk.change', 'web');
        $this->owner->givePermissionTo('crm.bulk.change');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    private function lead(string $name): Lead
    {
        return app(LeadService::class)->create(['name' => $name, 'phone' => '0171'.random_int(1000000, 9999999), 'source' => 'other',
            'status' => Lead::NEW, 'owner_user_id' => $this->owner->id, 'branch_id' => $this->branch], $this->owner);
    }

    public function test_ticked_leads_change_hands_and_a_row_that_cannot_is_listed(): void
    {
        $a = $this->lead('Bulk A');
        $b = $this->lead('Bulk B');
        $c = $this->lead('Bulk C');

        $this->get(route('crm.bulk.index', ['f_q' => 'Bulk']))->assertOk()->assertSee($a->document_no)->assertSee($c->document_no);

        $this->post(route('crm.bulk.apply'), ['tab' => 'leads', 'ids' => [$a->id, $b->id], 'owner_user_id' => $this->colleague->id, 'status' => 'contacted'])
            ->assertSessionHasNoErrors()->assertSessionHas('saved');
        $this->assertSame([(int) $this->colleague->id, 'contacted'], [(int) $a->fresh()?->owner_user_id, (string) $a->fresh()?->status]);
        $this->assertSame((int) $this->owner->id, (int) $c->fresh()?->owner_user_id);

        /* ⓘ হারানোয় কারণ নেই — প্রতিটা সারি বাদ, কারণসহ; কিছুই বদলায় না */
        $this->post(route('crm.bulk.apply'), ['tab' => 'leads', 'ids' => [$c->id], 'status' => 'lost'])->assertSessionHas('skipped');
        $this->assertSame(Lead::NEW, $c->fresh()?->status);

        /* ⓘ "মেলা সব" — সার্ভার একই ছাঁকনিতে খোঁজে */
        $this->post(route('crm.bulk.apply'), ['tab' => 'leads', 'all' => 1, 'f_q' => 'Bulk', 'source' => 'referral'])->assertSessionHasNoErrors();
        $this->assertSame(3, Lead::query()->where('name', 'like', 'Bulk %')->where('source', 'referral')->count());

        /* ⓘ কিছু না বাছলে বা কিছু না বদলালে ফেরে */
        $this->post(route('crm.bulk.apply'), ['tab' => 'leads', 'ids' => [], 'status' => 'contacted'])->assertSessionHasErrors('ids');
        $this->post(route('crm.bulk.apply'), ['tab' => 'leads', 'ids' => [$a->id]])->assertSessionHasErrors('status');
    }

    public function test_open_deals_go_to_another_salesperson(): void
    {
        $stage = DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'code' => 'BK1', 'name_en' => 'Bulk stage',
            'probability' => 40, 'is_won' => false, 'is_lost' => false, 'is_active' => true, 'sort_order' => 95, 'created_at' => now(), 'updated_at' => now()]);
        $deal = DB::table('sal_opportunities')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-BK1',
            'title' => 'Bulk deal', 'stage_id' => $stage, 'estimated_value' => '500.00', 'probability' => 40, 'salesperson_user_id' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now()]);

        $this->get(route('crm.bulk.index', ['tab' => 'deals']))->assertOk()->assertSee('OP-BK1');
        $this->post(route('crm.bulk.apply'), ['tab' => 'deals', 'ids' => [$deal]])->assertSessionHasErrors('owner_user_id');
        $this->post(route('crm.bulk.apply'), ['tab' => 'deals', 'ids' => [$deal], 'owner_user_id' => $this->colleague->id])->assertSessionHasNoErrors();

        $this->assertSame((int) $this->colleague->id, (int) DB::table('sal_opportunities')->where('id', $deal)->value('salesperson_user_id'));
    }

    /* ⛔ রিভিউ (abos-64) ১ — একার ফর্মের মতোই: সুযোগ সামলানোর চাবি ছাড়া বাল্কে বিক্রয়কর্মী বদলায় না */
    public function test_a_deal_changes_salesperson_in_bulk_only_with_the_deal_manage_key(): void
    {
        $stage = DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'code' => 'BK2', 'name_en' => 'Bulk stage 2',
            'probability' => 40, 'is_won' => false, 'is_lost' => false, 'is_active' => true, 'sort_order' => 96, 'created_at' => now(), 'updated_at' => now()]);
        $deal = DB::table('sal_opportunities')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-BK2',
            'title' => 'Own deal', 'stage_id' => $stage, 'estimated_value' => '500.00', 'probability' => 40, 'salesperson_user_id' => $this->colleague->id,
            'created_at' => now(), 'updated_at' => now()]);
        Permission::findOrCreate('sales.opportunity.view', 'web');
        $this->colleague->givePermissionTo(['crm.bulk.change', 'sales.opportunity.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->colleague->fresh())->post(route('crm.bulk.apply'), ['tab' => 'deals', 'ids' => [$deal], 'owner_user_id' => $this->owner->id])
            ->assertSessionHasErrors('owner_user_id');
        $this->assertSame((int) $this->colleague->id, (int) DB::table('sal_opportunities')->where('id', $deal)->value('salesperson_user_id'));
    }

    /* ⛔ রিভিউ ২ — হাতে পাঠানো id-তে জেতা বা হারানো সুযোগ বাদ যায়, কারণসহ */
    public function test_a_won_or_lost_deal_sent_by_hand_is_skipped(): void
    {
        $ids = [];
        foreach ([['BKW', true, false], ['BKL', false, true]] as [$code, $won, $lost]) {
            $stage = DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'code' => $code, 'name_en' => $code,
                'probability' => $won ? 100 : 0, 'is_won' => $won, 'is_lost' => $lost, 'is_active' => true, 'sort_order' => 97, 'created_at' => now(), 'updated_at' => now()]);
            $ids[] = DB::table('sal_opportunities')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-'.$code,
                'title' => 'Closed '.$code, 'stage_id' => $stage, 'estimated_value' => '700.00', 'probability' => 0, 'salesperson_user_id' => $this->owner->id,
                'created_at' => now(), 'updated_at' => now()]);
        }

        $this->post(route('crm.bulk.apply'), ['tab' => 'deals', 'ids' => $ids, 'owner_user_id' => $this->colleague->id])->assertSessionHas('skipped');
        $this->assertSame(2, DB::table('sal_opportunities')->whereIn('id', $ids)->where('salesperson_user_id', $this->owner->id)->count());
    }

    public function test_the_page_needs_its_key(): void
    {
        $this->actingAs($this->colleague)->get(route('crm.bulk.index'))->assertForbidden();
    }
}
