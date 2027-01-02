<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Finance;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Finance\Services\CashForecast;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The cash forecast under three sets of assumptions (finance map §23; [[CashForecast::scenarios()]], 2 Jan 2027).
 *
 * Claims: with everything collected on time and no other costs it is the 13-week forecast itself; the share collected, the
 * delay and the regular costs move the right weeks by known amounts; the shortfall is named; a wrong figure is refused.
 */
final class ThreeWaysTheNextWeeksCouldGoTest extends TestCase
{
    use RefreshDatabase;

    private const PLAIN = ['on_time' => '100', 'overdue' => '100', 'late' => 0, 'cost' => '0'];

    private CashForecast $forecast;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->forecast = app(CashForecast::class);
    }

    public function test_plain_assumptions_give_the_thirteen_week_forecast_itself(): void
    {
        $this->invoice('1000', 10);
        $this->invoice('500', -5);
        $plain = $this->forecast->scenarios(['plain' => self::PLAIN])['scenarios']['plain']['weeks'];

        foreach ($this->forecast->weekly()['weeks'] as $i => $week) {
            $this->assertSame(0, bccomp($week['closing'], $plain[$i]['closing'], 2), 'week '.($i + 1));
        }
    }

    public function test_the_share_the_delay_and_the_costs_move_the_right_weeks(): void
    {
        $before = $this->weeks(['on_time' => '80', 'overdue' => '20', 'late' => 30, 'cost' => '10']);
        $this->invoice('1000', 10);   // 800 on day 40: week 6
        $this->invoice('500', -5);    // 100 on day 30: week 5
        $this->invoice('700', 80);    // day 110: after the 13 weeks
        $after = $this->weeks(['on_time' => '80', 'overdue' => '20', 'late' => 30, 'cost' => '10']);

        $gain = fn (int $week) => bcsub($after[$week - 1]['closing'], $before[$week - 1]['closing'], 2);
        $this->assertSame(['0.00', '100.00', '900.00', '900.00'], [$gain(4), $gain(5), $gain(6), $gain(13)]);

        // 5,200 a month is 1,200 a week; 10% more is 1,320; sales of 2,600 a month are 600 a week
        $costly = $this->weeks(['on_time' => '80', 'overdue' => '20', 'late' => 30, 'cost' => '10'], '5200', '2600');
        $this->assertSame('-720.00', bcsub($costly[0]['closing'], $after[0]['closing'], 2));
        $this->assertSame('-9360.00', bcsub($costly[12]['closing'], $after[12]['closing'], 2));
    }

    public function test_a_shortfall_is_named_with_its_week(): void
    {
        $opening = $this->forecast->scenarios(['plain' => self::PLAIN])['opening'];
        $monthly = bcadd(bcmul($opening, '12', 2), '120000', 2);
        $one = $this->forecast->scenarios(['plain' => self::PLAIN], $monthly)['scenarios']['plain'];
        $lowest = collect($one['weeks'])->sortBy(fn (array $w) => (float) $w['closing'])->first();

        $this->assertSame(-1, bccomp($one['lowest']['closing'], '0', 2));
        $this->assertSame($lowest['to'], $one['lowest']['to']);
        $this->assertSame(0, bccomp($one['needed'], bcmul($lowest['closing'], '-1', 4), 4));
    }

    public function test_the_page_opens_with_its_figures_and_refuses_a_wrong_one(): void
    {
        $this->get(route('finance.forecast.cash'))->assertOk()->assertSee('data-scenarios-link', false);
        $page = $this->get(route('finance.forecast.scenarios'))->assertOk();

        foreach (['best', 'base', 'worst'] as $name) {
            $page->assertSee('data-scenario="'.$name.'"', false);
        }

        $page->assertSee('data-scenario-week="13"', false);
        $this->get(route('finance.forecast.scenarios', ['late' => ['worst' => 45], 'monthly_costs' => '5000']))->assertOk()->assertSee('value="45"', false);
        $this->get(route('finance.forecast.scenarios', ['on_time' => ['best' => '140']]))->assertSessionHasErrors('on_time.best');
        $this->get(route('finance.forecast.scenarios', ['late' => 'soon']))->assertSessionHasErrors('late');
    }

    /**
     * @param  array{on_time: string, overdue: string, late: int, cost: string}  $assumption
     * @return list<array<string, string>>
     */
    private function weeks(array $assumption, string $costs = '0', string $sales = '0'): array
    {
        return $this->forecast->scenarios(['one' => $assumption], $costs, $sales)['scenarios']['one']['weeks'];
    }

    private function invoice(string $total, int $dueInDays): void
    {
        SalesInvoice::query()->create([
            'company_id' => CompanyContext::id(), 'branch_id' => CompanyContext::branchId(), 'document_no' => 'INV-SC-'.$total,
            'customer_id' => Customer::query()->firstOrFail()->id, 'trx_date' => now()->toDateString(), 'due_on' => now()->addDays($dueInDays)->toDateString(),
            'status' => DocumentStatus::CONFIRMED, 'subtotal' => $total, 'total' => $total,
        ]);
    }
}
