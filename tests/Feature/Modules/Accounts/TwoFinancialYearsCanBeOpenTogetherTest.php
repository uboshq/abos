<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\LedgerEntry;
use App\Models\NumberSeries;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\YearEndService;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ পুরনো বছর বন্ধ না করেই নতুন বছরে কাজ (৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে নতুন বছর খুলত কেবল পুরনোটা বন্ধ করলে, তাই নতুন বছরের প্রথম সকালে কিছুই খাতায় বসত না।
 *
 * ভাঙার উপায়:
 * - [[YearEndService::rollForward()]] কিছু না খুললে — প্রথম পরীক্ষা লাল।
 * - [[NumberSeriesEngine::next()]]-এ অন্য খোলা বছরের গুনতি না দেখলে — নম্বরের পরীক্ষা লাল (একই নম্বর দুবার)।
 * - বন্ধের আগে পুরনো বছর না দেখলে, বা "চলতি" আজকের তারিখে না বসলে — শেষ দুটো লাল।
 */
final class TwoFinancialYearsCanBeOpenTogetherTest extends TestCase
{
    use RefreshDatabase;

    private FinancialYear $year;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        $this->year = FinancialYear::query()->where('is_current', true)->firstOrFail();
    }

    public function test_the_next_year_opens_by_itself_and_both_years_take_papers(): void
    {
        $this->travelTo($this->year->ends_on->copy()->subDays(YearEndService::AUTO_OPEN_DAYS + 1)->setTime(0, 2));
        $this->artisan('accounts:year-roll')->assertSuccessful();
        $this->assertSame(0, $this->laterYears()->count(), 'সময়ের আগেই খুলেছে');

        $rows = LedgerEntry::query()->count();
        $this->travelTo($this->year->ends_on->copy()->subDays(YearEndService::AUTO_OPEN_DAYS - 1)->setTime(0, 2));
        $this->artisan('accounts:year-roll')->assertSuccessful();
        $this->artisan('accounts:year-roll')->assertSuccessful();

        $next = $this->laterYears()->sole();
        $this->assertSame($this->year->ends_on->copy()->addDay()->toDateString(), $next->starts_on->toDateString());
        $this->assertTrue($this->year->fresh()->is_current, '⛔ নতুন বছর শুরুর আগেই চলতি হয়ে গেল');
        $this->assertSame($rows, LedgerEntry::query()->count(), '⛔ বছর খুলতে গিয়ে খাতায় কিছু বসল');

        $this->travelTo($next->starts_on->copy()->setTime(0, 2));
        $this->artisan('accounts:year-roll')->assertSuccessful();
        $this->assertSame([(int) $next->id], FinancialYear::query()->where('is_current', true)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertFalse($this->year->fresh()->is_closed);

        $this->book(1, $next->starts_on);
        $this->book(2, $this->year->ends_on);
        $this->assertSame([(int) $next->id, (int) $this->year->id], [$this->yearOfRow(1), $this->yearOfRow(2)], '⛔ কাগজ নিজের তারিখের বছরে বসেনি');
    }

    public function test_the_same_number_is_never_given_in_both_open_years(): void
    {
        $this->series($this->year)->forceFill(['format' => '{PREFIX}-{SEQ}', 'next_number' => 101])->save();
        $next = $this->openAtYearEnd();
        $numbers = app(NumberSeriesEngine::class);

        $given = [
            $numbers->next('INV', date: $next->starts_on->copy()),
            $numbers->next('INV', date: $this->year->ends_on->copy()),
            $numbers->next('INV', date: $this->year->ends_on->copy()),
            $numbers->next('INV', date: $next->starts_on->copy()),
        ];

        $this->assertSame(['0101', '0102', '0103', '0104'], array_map(fn (string $no) => substr($no, -4), $given));
        $this->assertStringEndsWith('0105', $numbers->preview($this->series($this->year)), '⛔ পর্দায় ভরা নম্বরটা পুরনো');
    }

    public function test_a_number_with_the_year_in_it_starts_again_in_each_year(): void
    {
        $this->series($this->year)->forceFill(['format' => '{PREFIX}-{FY}-{SEQ}', 'reset_yearly' => true, 'next_number' => 101])->save();
        $next = $this->openAtYearEnd();
        $numbers = app(NumberSeriesEngine::class);

        $this->assertStringEndsWith('0001', $numbers->next('INV', date: $next->starts_on->copy()));
        $this->assertStringEndsWith('0101', $numbers->next('INV', date: $this->year->ends_on->copy()));
    }

    public function test_the_oldest_year_is_closed_first_and_the_year_of_today_stays_current(): void
    {
        $next = $this->openAtYearEnd();
        $this->travelTo($next->starts_on->copy()->addMonth());
        $years = app(YearEndService::class);

        try {
            $years->close($next->fresh());
            $this->fail('⛔ পুরনো বছর খোলা, তবু পরেরটা বন্ধ হলো');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('year', $e->errors());
        }

        $this->assertSame((int) $this->year->id, (int) $years->yearToClose()?->id);
        $this->assertSame((int) $next->id, (int) $years->close($this->year->fresh())->id, 'আগে খোলা বছরটা না নিয়ে আরেকটা বানাল');
        $this->assertTrue($next->fresh()->is_current);

        $years->reopen($this->year->fresh(), auth()->user());
        $this->assertTrue($next->fresh()->is_current, '⛔ গত বছর সমন্বয়ে খুলতেই আজকের বছর আর চলতি নেই');
        $this->assertFalse($this->year->fresh()->is_current);
    }

    public function test_the_screen_opens_the_next_year_only_near_the_end(): void
    {
        $this->travelTo($this->year->ends_on->copy()->subDays(YearEndService::OPEN_AHEAD_DAYS + 5));
        $this->post(route('accounts.year_end.open_next', $this->year))->assertSessionHasErrors('year');
        $this->get(route('accounts.year_end.index'))->assertOk()->assertDontSee(route('accounts.year_end.open_next', $this->year));

        $this->travelTo($this->year->ends_on->copy()->subDays(10));
        $this->get(route('accounts.year_end.index'))->assertOk()->assertSee(route('accounts.year_end.open_next', $this->year));
        $this->post(route('accounts.year_end.open_next', $this->year))->assertSessionHasNoErrors();

        // ⛔ পুরনো পর্দা থেকে দ্বিতীয় চাপ আরেকটা বছর খোলে না
        $this->post(route('accounts.year_end.open_next', $this->year))->assertSessionHasErrors('year');

        $next = $this->laterYears()->sole();
        $this->get(route('accounts.year_end.index'))->assertOk()
            ->assertSee(__('accounts::message.year_after_is_open', ['name' => $next->name]));
    }

    private function openAtYearEnd(): FinancialYear
    {
        $this->travelTo($this->year->ends_on->copy()->subDays(5));

        return app(YearEndService::class)->openNext();
    }

    /** @return Builder<FinancialYear> */
    private function laterYears(): Builder
    {
        return FinancialYear::query()->where('starts_on', '>', $this->year->ends_on->toDateString());
    }

    private function series(FinancialYear $year): NumberSeries
    {
        return NumberSeries::query()->where('financial_year_id', $year->id)->where('doc_type', 'INV')->firstOrFail();
    }

    private function book(int $n, Carbon $date): void
    {
        $cash = (int) DB::table('accounts')->where('company_id', $this->company->id)->where('money_kind', 'cash')->where('is_group', false)->orderBy('id')->value('id');
        $income = (int) DB::table('accounts')->where('company_id', $this->company->id)->where('is_group', false)->where('type', 'income')->orderBy('id')->value('id');

        app(PostingEngine::class)->post(sourceType: 'test_two_years', sourceId: $n, trxDate: $date->toDateString(),
            lines: [['account_id' => $cash, 'debit' => '10'], ['account_id' => $income, 'credit' => '10']],
            branchId: $this->company->defaultBranch()?->id);
    }

    private function yearOfRow(int $n): int
    {
        return (int) LedgerEntry::query()->where('source_type', 'test_two_years')->where('source_id', $n)->value('financial_year_id');
    }
}
