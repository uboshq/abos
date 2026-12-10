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
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\DepotBoard;
use App\Modules\SalesIntel\Services\TargetPace;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ ডিপো ও SR-এর মাসের চিত্র (নমুনা v6-এর পর্দা ২৮) — property test: যেকোনো এন্ট্রিতে প্রতিটা অঙ্ক আলাদা হাতে গোনা যোগের সমান।
 *
 * ⛔ সূত্রগুলো:
 * - ডিপোর অঙ্ক = সেই ডিপোর অনুমোদিত সেকেন্ডারির নিট যোগ (অন্য ধরন, অন্য অবস্থা, সময়ের বাইরে — কিছুই নয়)।
 * - মোট = ডিপোর অঙ্কগুলোর যোগ; ভাগ % = অঙ্ক × ১০০ ÷ মোট; ভাগগুলোর যোগ ১০০ (চার দশমিকে কাটায় সারিপ্রতি ০.০০০১ পর্যন্ত কম)।
 * - উৎস = যে পথে টাকার এন্ট্রি এসেছে, কেবল সেগুলো।
 * - SR-এর লক্ষ্য = অনুমোদিত সংস্করণের এই মাসের SR-লক্ষ্য (খসড়া বা অন্য মাস নয়); লক্ষ্যের % = অর্জন × ১০০ ÷ লক্ষ্য।
 * - share(): মোট শূন্য হলে null; অংশ ≤ মোট হলে ০ থেকে ১০০।
 */
final class TheDepotBoardAddsUpForAnyEntriesTest extends TestCase
{
    use RefreshDatabase;

    private const STATUSES = ['draft', 'submitted', 'returned', 'rejected', 'approved', 'approved', 'approved'];

    private const SOURCES = ['sr', 'distributor', 'office', 'abos'];

    /** @var list<array{d: int, sr: int|null, kind: string, date: string, amount: string, status: string, source: string}> */
    private array $made = [];

    /** @var array<int, string> */
    private array $srTarget = [];

