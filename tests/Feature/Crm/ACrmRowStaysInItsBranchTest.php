<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\SharedDoc;
use App\Modules\Crm\Models\Survey;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ মালিকের নিয়ম: এক শাখার CRM সারি অন্য শাখার মানুষ দেখে না, ছোঁয় না (Service Mgt-এর রিভিউ, ১৯ ডিসেম্বর)।
 *
 * ⓘ যা ধরে: চ্যাট উইজেটের তালিকা আর গোনা, সার্ভের কম নম্বর আর NPS, সুযোগে অন্য শাখার মানুষ জোড়া,
 *   অন্য শাখার শেয়ার করা কাগজ বন্ধ করা — সব শাখার দেয়ালের ভেতরে।
 */
final class ACrmRowStaysInItsBranchTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private int $main;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->main = (int) $this->company->defaultBranch()?->id;
        $this->other = (int) (Branch::query()->where('company_id', $this->company->id)->where('id', '!=', $this->main)->value('id')
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-OTHER', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        CompanyContext::set($this->company->id, $this->main);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    /** @param list<string> $keys */
    private function rep(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->main, 'view_all_branches' => false]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $user->id,
            'scope_type' => UserDataScope::BRANCH, 'scope_id' => $this->main, 'created_by' => $this->owner->id]);
        app(DataScope::class)->forget();

        return $user->fresh();
    }

    public function test_chat_widgets_of_another_branch_are_not_listed_or_counted(): void
    {
        foreach ([[$this->main, 'Here Widget'], [$this->other, 'Far Widget']] as [$branch, $name]) {
            ChatWidget::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $branch, 'name' => $name,
                'token' => Str::random(40), 'origins' => 'https://shop.example.com', 'is_active' => true]);
        }

        $this->actingAs($this->rep(['crm.chat.manage']))->get(route('crm.chat.index'))->assertOk()
            ->assertSee('Here Widget')->assertDontSee('Far Widget');
        $this->assertSame(1, ChatWidget::query()->count());
    }

    public function test_low_scores_and_nps_keep_to_the_branch(): void
    {
        foreach ([[$this->main, 10, 'Here was fine'], [$this->other, 1, 'Far was awful']] as [$branch, $score, $comment]) {
            Survey::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $branch, 'kind' => 'nps',
                'status' => 'answered', 'answered_at' => now(), 'score' => $score, 'comment' => $comment, 'token' => Str::random(40)]);
        }

        $this->actingAs($this->rep(['crm.survey.view']))->get(route('crm.survey.index'))->assertOk()->assertDontSee('Far was awful');
        $nps = app(\App\Modules\Crm\Services\Surveys::class)->nps($this->company->id, now()->toImmutable()->startOfMonth(), now()->toImmutable()->endOfMonth());
        $this->assertSame(1, $nps['answers']);
        $this->assertSame(100, $nps['nps']);
    }

    public function test_a_person_of_another_branch_cannot_be_put_on_a_deal_and_a_far_paper_cannot_be_revoked(): void
    {
        /* ⓘ কাগজের চাবিসহ — চাবি না থাকলে দরজা ৪০৩ বলে, শাখার দেয়াল (৪০৪) পর্যন্ত যাওয়াই হয় না (rt21v2) */
        $rep = $this->rep(['crm.contact.view', 'crm.contact.manage', 'customer.view', 'crm.doc.share']);
        $customer = Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->firstOrFail();
        $far = Contact::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $this->other,
            'customer_id' => $customer->id, 'name' => 'Far Person']);
        $stage = DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'code' => 'BW-OPEN', 'name_en' => 'BW open', 'probability' => 30,
            'is_won' => false, 'is_lost' => false, 'is_active' => true, 'sort_order' => 91, 'created_at' => now(), 'updated_at' => now()]);
        $deal = DB::table('sal_opportunities')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-BW1',
            'title' => 'Wall deal', 'stage_id' => $stage, 'estimated_value' => '100', 'probability' => 30, 'customer_id' => $customer->id,
            'salesperson_user_id' => $rep->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($rep)->post(route('crm.contact.role', $deal), ['contact_id' => $far->id, 'role' => 'influencer'])->assertNotFound();
        $this->assertSame(0, DB::table('crm_deal_contacts')->where('opportunity_id', $deal)->count());

        $doc = SharedDoc::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $this->other, 'title' => 'Far paper',
            'token_hash' => hash('sha256', 'far'), 'expires_at' => now()->addDay(), 'created_by' => $rep->id]);
        $this->post(route('crm.doc.revoke', $doc->id))->assertNotFound();
        $this->assertNull(SharedDoc::query()->withoutGlobalScopes()->whereKey($doc->id)->value('revoked_at'));
    }
}
