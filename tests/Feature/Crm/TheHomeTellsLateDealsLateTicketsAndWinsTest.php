<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Dashboard\Widget;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Dashboard\CrmWidgets;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ CRM সপ্তম তালিকা ১ — হোমে CRM-এর তিনটা সংখ্যা, আর প্রতিটা ক্লিকে ঠিক সেই সারিগুলো ([[CrmWidgets]])।
 */
final class TheHomeTellsLateDealsLateTicketsAndWinsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    public function test_each_figure_counts_what_its_list_shows(): void
    {
        $boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($boss);
        app(OpportunityService::class)->ensureStages();
        Opportunity::query()->delete();
        Ticket::query()->withoutGlobalScopes()->delete();

        $customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();
        $stages = DB::table('sal_opportunity_stages')->where('company_id', $this->company->id);
        $open = (int) (clone $stages)->where('is_won', false)->where('is_lost', false)->orderBy('id')->value('id');
        $won = (int) (clone $stages)->where('is_won', true)->value('id');
        $lost = (int) (clone $stages)->where('is_lost', true)->value('id');

        $deal = fn (string $no, int $stage, ?string $close, $closedAt = null) => Opportunity::query()->forceCreate([
            'company_id' => $this->company->id, 'document_no' => $no, 'title' => 'Deal '.$no, 'customer_id' => $customer->id,
            'salesperson_user_id' => $boss->id, 'stage_id' => $stage, 'estimated_value' => '1500.0000', 'probability' => 50,
            'expected_close_date' => $close, 'closed_at' => $closedAt, 'created_by' => $boss->id,
        ]);
        $deal('OPP-W1', $open, now()->subDays(3)->toDateString());       // late
        $deal('OPP-W2', $open, now()->addDays(3)->toDateString());       // not yet
        $deal('OPP-W3', $lost, now()->subDays(3)->toDateString());       // closed — not late
        $deal('OPP-W4', $won, now()->subDays(3)->toDateString(), now()); // won this month
        $deal('OPP-W5', $won, null, now()->subMonths(2));                // won long ago

        $branch = (int) $this->company->defaultBranch()?->id;
        $ticket = fn (string $no, string $status, $due) => Ticket::query()->forceCreate([
            'company_id' => $this->company->id, 'branch_id' => $branch, 'ticket_no' => $no, 'subject' => 'Ticket '.$no,
            'priority' => 'normal', 'status' => $status, 'resolve_due' => $due, 'created_by' => $boss->id,
        ]);
        $ticket('TK-W1', 'open', now()->subHour());          // late
        $ticket('TK-W2', 'in_progress', now()->addHour());   // not yet
        $ticket('TK-W3', 'resolved', now()->subDay());       // done — not late

        $figures = collect([...CrmWidgets::widgets(), ...\App\Modules\Sales\Dashboard\DealWidgets::widgets()])->keyBy(fn (Widget $w) => $w->label);

        $late = $figures[__('sales::dashboard.deals_overdue')];
        $this->assertSame('1', $late->value);
        $this->assertSame('todo', $late->group);
        $this->assertSame('1', $figures[__('sales::dashboard.deals_won_month')]->value);
        $this->assertSame('1', $figures[__('crm::dashboard.tickets_late')]->value);

        $this->get($late->href)->assertOk()->assertSee('OPP-W1')
            ->assertDontSee('OPP-W2')->assertDontSee('OPP-W3')->assertDontSee('OPP-W4');
        $this->get($figures[__('sales::dashboard.deals_won_month')]->href)->assertOk()
            ->assertSee('OPP-W4')->assertDontSee('OPP-W5')->assertDontSee('OPP-W1');
        $this->get($figures[__('crm::dashboard.tickets_late')]->href)->assertOk()
            ->assertSee('TK-W1')->assertDontSee('TK-W2')->assertDontSee('TK-W3');
    }
}