    public static function seeds(): iterable
    {
        foreach (range(1, 25) as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: ?string}> */
    public static function shares(): iterable
    {
        yield 'zero whole' => ['5', '0', null];
        yield 'all' => ['250.5', '250.5', '100.0000'];
        yield 'none' => ['0', '1000', '0.0000'];
        yield 'paisa' => ['0.01', '3', '0.3333'];
        yield 'sample city' => ['386200', '1600000', '24.1375'];
    }

    #[DataProvider('shares')]
    public function test_the_share_formula(string $part, string $whole, ?string $expected): void
    {
        $this->assertSame($expected, DepotBoard::share($part, $whole));
    }

    public function test_share_stays_between_0_and_100_and_sum_never_floats(): void
    {
        mt_srand(7);
        foreach (range(1, 500) as $_) {
            $whole = $this->money(1, 900_000_000);
            $part = bcdiv(bcmul($whole, (string) mt_rand(0, 1000), Money::SCALE), '1000', 2);
            $s = DepotBoard::share($part, $whole);
            $this->assertNotNull($s);
            $this->assertGreaterThanOrEqual(0, bccomp($s, '0', Money::SCALE));
            $this->assertLessThanOrEqual(0, bccomp($s, '100', Money::SCALE), "{$part} ÷ {$whole}");
        }
        $this->assertSame('0.3000', DepotBoard::sum(['0.1', '0.2']), '⛔ ০.১ + ০.২ ভাসমান ভগ্নাংশে যোগ হলো');
    }

    #[DataProvider('seeds')]
    public function test_the_depot_board_adds_up_for_any_entries(int $seed): void
    {
        $this->world($seed);
        $board = app(DepotBoard::class);
        $from = Carbon::parse('2026-12-01');
        $to = Carbon::parse('2026-12-17');

        $out = $board->depots($from, $to);
        $want = [];
        $sources = [];
        foreach ($this->counted() as $r) {
            $want[$r['d']] = bcadd($want[$r['d']] ?? '0', $r['amount'], Money::SCALE);
            $sources[$r['d']][$r['source']] = true;
        }

        $this->assertCount(count($want), $out['rows'], "seed {$seed}: যে ডিপোর অনুমোদিত সেকেন্ডারি আছে তারই সারি");
        $this->same(DepotBoard::sum($want), $out['total'], "seed {$seed}: মোট = অনুমোদিত সেকেন্ডারির যোগ");
        $this->same(DepotBoard::sum(array_column($out['rows'], 'total')), $out['total'], "seed {$seed}: ⛔ ডিপোগুলোর যোগ ≠ মোট");

        $shares = '0';
        $previous = null;
        foreach ($out['rows'] as $row) {
            $this->same($want[$row['id']], $row['total'], "seed {$seed} D{$row['id']}: ডিপোর অঙ্ক");
            $this->same((string) DepotBoard::share($want[$row['id']], $out['total']), (string) $row['share'], "seed {$seed} D{$row['id']}: ভাগ %");
            $expected = array_keys($sources[$row['id']]);
            sort($expected);
            $this->assertSame($expected, $row['sources'], "seed {$seed} D{$row['id']}: উৎস");
            if ($previous !== null) {
                $this->assertGreaterThanOrEqual(0, bccomp($previous, $row['total'], Money::SCALE), "seed {$seed}: বড় থেকে ছোট");
            }
            $previous = $row['total'];
            $shares = bcadd($shares, (string) $row['share'], Money::SCALE);
        }
        if ($out['rows'] !== []) {
            $gap = bcsub('100', $shares, Money::SCALE);
            $this->assertGreaterThanOrEqual(0, bccomp($gap, '0', Money::SCALE), "seed {$seed}: ভাগের যোগ ১০০ ছাড়াল");
            $this->assertLessThanOrEqual(0, bccomp($gap, bcmul('0.0001', (string) count($out['rows']), Money::SCALE), Money::SCALE), "seed {$seed}: ভাগের যোগ ≈ ১০০");
        }

        foreach ($board->topSrs($from, $to, 50) as $s) {
            $sum = '0';
            foreach ($this->counted() as $r) {
                if ($r['sr'] === $s['id']) {
                    $sum = bcadd($sum, $r['amount'], Money::SCALE);
                }
            }
            $this->same($sum, $s['total'], "seed {$seed} SR{$s['id']}: SR-এর অঙ্ক");
            $this->same($this->srTarget[$s['id']], (string) $s['target'], "seed {$seed} SR{$s['id']}: লক্ষ্য = অনুমোদিত সংস্করণের ডিসেম্বর");
            $this->same((string) TargetPace::achievement($sum, $this->srTarget[$s['id']]), (string) $s['achieved'], "seed {$seed} SR{$s['id']}: লক্ষ্যের %");
        }
        $this->same(DepotBoard::sum($this->srTarget), (string) $board->monthTarget($from), "seed {$seed}: মাসের লক্ষ্য = SR-লক্ষ্যের যোগ");
    }

    public function test_the_page_opens_with_the_check_line_and_is_shut_without_the_report_key(): void
    {
        $this->world(3);
        $page = $this->get(route('sales_intel.board.index'))->assertOk();
        $page->assertSee(__('sales_intel::board.by_depot'))->assertSee(__('sales_intel::board.top_srs'));
        $this->get(route('sales_intel.board.index', ['tab' => 'last']))->assertOk();

        $clerk = User::factory()->create();
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($clerk)->get(route('sales_intel.board.index'))->assertForbidden();
    }

    /** @return list<array{d: int, sr: int|null, kind: string, date: string, amount: string, status: string, source: string}> */
    private function counted(): array
    {
        return array_values(array_filter($this->made, fn ($r) => $r['kind'] === 'secondary' && $r['status'] === 'approved'
            && $r['date'] >= '2026-12-01' && $r['date'] <= '2026-12-17'));
    }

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
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-1', 'name_bn' => 'মিরপুর-১'])->id;

        $plan = TargetPlan::query()->forceCreate(['year' => 2026, 'version' => 1, 'status' => 'approved']);
        $draft = TargetPlan::query()->forceCreate(['year' => 2026, 'version' => 2, 'status' => 'draft']);
        $depots = [];
        foreach (range(1, 5) as $n) {
            $depots[] = Distributor::query()->create(['code' => 'D-'.$seed.'-'.$n, 'name' => 'ডিপো '.$n, 'territory_id' => $territory])->id;
        }
        $srs = [];
        foreach (range(1, 6) as $n) {
            $sr = TeamMember::query()->create(['code' => 'SR-'.$seed.'-'.$n, 'name' => 'SR '.$n, 'position' => 'sr']);
            $srs[] = $sr->id;
            $this->srTarget[$sr->id] = $this->money(1, 50_000_000);
            $plan->targets()->create(['month' => 12, 'kind' => 'secondary', 'sr_member_id' => $sr->id, 'amount' => $this->srTarget[$sr->id]]);
            // ⛔ গোনা নয়: অন্য মাস, খসড়া সংস্করণ
            $plan->targets()->create(['month' => 11, 'kind' => 'secondary', 'sr_member_id' => $sr->id, 'amount' => '999']);
            $draft->targets()->create(['month' => 12, 'kind' => 'secondary', 'sr_member_id' => $sr->id, 'amount' => '777']);
        }

        foreach (range(1, mt_rand(30, 80)) as $_) {
            $row = [
                'd' => $depots[mt_rand(0, 4)],
                'sr' => mt_rand(0, 5) === 0 ? null : $srs[mt_rand(0, 5)],
                'kind' => Entry::KINDS[mt_rand(0, count(Entry::KINDS) - 1)],
                'date' => Carbon::parse('2026-11-20')->addDays(mt_rand(0, 27))->toDateString(), // ২০ নভেম্বর – ১৭ ডিসেম্বর
                'amount' => $this->money(1, 300_000_00),
                'status' => self::STATUSES[mt_rand(0, count(self::STATUSES) - 1)],
                'source' => self::SOURCES[mt_rand(0, 3)],
            ];
            $e = new Entry(['kind' => $row['kind'], 'mode' => 'value', 'entry_date' => $row['date'], 'distributor_id' => $row['d'],
                'sr_member_id' => $row['sr'], 'source' => $row['source']]);
            $e->forceFill(['status' => $row['status'], 'gross_amount' => $row['amount'], 'net_amount' => $row['amount']])->save();
            $this->made[] = $row;
        }
    }

    /** পয়সাসহ টাকা — ছোট থেকে বড় (পয়সায়), লেখা হিসেবে */
    private function money(int $min, int $max): string
    {
        return bcdiv((string) mt_rand($min, $max), '100', 2);
    }

    private function same(string $expected, mixed $actual, string $why): void
    {
        $this->assertSame(0, bccomp($expected, (string) $actual, Money::SCALE), "{$why}: চাই {$expected}, পেলাম {$actual}");
    }
}
