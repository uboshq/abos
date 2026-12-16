<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\ForecastFinal;
use App\Modules\Crm\Models\ForecastSnapshotLine;
use App\Modules\Crm\Models\OpportunitySplit;
use App\Modules\Crm\Services\Forecasts;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ CRM ধাপ C6 (১৭ ডিসেম্বর ২০২৬): পূর্বাভাস — ধাপের শ্রেণি, ভাগমতো কৃতিত্ব, কর্মীর অনুমান, ম্যানেজারের কারণসহ বদল,
 * রোজকার ছবি একবার, মাসশেষে তালা একবার।
 *
 * ⓘ নিয়মগুলো NEXUS-এর CrmForecast থেকে — ABOS-এর নিজের মডেলে নতুন করে লেখা।
 */
final class AMonthIsCalledAndThenLockedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $rep;

    private User $other;

    private User $boss;

    /** @var array<string, int> */
    private array $stages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);
        $this->rep = User::factory()->create(['email' => 'rep@forecast.test', 'is_active' => true]);
        $this->other = User::factory()->create(['email' => 'other@forecast.test', 'is_active' => true]);

        foreach (['FC-OPEN' => [30, false, false], 'FC-HOT' => [90, false, false], 'FC-WON' => [100, true, false], 'FC-LOST' => [0, false, true]] as $code => [$p, $won, $lost]) {
            $this->stages[$code] = DB::table('sal_opportunity_stages')->insertGetId([
                'company_id' => $this->company->id, 'code' => $code, 'name_en' => $code, 'probability' => $p,
                'is_won' => $won, 'is_lost' => $lost, 'is_active' => true, 'sort_order' => 90, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function opportunity(string $stage, float $value, int $probability, ?string $closeOn, ?string $closedAt = null, ?int $rep = null): int
    {
        return DB::table('sal_opportunities')->insertGetId([
            'public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-'.Str::random(6),
            'title' => $stage.' '.$value, 'stage_id' => $this->stages[$stage], 'estimated_value' => $value, 'probability' => $probability,
            'expected_close_date' => $closeOn, 'closed_at' => $closedAt, 'salesperson_user_id' => $rep ?? $this->rep->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_month_sorts_each_deal_into_its_place_and_splits_the_credit(): void
    {
        $this->opportunity('FC-OPEN', 1000, 30, '2026-12-20');
        $this->opportunity('FC-HOT', 4000, 90, '2026-12-28');
        $this->opportunity('FC-WON', 2500, 100, '2026-11-30', '2026-12-05 12:00:00');
        $this->opportunity('FC-LOST', 9000, 0, '2026-12-10', '2026-12-11 12:00:00');
        $this->opportunity('FC-HOT', 7000, 90, '2027-01-15');
        $split = $this->opportunity('FC-OPEN', 2000, 60, '2026-12-15');
        OpportunitySplit::query()->create(['company_id' => $this->company->id, 'opportunity_id' => $split, 'user_id' => $this->rep->id, 'share_pct' => 75]);
        OpportunitySplit::query()->create(['company_id' => $this->company->id, 'opportunity_id' => $split, 'user_id' => $this->other->id, 'share_pct' => 25]);

        $forecasts = app(Forecasts::class);
        $dec = $forecasts->month($this->company->id, CarbonImmutable::parse('2026-12-01'));

        $this->assertSame(2500.0, $dec[$this->rep->id]['won']);
        $this->assertSame(4000.0, $dec[$this->rep->id]['commit'], '90% is commit');
        $this->assertSame(1500.0, $dec[$this->rep->id]['best_case'], '60% of a 75% share');
        $this->assertSame(1000.0, $dec[$this->rep->id]['pipeline']);
        $this->assertSame(500.0, $dec[$this->other->id]['best_case'], 'the split partner gets a quarter');
        $this->assertSame(2500.0 + 3600.0 + 900.0 + 300.0, $dec[$this->rep->id]['weighted']);

        // কোম্পানি নিজে শ্রেণি লিখলে সেটাই খাটে
        $forecasts->setCategory($this->company->id, $this->stages['FC-OPEN'], 'commit');
        $this->assertSame(4000.0 + 1000.0 + 1500.0, $forecasts->month($this->company->id, CarbonImmutable::parse('2026-12-01'))[$this->rep->id]['commit']);

        $this->expectException(InvalidArgumentException::class);
        $forecasts->setCategory($this->company->id, $this->stages['FC-OPEN'], 'maybe');
    }

    public function test_a_call_is_kept_a_change_needs_a_reason_and_the_month_locks_once(): void
    {
        $this->opportunity('FC-HOT', 4000, 90, '2026-12-28');
        $this->opportunity('FC-WON', 1000, 100, '2026-12-01', '2026-12-02 09:00:00');
        $this->opportunity('FC-HOT', 3000, 90, '2026-12-20', null, $this->other->id);
        $forecasts = app(Forecasts::class);
        $dec = CarbonImmutable::parse('2026-12-09');

        $forecasts->call($this->company->id, $dec, $this->rep->id, 4500, $this->rep->id);
        try {
            $forecasts->call($this->company->id, $dec, $this->rep->id, 3000, $this->boss->id);
            $this->fail('a manager changes a forecast only with a reason');
        } catch (InvalidArgumentException) {
        }
        $forecasts->call($this->company->id, $dec, $this->rep->id, 3800, $this->boss->id, 'The big order slips to January');

        $this->assertSame(2, $forecasts->lock($this->company->id, $dec, CarbonImmutable::parse('2027-01-01 00:05:00')), 'rep and other locked');
        $this->assertSame(0, $forecasts->lock($this->company->id, $dec), 'a month locks once');

        $rep = ForecastFinal::query()->where('user_id', $this->rep->id)->firstOrFail();
        $this->assertSame('5000.00', (string) $rep->pipeline_commit);
        $this->assertSame('4500.00', (string) $rep->own_call);
        $this->assertSame('3800.00', (string) $rep->final_amount, 'the manager\'s change wins — and the rep\'s own call stays beside it');
        $other = ForecastFinal::query()->where('user_id', $this->other->id)->firstOrFail();
        $this->assertSame('3000.00', (string) $other->final_amount, 'no call — the commit stands');

        try {
            $forecasts->call($this->company->id, $dec, $this->rep->id, 1, $this->rep->id);
            $this->fail('a locked month takes no more calls');
        } catch (InvalidArgumentException) {
        }
        $this->expectException(LogicException::class);
        $rep->final_amount = 1;
        $rep->save();
    }

    public function test_the_daily_picture_is_taken_once_a_day(): void
    {
        $this->opportunity('FC-OPEN', 1000, 30, '2026-12-20');
        $this->opportunity('FC-HOT', 7000, 90, '2027-01-15');
        $this->opportunity('FC-HOT', 7000, 90, '2027-03-15');
        $forecasts = app(Forecasts::class);

        $this->assertSame(2, $forecasts->snapshot($this->company->id, CarbonImmutable::parse('2026-12-17')), 'this month and the next');
        $this->assertSame(0, $forecasts->snapshot($this->company->id, CarbonImmutable::parse('2026-12-17')));
        $this->assertSame('2027-01-01', ForecastSnapshotLine::query()->where('amount', 7000)->firstOrFail()->close_month->toDateString());
        $this->assertSame(2, $forecasts->snapshot($this->company->id, CarbonImmutable::parse('2026-12-18')));
    }
}
