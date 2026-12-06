<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TargetPlan;
use App\Modules\SalesIntel\Services\DistributorBook;
use App\Modules\SalesIntel\Services\ForecastBoard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ ডিস্ট্রিবিউটরের বকেয়া আর পূর্বাভাস — যেকোনো এন্ট্রিতে অঙ্ক মেলে (property test; abos-82, ৬ ডিসেম্বর ২০২৬)।
 *
 * হাতে মেলানো একটা ঘটনা আছে TheDistributorSummaryKeepsTheFiveKindsApartTest আর
 * TheForecastIsTwoPlainSumsBesideTheTargetTest-এ; রান-রেট আর লক্ষ্যের % সূত্র নিজে আছে
 * TheTargetAndIncentiveFormulasHoldTest-এ। ⓘ যা ছিল না: **এলোমেলো** এন্ট্রিতে (সব ধরন, সব অবস্থা, মেলা/না-মেলা,
 * আগের মাস আর এ মাস) পর্দার অঙ্কগুলো একে অন্যের সাথে আর একটা আলাদা হিসাবের সাথে মেলে কি না।
 *
 * এখানে প্রত্যাশিত অঙ্ক PHP-র bcmath-এ নিজে গোনা — সার্ভিসের SQL ধার নিয়ে নয়, তাই দুইটা আলাদা হিসাব একে অন্যকে পাহারা দেয়:
 *  · শুরুর বকেয়া = মাস্টারের শুরুর বকেয়া + আগের অনুমোদিত লিফটিং − আগের অনুমোদিত ও ব্যাংকে মেলা আদায়
 *  · বকেয়া এখন   = শুরুর বকেয়া + এ সময়ের লিফটিং − এ সময়ের মেলা আদায়; দাবি (claimed) বা বাতিল কখনো বকেয়া কমায় না
 *  · গত মাসের শেষ বকেয়া = এ মাসের শুরুর বকেয়া; তালিকার মোট = সারিগুলোর যোগ
 *  · পূর্বাভাস: এ পর্যন্ত = সারিগুলোর যোগ; গতি = এ পর্যন্ত × মাসের দিন ÷ পেরোনো দিন; গড় = আগের তিন মাস ÷ ৩;
 *    ঘাটতি = লক্ষ্য − গতি; % = গতি × ১০০ ÷ লক্ষ্য
 */
final class TheDistributorDueAndTheForecastAddUpForAnyEntriesTest extends TestCase
{
    use RefreshDatabase;

    private const STATUSES = ['draft', 'submitted', 'returned', 'rejected', 'approved', 'approved', 'approved'];

    private const MATCHES = ['matched', 'matched', 'claimed', 'unmatched', null];

    /** @var list<array{d: int, kind: string, date: string, amount: string, status: string, match: string|null}> */
    private array $made = [];

    /** @var array<int, string> */
    private array $openingDue = [];

    /** @var array<int, string> */
    private array $liftingTarget = [];

