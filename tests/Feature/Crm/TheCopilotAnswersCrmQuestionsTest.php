<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Engines\Assistant\ToolRegistry;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\Activities;
use App\Modules\Crm\Services\TicketDesk;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ কোপাইলটের CRM দরজা (CRM AI skills, ১৯ ডিসেম্বর ২০২৬) — একই [[ToolRegistry]], কেবল পড়া।
 *
 * - চারটা দরজা তালিকায়; চাবি ছাড়া দরজা দেখা যায় না, ডাকলেও null।
 * - "আমার দিন" কেবল নিজের কাজ; অভিযোগ গোনে খোলা আর দেরির; লিড নিয়মের স্কোরে (ইতিহাস না থাকলে)।
 */
final class TheCopilotAnswersCrmQuestionsTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private int $branchId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    /** ⓘ একটা কাজ কোনো লিড, গ্রাহক, সুযোগ বা কোটেশনের, আর ফোন বলে ভেতরে না বাইরে ([[Activities::schedule()]]) — শাখার গ্রাহক */
    private function customerId(): int
    {
        return (int) $this->branchCustomers($this->branchId, 1)[0]->id;
    }

    public function test_the_four_crm_doors_answer_from_the_users_own_walls(): void
    {
        $registry = app(ToolRegistry::class);
        foreach (['crm.my_day', 'crm.hot_leads', 'crm.open_tickets', 'crm.satisfaction'] as $tool) {
            $this->assertArrayHasKey($tool, $registry->for($this->owner), $tool);
        }

        app(Activities::class)->schedule(['kind' => 'call', 'subject' => 'Ring Karim', 'due_at' => now()->subDay()->toDateTimeString(),
            'owner_user_id' => $this->owner->id, 'branch_id' => $this->branchId, 'call_direction' => 'out', 'customer_id' => $this->customerId()], $this->owner->id);
        $day = $registry->call($this->owner, 'crm.my_day', []);
        $this->assertNotNull($day);
        $this->assertStringContainsString('Ring Karim', collect($day['rows'])->pluck('what')->implode(' '));

        $ticket = app(TicketDesk::class)->open($this->company->id, ['branch_id' => $this->branchId, 'contact_mobile' => '01711000951', 'subject' => 'Late fridge'], $this->owner->id);
        $ticket->forceFill(['resolve_due' => now()->subHour()])->save();
        $tickets = $registry->call($this->owner, 'crm.open_tickets', []);
        $this->assertStringContainsString('Late fridge', collect($tickets['rows'])->pluck('ticket')->implode(' '));

        $this->assertNotNull($registry->call($this->owner, 'crm.hot_leads', []));
        $this->assertSame(['what', 'value', 'answers'], $registry->call($this->owner, 'crm.satisfaction', [])['columns']);
    }

    public function test_without_the_key_the_door_is_not_there(): void
    {
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branchId]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('crm.activity.view', 'web');
        $clerk->givePermissionTo('crm.activity.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $clerk = $clerk->fresh();

        $registry = app(ToolRegistry::class);
        $this->assertArrayHasKey('crm.my_day', $registry->for($clerk));
        $this->assertArrayNotHasKey('crm.open_tickets', $registry->for($clerk));
        $this->assertNull($registry->call($clerk, 'crm.open_tickets', []));

        /* অন্যের কাজ নিজের দিনে আসে না */
        app(Activities::class)->schedule(['kind' => 'call', 'subject' => 'Owner only', 'due_at' => now()->toDateTimeString(),
            'owner_user_id' => $this->owner->id, 'branch_id' => $this->branchId, 'call_direction' => 'out', 'customer_id' => $this->customerId()], $this->owner->id);
        $this->actingAs($clerk);
        $this->assertStringNotContainsString('Owner only', collect($registry->call($clerk, 'crm.my_day', [])['rows'])->pluck('what')->implode(' '));
    }
}
