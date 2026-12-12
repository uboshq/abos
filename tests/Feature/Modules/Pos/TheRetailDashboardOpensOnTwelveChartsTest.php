<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Dashboard\RetailDashboard;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ রিটেইল ড্যাশবোর্ড — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২ "ওকে, শুরু করো কাজ", পর্দা ১)।
 *
 * "ফুল এইচডি স্ক্রিনটার মধ্যে গ্রাফ থাকবে শুধু … ৯টা বা ১২টা … গ্রাফের নিচে … আজকের বিক্রি, বিল, লাভ … উপর দিয়ে … আজ রবিবার মিরপুর শাখা,
 * এটা থাকবে না … ড্যাশবোর্ডের পাশে আজ এই সপ্তাহে এই মাস"।
 */
class TheRetailDashboardOpensOnTwelveChartsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->buyer = Customer::query()->create(['code' => 'RT-1', 'name_en' => 'Walk-in', 'name_bn' => 'সাধারণ ক্রেতা', 'is_active' => true]);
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

    private function bill(string $no, string $total, string $status = DocumentStatus::CONFIRMED, int $daysAgo = 0, ?int $by = null): SalesInvoice
    {
        return SalesInvoice::query()->create(['document_no' => $no, 'customer_id' => $this->buyer->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => now()->subDays($daysAgo)->toDateString(),
            'due_on' => now()->toDateString(), 'subtotal' => $total, 'discount' => '0', 'tax' => '0', 'total' => $total,
            'cost_of_goods' => '0', 'status' => $status, 'created_by' => $by]);
    }

    private function everything(): User
    {
        return $this->person(['pos.view', 'sales.invoice.view', 'sales.cost.view', 'inventory.stock.view', 'customer.view']);
    }

    public function test_the_first_screen_is_twelve_charts_with_the_periods_beside_the_title_and_no_subtitle(): void
    {
        $page = $this->actingAs($this->everything())->get(route('pos.dashboard'))->assertOk();
        $html = (string) $page->getContent();

        $this->assertSame(12, substr_count($html, 'data-viz-card='), 'প্রথম পর্দায় ১২টা চার্ট থাকার কথা');
        foreach (RetailDashboard::PERIODS as $period) {
            $this->assertStringContainsString('data-period="'.$period.'"', $html);
        }
        $this->assertStringContainsString('data-period="today" aria-current="page"', $html);
        // ⛔ "আজ, ১২ ডিসেম্বর · মিরপুর-১০ শাখা"-র মতো উপশিরোনাম নেই
        $this->assertStringNotContainsString('data-page-subtitle', $html);
        // ⓘ সংখ্যার ঘর চার্টের পরে — স্ক্রল করলে
        $this->assertGreaterThan(strpos($html, 'data-viz-board'), strpos($html, 'data-retail-kpis'));
    }

    public function test_the_numbers_count_only_posted_bills_of_the_period(): void
    {
        $this->bill('RT-001', '1000');
        $this->bill('RT-002', '500');
        $this->bill('RT-003', '9000', DocumentStatus::DRAFT);
        $this->bill('RT-004', '7000', DocumentStatus::CONFIRMED, 40);

        $this->actingAs($this->everything());
        $stats = collect((new RetailDashboard('today'))->stats())->keyBy('label');

        $this->assertSame('2', $stats[__('pos::dashboard.kpi_bills')]->value);
        $this->assertStringContainsString('1,500', (string) $stats[__('pos::dashboard.kpi_sales')]->value);

        $month = collect((new RetailDashboard('year'))->stats())->keyBy('label');
        $this->assertStringContainsString(now()->subDays(40)->year === now()->year ? '8,500' : '1,500',
            (string) $month[__('pos::dashboard.kpi_sales')]->value);
    }

    public function test_a_cashier_pick_shows_only_that_cashiers_bills(): void
    {
        $sumi = $this->person(['sales.invoice.view']);
        $rakib = $this->person(['sales.invoice.view']);
        $this->bill('RT-011', '1200', by: $sumi->id);
        $this->bill('RT-012', '800', by: $rakib->id);

        $this->actingAs($this->everything());
        $stats = collect((new RetailDashboard('today', $sumi->id))->stats())->keyBy('label');

        $this->assertSame('1', $stats[__('pos::dashboard.kpi_bills')]->value);
        $this->assertStringContainsString('1,200', (string) $stats[__('pos::dashboard.kpi_sales')]->value);

        $html = (string) $this->get(route('pos.dashboard', ['cashier' => $sumi->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$sumi->id.'"\s+selected/', $html);
    }

    public function test_a_strange_period_or_cashier_in_the_address_falls_back_to_today_and_everyone(): void
    {
        $html = (string) $this->actingAs($this->everything())
            ->get(route('pos.dashboard', ['period' => 'decade', 'cashier' => 999999]))->assertOk()->getContent();

        $this->assertStringContainsString('data-period="today" aria-current="page"', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="999999"/', $html);
    }

    public function test_without_the_cost_key_there_is_no_profit_and_without_the_sales_key_no_money_at_all(): void
    {
        $this->bill('RT-021', '1000');

        $this->actingAs($this->person(['pos.view', 'sales.invoice.view']));
        $labels = array_map(fn ($s) => $s->label, (new RetailDashboard)->stats());
        $this->assertNotContains(__('pos::dashboard.kpi_profit'), $labels);

        $html = (string) $this->actingAs($this->person(['pos.view']))->get(route('pos.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-retail-empty', $html);
        $this->assertStringNotContainsString('1,000', $html);
        $this->assertSame(0, substr_count($html, 'data-viz-card='));
    }
}
