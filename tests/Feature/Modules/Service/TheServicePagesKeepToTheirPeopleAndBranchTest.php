<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Loaner;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — Service পাতাগুলোর ফাঁক: খালি অবস্থা, অনুমতি, শাখা ধরে ছাঁকা (CO-র তালিকা)।
 *
 * ⓘ যা ধরে:
 *   · প্রতিটা তালিকা-পাতা খালি কোম্পানিতেও খোলে, আর খালি হলে নিজের "কিছু নেই" কথাটা বলে — ভাঙা টেবিল নয়;
 *   · সার্ভিসের কোনো চাবি নেই এমন মানুষ একটা পাতাও খুলতে পারেন না (৪০৩);
 *   · হেডারে একটা শাখা বাছলে কাজ, অনলাইনের অনুরোধ আর লোনার ফোন কেবল সেই শাখার — "সব শাখা"-তে সবগুলো।
 */
final class TheServicePagesKeepToTheirPeopleAndBranchTest extends TestCase
{
    use RefreshDatabase;

    /** ⓘ তালিকা-পাতা → খালি হলে যে কথা বলে (null = কেবল খোলে) */
    private const PAGES = [
        'service.job.index' => 'service::message.no_jobs',
        'service.booking.index' => 'service::message.no_bookings',
        'service.board' => null,
        'service.rma.index' => 'service::message.no_rma',
        'service.claim.index' => 'service::message.no_claims',
        'service.parts.index' => 'service::message.no_parts',
        'service.abandoned.index' => 'service::message.no_abandoned',
        'service.field.index' => 'service::message.no_field_visits',
        'service.contract.index' => 'service::message.no_contracts',
        'service.contract.visits' => 'service::message.no_visits',
        'service.loaner.index' => 'service::message.no_loaners',
        'service.trip.index' => 'service::message.no_trips',
        'service.price.index' => 'service::message.no_prices',
        'service.technician.index' => 'service::message.no_technicians',
        'service.report.index' => null,
        'service.report.day' => 'service::field.eod_none', // ⭐ ফাঁক ৮৯
        'service.settings' => null,
    ];

    private Company $company;

    private User $owner;

    private int $here;

    private int $away;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->here);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('service.enabled', true);
        $this->away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'SV-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;
    }

    public function test_every_list_opens_empty_and_says_so(): void
    {
        $this->assertSame(0, JobCard::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->count(), 'ⓘ সাজানো ভুল: বীজে কাজ আছে।');

        foreach (self::PAGES as $route => $empty) {
            $page = $this->get(route($route))->assertOk();
            if ($empty !== null) {
                $page->assertSee(__($empty), false);
            }
        }
    }

    public function test_someone_without_a_service_key_opens_none(): void
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('dashboard.view', 'web');
        $user->givePermissionTo('dashboard.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user->fresh());

        foreach (array_keys(self::PAGES) as $route) {
            $this->assertSame(403, $this->get(route($route))->status(), "⛔ {$route} চাবি ছাড়াই খুলল।");
        }
    }

    public function test_the_header_branch_narrows_jobs_bookings_and_loaners(): void
    {
        foreach (['here' => $this->here, 'away' => $this->away] as $tag => $branch) {
            JobCard::query()->create([
                'branch_id' => $branch, 'document_no' => 'JOB-BR-'.$tag, 'received_at' => now(), 'intake_kind' => JobCard::OWN_PAID,
                'status' => JobCard::RECEIVED, 'customer_name' => 'Cust '.$tag, 'customer_phone' => '01700000000', 'device_type' => 'phone',
                'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ]);
            Booking::query()->create(['branch_id' => $branch, 'name' => 'Asker '.$tag, 'phone' => '01711000000', 'problem' => 'No charging', 'state' => Booking::NEW]);
            Loaner::query()->create(['branch_id' => $branch, 'name' => 'Loaner '.$tag, 'status' => Loaner::AVAILABLE]);
        }

        $this->lookAtBranch($this->here);
        $this->get(route('service.job.index'))->assertOk()->assertSee('JOB-BR-here')->assertDontSee('JOB-BR-away');
        $this->get(route('service.booking.index'))->assertOk()->assertSee('Asker here')->assertDontSee('Asker away');
        $this->get(route('service.loaner.index'))->assertOk()->assertSee('Loaner here')->assertDontSee('Loaner away');

        $this->lookAtBranch(null);
        $this->get(route('service.job.index'))->assertOk()->assertSee('JOB-BR-here')->assertSee('JOB-BR-away');
        $this->get(route('service.booking.index'))->assertOk()->assertSee('Asker here')->assertSee('Asker away');
        $this->get(route('service.loaner.index'))->assertOk()->assertSee('Loaner here')->assertSee('Loaner away');
    }

    /** ⓘ হেডারের শাখা — একটা, বা `null` = সব শাখা ([[TheReceiptsAndMushakKeepToTheViewedBranchTest]]-এর একই উপায়) */
    private function lookAtBranch(?int $branch): void
    {
        $this->owner->forceFill(['view_all_branches' => $branch === null, 'current_branch_id' => $branch ?? $this->here])->save();
        $this->owner = $this->owner->fresh();
        $this->actingAs($this->owner);
        CompanyContext::set($this->company->id, $branch ?? $this->here);
    }
}
