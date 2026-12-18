<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\DealContact;
use App\Modules\Customer\Models\Customer;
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
 * ⭐ CRM তৃতীয় ফাঁক ১১ — গ্রাহক আর লিডের মানুষেরা, সুযোগে তাঁদের ভূমিকা ([[Contacts]], [[ContactController]])।
 *
 * ⓘ যা ধরে: এক গ্রাহকের অনেক মানুষ, প্রধান একজনই; একই রেকর্ডে একই ফোন দুবার নয়; তালিকায় মোট;
 *   লিড গ্রাহক হলে লিডের মানুষ গ্রাহকের পাতায়; সুযোগে ভূমিকা কেবল সেই সুযোগের গ্রাহক বা লিডের মানুষকে;
 *   যে লিড দেখা যায় না তার মানুষও দেখা যায় না।
 */
final class ACustomerHasMoreThanOnePersonTest extends TestCase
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
        foreach (['crm.contact.view', 'crm.contact.manage'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->owner->givePermissionTo(['crm.contact.view', 'crm.contact.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    public function test_many_people_one_main_no_same_phone_twice_and_the_list_counts(): void
    {
        $customer = Customer::query()->inViewedBranch()->firstOrFail();
        $add = fn (array $fields) => $this->post(route('crm.contact.store'), ['type' => 'customer', 'id' => $customer->id, ...$fields]);

        $add(['name' => 'Rina Akter', 'job_title' => 'Purchase officer', 'phone' => '01711-000111'])->assertSessionHasNoErrors();
        $add(['name' => 'Kamal Hossain', 'job_title' => 'Owner', 'phone' => '01811000222', 'email' => 'kamal@example.com', 'is_primary' => 1])->assertSessionHasNoErrors();
        $add(['name' => 'Someone Else', 'phone' => '+8801711000111'])->assertSessionHasErrors('name');

        $this->assertSame(2, Contact::query()->where('customer_id', $customer->id)->count());
        $this->assertSame(['Kamal Hossain'], Contact::query()->where('customer_id', $customer->id)->where('is_primary', true)->pluck('name')->all());

        $this->get(route('customer.show', $customer->id))->assertOk()->assertSee('Rina Akter')->assertSee('Purchase officer');
        $this->get(route('crm.contact.index', ['q' => 'kamal']))->assertOk()->assertSee('Kamal Hossain')->assertDontSee('Rina Akter');
    }

    public function test_a_leads_people_follow_it_to_the_customer_and_a_deal_takes_only_its_own_people(): void
    {
        $lead = app(LeadService::class)->create(['name' => 'Bengal Traders', 'phone' => '01911000333', 'source' => 'other', 'status' => Lead::NEW, 'owner_user_id' => $this->owner->id], $this->owner);
        $this->post(route('crm.contact.store'), ['type' => 'lead', 'id' => $lead->id, 'name' => 'Lead Person', 'phone' => '01911000444'])->assertSessionHasNoErrors();
        $customer = Customer::query()->inViewedBranch()->firstOrFail();
        DB::table('sal_leads')->where('id', $lead->id)->update(['customer_id' => $customer->id]);
        $this->get(route('customer.show', $customer->id))->assertOk()->assertSee('Lead Person');

        $stranger = Contact::query()->create(['company_id' => $this->company->id, 'customer_id' => Customer::query()->inViewedBranch()->whereKeyNot($customer->id)->firstOrFail()->id, 'name' => 'Stranger']);
        $stage = DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'code' => 'CT-OPEN', 'name_en' => 'CT open', 'probability' => 30,
            'is_won' => false, 'is_lost' => false, 'is_active' => true, 'sort_order' => 90, 'created_at' => now(), 'updated_at' => now()]);
        $deal = DB::table('sal_opportunities')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-CT1',
            'title' => 'Contact deal', 'stage_id' => $stage, 'estimated_value' => '100', 'probability' => 30, 'customer_id' => $customer->id,
            'salesperson_user_id' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $person = Contact::query()->where('name', 'Lead Person')->firstOrFail();

        $this->post(route('crm.contact.role', $deal), ['contact_id' => $person->id, 'role' => 'decision_maker', 'is_primary' => 1])->assertSessionHasNoErrors();
        $this->post(route('crm.contact.role', $deal), ['contact_id' => $stranger->id, 'role' => 'influencer'])->assertSessionHasErrors('name');
        $this->assertSame(1, DealContact::query()->where('opportunity_id', $deal)->count());
        $this->get(route('sales.opportunity.show', $deal))->assertOk()->assertSee('Lead Person')->assertSee(__('crm::contact.roles.decision_maker'));
    }

    public function test_people_of_a_lead_you_cannot_see_stay_hidden(): void
    {
        $lead = app(LeadService::class)->create(['name' => 'Owner lead', 'phone' => '01611000555', 'source' => 'other', 'status' => Lead::NEW, 'owner_user_id' => $this->owner->id], $this->owner);
        Contact::query()->create(['company_id' => $this->company->id, 'lead_id' => $lead->id, 'name' => 'Hidden Person']);

        $seller = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id]);
        $seller->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('sales.lead.view', 'web');
        $seller->givePermissionTo(['crm.contact.view', 'sales.lead.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($seller->fresh())->get(route('crm.contact.index'))->assertOk()->assertDontSee('Hidden Person');
        $this->get(route('crm.contact.edit', Contact::query()->where('name', 'Hidden Person')->value('id')))->assertForbidden();
    }
}
