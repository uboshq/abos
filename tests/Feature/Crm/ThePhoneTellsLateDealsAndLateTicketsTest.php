<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Dashboard\CrmWidgets;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Widgets\CrmDealsSummary;
use App\Modules\Crm\Widgets\CrmTicketsSummary;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ CRM সপ্তম তালিকা ৫ — ফোনের উইজেট আর হোম পর্দা একই সংখ্যা বলে ([[CrmDealsSummary]], [[CrmTicketsSummary]], [[CrmWidgets]])।
 */
final class ThePhoneTellsLateDealsAndLateTicketsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_phone_and_the_home_say_the_same_numbers(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($boss);
        app(OpportunityService::class)->ensureStages();
        Opportunity::query()->delete();
        Ticket::query()->withoutGlobalScopes()->delete();

        $stages = DB::table('sal_opportunity_stages')->where('company_id', $company->id);
        $open = (int) (clone $stages)->where('is_won', false)->where('is_lost', false)->orderBy('id')->value('id');
        $won = (int) (clone $stages)->where('is_won', true)->value('id');
        $customer = (int) Customer::query()->value('id');
        foreach ([['DLZ-ALPHA', $open, now()->subDay(), null], ['DLZ-BRAVO', $open, now()->subDays(9), null], ['DLZ-CHARLIE', $won, now()->subDay(), now()]] as [$no, $stage, $close, $closed]) {
            Opportunity::query()->forceCreate([
                'company_id' => $company->id, 'document_no' => $no, 'title' => $no, 'customer_id' => $customer,
                'salesperson_user_id' => $boss->id, 'stage_id' => $stage, 'estimated_value' => '2500.0000', 'probability' => 50,
                'expected_close_date' => $close->toDateString(), 'closed_at' => $closed, 'created_by' => $boss->id,
            ]);
        }
        foreach ([['TKZ-ALPHA', now()->subHour()], ['TKZ-BRAVO', now()->addDay()]] as [$no, $due]) {
            Ticket::query()->forceCreate([
                'company_id' => $company->id, 'branch_id' => $company->defaultBranch()?->id, 'ticket_no' => $no, 'subject' => $no,
                'priority' => 'normal', 'status' => 'open', 'resolve_due' => $due, 'created_by' => $boss->id,
            ]);
        }

        $deals = (new CrmDealsSummary)->data($boss);
        $tickets = (new CrmTicketsSummary)->data($boss);

        $this->assertSame(2, $deals['overdue']);
        $this->assertSame(1, $deals['won_month']);
        $this->assertSame(2, $tickets['open']);
        $this->assertSame(1, $tickets['late']);

        $home = collect([...CrmWidgets::widgets(), ...\App\Modules\Sales\Dashboard\DealWidgets::widgets()])->mapWithKeys(fn ($w) => [$w->label => $w->value]);
        $this->assertSame((string) $deals['overdue'], $home[__('sales::dashboard.deals_overdue')]);
        $this->assertSame((string) $deals['won_month'], $home[__('sales::dashboard.deals_won_month')]);
        $this->assertSame((string) $tickets['late'], $home[__('crm::dashboard.tickets_late')]);

        $this->get($deals['overdue_link'])->assertOk()->assertSee('DLZ-ALPHA')->assertSee('DLZ-BRAVO')->assertDontSee('DLZ-CHARLIE');
        $this->get($tickets['late_link'])->assertOk()->assertSee('TKZ-ALPHA')->assertDontSee('TKZ-BRAVO');
    }
}
