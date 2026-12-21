<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\SalesHandover;
use App\Core\Services\NoSalesHandover;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Services\Activities;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৬ — একজনের খোলা লিড আর সুযোগ একসাথে আরেকজনের হাতে ([[HandoverController]], [[SalesHandover]])।
 *
 * ⓘ যা ধরে: খোলাগুলোই সরে (হারানো লিড আর জেতা সুযোগ থাকে); সেই লিডের খোলা কাজও সরে; নতুন মানুষ খবর পান;
 *   যে মানুষ সুযোগ রাখতে পারেন না তাঁকে দেওয়া যায় না; বিক্রয় বন্ধ হলে পাতা বলে দেয়।
 */
final class OnePersonsWorkMovesToAnotherTest extends TestCase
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
        Permission::findOrCreate('crm.handover.manage', 'web');
        $this->owner->givePermissionTo('crm.handover.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function deal(int $salesperson, bool $won, string $no): int
    {
        $stage = DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'code' => 'HO-'.$no, 'name_en' => 'HO '.$no,
            'probability' => $won ? 100 : 30, 'is_won' => $won, 'is_lost' => false, 'is_active' => true, 'sort_order' => 95, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('sal_opportunities')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-'.$no,
            'title' => 'Deal '.$no, 'stage_id' => $stage, 'estimated_value' => '100', 'probability' => 30, 'salesperson_user_id' => $salesperson,
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_only_open_work_moves_with_its_activities_and_the_new_person_hears(): void
    {
        $leaver = $this->person(['sales.lead.view', 'sales.opportunity.view']);
        $taker = $this->person(['sales.lead.view', 'sales.opportunity.view']);
        $open = app(LeadService::class)->create(['name' => 'Open Lead', 'source' => 'other', 'status' => Lead::NEW, 'owner_user_id' => $leaver->id], $this->owner);
        $lost = app(LeadService::class)->create(['name' => 'Lost Lead', 'source' => 'other', 'status' => Lead::NEW, 'owner_user_id' => $leaver->id], $this->owner);
        DB::table('sal_leads')->where('id', $lost->id)->update(['status' => Lead::LOST]);
        $openDeal = $this->deal($leaver->id, false, 'HO1');
        $wonDeal = $this->deal($leaver->id, true, 'HO2');
        $task = app(Activities::class)->schedule(['kind' => 'todo', 'subject' => 'Call back', 'owner_user_id' => $leaver->id,
            'lead_id' => $open->id, 'due_at' => CarbonImmutable::now()->addDay()], $this->owner->id);
        // ⓘ চলে যাওয়া কর্মী — কাজ বসানোর পরে নিষ্ক্রিয়
        DB::table('users')->where('id', $leaver->id)->update(['is_active' => false]);

        $this->get(route('crm.handover.index', ['from' => $leaver->id]))->assertOk()->assertSee(__('crm::handover.open_leads'));
        $this->post(route('crm.handover.store'), ['from_user_id' => $leaver->id, 'to_user_id' => $taker->id, 'leads' => 1, 'deals' => 1])
            ->assertSessionHasNoErrors()->assertSessionHas('saved', __('crm::handover.done', ['leads' => 1, 'deals' => 1, 'activities' => 1]));

        $this->assertSame($taker->id, (int) DB::table('sal_leads')->where('id', $open->id)->value('owner_user_id'));
        $this->assertSame($leaver->id, (int) DB::table('sal_leads')->where('id', $lost->id)->value('owner_user_id'));
        $this->assertSame($taker->id, (int) DB::table('sal_opportunities')->where('id', $openDeal)->value('salesperson_user_id'));
        $this->assertSame($leaver->id, (int) DB::table('sal_opportunities')->where('id', $wonDeal)->value('salesperson_user_id'));
        $this->assertSame($taker->id, (int) Activity::query()->whereKey($task->id)->value('owner_user_id'));
        $this->assertSame(1, Notification::query()->where('user_id', $taker->id)->where('type', 'crm.handover')->count());
    }

    /** ⛔ নতুন মানুষের শাখার নাগালের বাইরের লিড সরে না, গোনা হয় "থেকে গেল"-এ — নাগালের ভেতরেরটা সরে (rt21v2-এর পরে) */
    public function test_a_lead_outside_the_new_persons_branches_stays_and_one_inside_moves(): void
    {
        $leaver = $this->person(['sales.lead.view']);
        $taker = $this->person(['sales.lead.view']);
        $home = (int) $this->company->defaultBranch()?->id;
        $away = Branch::query()->create(['company_id' => $this->company->id, 'code' => 'HO-AWAY', 'name_en' => 'Away branch', 'is_active' => true]);
        UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $taker->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $home]);

        $near = app(LeadService::class)->create(['name' => 'Near Lead', 'source' => 'other', 'owner_user_id' => $leaver->id], $this->owner);
        $far = app(LeadService::class)->create(['name' => 'Far Lead', 'source' => 'other', 'owner_user_id' => $leaver->id], $this->owner);
        DB::table('sal_leads')->where('id', $far->id)->update(['branch_id' => $away->id]);

        $this->post(route('crm.handover.store'), ['from_user_id' => $leaver->id, 'to_user_id' => $taker->id, 'leads' => 1])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('saved', __('crm::handover.done', ['leads' => 1, 'deals' => 0, 'activities' => 0]).' '.__('crm::handover.skipped', ['n' => 1]));

        $this->assertSame($taker->id, (int) DB::table('sal_leads')->where('id', $near->id)->value('owner_user_id'));
        $this->assertSame($leaver->id, (int) DB::table('sal_leads')->where('id', $far->id)->value('owner_user_id'), '⛔ নাগালের বাইরের লিড সরে গেল');
    }

    public function test_someone_who_cannot_hold_deals_is_refused_and_nothing_moves(): void
    {
        $leaver = $this->person(['sales.lead.view', 'sales.opportunity.view']);
        $leadsOnly = $this->person(['sales.lead.view']);
        $deal = $this->deal($leaver->id, false, 'HO3');

        $this->post(route('crm.handover.store'), ['from_user_id' => $leaver->id, 'to_user_id' => $leadsOnly->id, 'leads' => 1, 'deals' => 1])
            ->assertSessionHasErrors('to_user_id');
        $this->assertSame($leaver->id, (int) DB::table('sal_opportunities')->where('id', $deal)->value('salesperson_user_id'));
    }

    public function test_with_sales_off_the_page_says_so(): void
    {
        $this->app->instance(SalesHandover::class, new NoSalesHandover);
        $leaver = $this->person(['sales.lead.view']);

        $this->get(route('crm.handover.index', ['from' => $leaver->id]))->assertOk()->assertSee(__('crm::handover.sales_off'));
    }
}