    public static function seeds(): iterable
    {
        foreach (range(1, 25) as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_the_distributor_due_holds_for_any_entries(int $seed): void
    {
        $this->world($seed);
        $book = app(DistributorBook::class);

        foreach ([['2026-12-01', '2026-12-17'], ['2026-11-01', '2026-11-30'], ['2026-01-01', '2026-12-17']] as [$from, $to]) {
            $query = $book->query(Carbon::parse($from), Carbon::parse($to));
            $rows = $query->get()->keyBy('id');
            $this->assertCount(count($this->openingDue), $rows, "seed {$seed}: প্রতিটা ডিস্ট্রিবিউটরের একটা সারি");

            foreach ($this->openingDue as $id => $master) {
                $r = $rows[$id];
                $opening = bcsub(bcadd($master, $this->sum($id, 'primary', null, $from), Money::SCALE), $this->sum($id, 'collection', null, $from), Money::SCALE);
                $primary = $this->sum($id, 'primary', $from, $to);
                $collected = $this->sum($id, 'collection', $from, $to);
                $due = bcsub(bcadd($opening, $primary, Money::SCALE), $collected, Money::SCALE);

                $this->same($opening, $r->getAttribute('opening'), "seed {$seed} D{$id} {$from}: শুরুর বকেয়া");
                $this->same($primary, $r->getAttribute('primary_total'), "seed {$seed} D{$id} {$from}: লিফটিং");
                $this->same($collected, $r->getAttribute('collected'), "seed {$seed} D{$id} {$from}: মেলা আদায়");
                $this->same($due, $r->getAttribute('due'), "seed {$seed} D{$id} {$from}: ⛔ বকেয়া ≠ শুরুর + লিফটিং − মেলা আদায়");
                foreach (['secondary', 'delivery', 'return'] as $kind) {
                    $this->same($this->sum($id, $kind, $from, $to), $r->getAttribute($kind.'_total'), "seed {$seed} D{$id}: {$kind} আলাদা কলামে");
                }
            }

            // ⓘ গোটা তালিকার মোট = সারিগুলোর যোগ, প্রতিটা ঘরে
            $totals = $book->totals($query);
            foreach (DistributorBook::FIGURES as $figure) {
                $this->same(Money::sumOf($rows->all(), fn ($r) => (string) $r->getAttribute($figure)), $totals[$figure], "seed {$seed} {$from}: মোট {$figure}");
            }
        }

        // ⓘ গত মাসের শেষ বকেয়া = এ মাসের শুরুর বকেয়া
        $nov = $book->query(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))->get()->keyBy('id');
        $dec = $book->query(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-17'))->get()->keyBy('id');
        foreach (array_keys($this->openingDue) as $id) {
            $this->same((string) $nov[$id]->getAttribute('due'), $dec[$id]->getAttribute('opening'), "seed {$seed} D{$id}: ⛔ নভেম্বরের শেষ বকেয়া ≠ ডিসেম্বরের শুরুর বকেয়া");
        }
    }

    #[DataProvider('seeds')]
    public function test_the_forecast_adds_up_for_any_entries(int $seed): void
    {
        $this->world($seed);
        $board = app(ForecastBoard::class)->build('primary', 'area');
        $total = $board['total'];

        $this->assertSame(17, $board['days_passed']);
        $this->assertSame(31, $board['days_in_month']);

        $soFar = $this->sum(null, 'primary', '2026-12-01', '2026-12-17');
        $before = $this->sum(null, 'primary', '2026-09-01', '2026-11-30');
        $target = Money::sumOf($this->liftingTarget, fn ($a) => $a);
        $pace = bcdiv(bcmul($soFar, '31', Money::SCALE), '17', Money::SCALE);

        $this->same($soFar, $total['so_far'], "seed {$seed}: এ পর্যন্ত = অনুমোদিত লিফটিং ১–১৭ ডিসেম্বর");
        $this->same(Money::sumOf($board['rows'], fn ($r) => $r['so_far']), $total['so_far'], "seed {$seed}: সারির যোগ = মোট");
        $this->same($pace, $total['pace'], "seed {$seed}: গতি = এ পর্যন্ত × ৩১ ÷ ১৭");
        $this->same($target, (string) $total['target'], "seed {$seed}: লক্ষ্য = অনুমোদিত সংস্করণের ডিসেম্বরের লিফটিং-লক্ষ্য");
        $this->same(bcsub($target, $pace, Money::SCALE), (string) $total['short'], "seed {$seed}: ঘাটতি = লক্ষ্য − গতি");
        $this->same(bcdiv(bcmul($pace, '100', Money::SCALE), $target, Money::SCALE), (string) $total['percent'], "seed {$seed}: % = গতি × ১০০ ÷ লক্ষ্য");

        // ⓘ সারির গতি আর গড় প্রতিটা চার দশমিকে কাটা, তাই যোগে সারিপ্রতি ০.০০০১ পর্যন্ত ফারাক চলে — বেশি নয়
        $slack = bcmul('0.0001', (string) max(1, count($board['rows'])), Money::SCALE);
        $this->near($total['pace'], Money::sumOf($board['rows'], fn ($r) => $r['pace']), $slack, "seed {$seed}: সারির গতির যোগ ≈ মোটের গতি");
        $this->near(bcdiv($before, '3', Money::SCALE), $total['average'], $slack, "seed {$seed}: গড় = সেপ্টেম্বর–নভেম্বর ÷ ৩");
        foreach ($board['rows'] as $row) {
            $this->assertGreaterThanOrEqual(0, bccomp($row['pace'], $row['so_far'], Money::SCALE), "seed {$seed}: গতি কখনো এ পর্যন্তর কম নয়");
        }
    }

    /** একটা এলোমেলো জগৎ — ৩ এলাকা, ৫ ডিস্ট্রিবিউটর, সেপ্টেম্বর–ডিসেম্বরের ৪০–৯০টা এন্ট্রি, সব ধরন ও অবস্থা */
    private function world(int $seed): void
    {
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-17 11:00:00');
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        mt_srand($seed);
        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $territories = [];
        foreach (['MIR', 'UTT', 'GUL'] as $code) {
            $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => $code, 'name_bn' => $code]);
            $territories[] = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => $code.'-1', 'name_bn' => $code.'-১'])->id;
        }

        $plan = TargetPlan::query()->forceCreate(['year' => 2026, 'version' => 1, 'status' => 'approved']);
        $draft = TargetPlan::query()->forceCreate(['year' => 2026, 'version' => 2, 'status' => 'draft']);
        foreach (range(1, 5) as $n) {
            $opening = $this->money(0, 50_000_000);
            $d = Distributor::query()->create(['code' => 'D-'.$seed.'-'.$n, 'name' => 'ডিস্ট্রি. '.$n,
                'territory_id' => $territories[mt_rand(0, 2)], 'opening_due' => $opening]);
            $this->openingDue[$d->id] = $opening;
            $this->liftingTarget[$d->id] = $this->money(100_000, 900_000_000);
            $plan->targets()->create(['month' => 12, 'kind' => 'lifting', 'distributor_id' => $d->id, 'amount' => $this->liftingTarget[$d->id]]);
            // ⛔ গোনা নয়: অন্য মাসের লক্ষ্য, খসড়া সংস্করণের লক্ষ্য
            $plan->targets()->create(['month' => 11, 'kind' => 'lifting', 'distributor_id' => $d->id, 'amount' => '999']);
            $draft->targets()->create(['month' => 12, 'kind' => 'lifting', 'distributor_id' => $d->id, 'amount' => '777']);
        }

        $ids = array_keys($this->openingDue);
        foreach (range(1, mt_rand(40, 90)) as $_) {
            $kind = Entry::KINDS[mt_rand(0, count(Entry::KINDS) - 1)];
            $row = [
                'd' => $ids[mt_rand(0, count($ids) - 1)],
                'kind' => $kind,
                'date' => Carbon::parse('2026-09-01')->addDays(mt_rand(0, 107))->toDateString(), // ১ সেপ্টেম্বর – ১৭ ডিসেম্বর
                'amount' => $this->money(1, 300_000_00),
                'status' => self::STATUSES[mt_rand(0, count(self::STATUSES) - 1)],
                'match' => $kind === 'collection' ? self::MATCHES[mt_rand(0, count(self::MATCHES) - 1)] : null,
            ];
            $e = new Entry(['kind' => $row['kind'], 'mode' => 'value', 'entry_date' => $row['date'], 'distributor_id' => $row['d'], 'source' => 'office']);
            $e->forceFill(['status' => $row['status'], 'gross_amount' => $row['amount'], 'net_amount' => $row['amount'], 'match_status' => $row['match']])->save();
            $this->made[] = $row;
        }
    }

    /** আলাদা হিসাব: অনুমোদিত, ধরন মেলে, আদায় হলে কেবল ব্যাংকে মেলা; $from null = শুরু থেকে $to-এর আগের দিন পর্যন্ত */
    private function sum(?int $distributor, string $kind, ?string $from, string $to): string
    {
        $total = '0';
        foreach ($this->made as $e) {
            if ($e['status'] !== 'approved' || $e['kind'] !== $kind || ($distributor !== null && $e['d'] !== $distributor)) {
                continue;
            }
            if ($kind === 'collection' && $e['match'] !== 'matched') {
                continue;
            }
            $inside = $from === null ? $e['date'] < $to : ($e['date'] >= $from && $e['date'] <= $to);
            if ($inside) {
                $total = bcadd($total, $e['amount'], Money::SCALE);
            }
        }

        return $total;
    }

    /** পয়সাসহ টাকা, $lo–$hi পয়সার মধ্যে */
    private function money(int $lo, int $hi): string
    {
        return bcdiv((string) mt_rand($lo, $hi), '100', 2);
    }

    private function same(string $expected, mixed $actual, string $why): void
    {
        $this->assertSame(0, bccomp($expected, (string) $actual, Money::SCALE), "{$why}: চাওয়া {$expected}, পাওয়া {$actual}");
    }

    private function near(string $a, string $b, string $slack, string $why): void
    {
        $gap = bcsub($a, $b, Money::SCALE);
        $gap = str_starts_with($gap, '-') ? substr($gap, 1) : $gap;
        $this->assertLessThanOrEqual(0, bccomp($gap, $slack, Money::SCALE), "{$why}: {$a} বনাম {$b}, ফারাক {$gap} > {$slack}");
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
