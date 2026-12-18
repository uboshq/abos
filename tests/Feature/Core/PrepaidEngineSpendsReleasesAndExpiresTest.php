<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Prepaid\Contracts\PrepaidBooks;
use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Core\Engines\Prepaid\UseLine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\TestCase;

/**
 * ⭐ আগাম-ইঞ্জিন ([[PrepaidEngine]]) — মডিউল ছাড়া, স্মৃতির দোকান আর খাতা দিয়ে: ভাগের অঙ্ক, আয়ের শাখা, পরিবার,
 * একই চাপ একবার, ফেরানো নতুন সারিতে, ওয়ালেটের সীমা, সদস্যপদের দিনের আয়, মেয়াদের breakage।
 */
final class PrepaidEngineSpendsReleasesAndExpiresTest extends TestCase
{
    private MemoryPrepaidStore $store;

    private MemoryPrepaidBooks $books;

    private PrepaidEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = new MemoryPrepaidStore;
        $this->books = new MemoryPrepaidBooks;
        $this->engine = new PrepaidEngine($this->store, $this->books);
    }

    private function package(int $id, string $price, int $sessions, ?string $expires = null): void
    {
        $this->store->holdings[Holding::PACKAGE.':'.$id] = new Holding(Holding::PACKAGE, $id, 7, 1, $price, '0.0000', $sessions, $sessions,
            Holding::ACTIVE, CarbonImmutable::parse('2027-01-01'), $expires !== null ? CarbonImmutable::parse($expires) : null, 'Pkg');
    }

    public function test_three_sessions_of_a_hundred_release_every_paisa(): void
    {
        $this->package(1, '100.0000', 3);
        $today = CarbonImmutable::parse('2027-02-01');

        foreach (['a', 'b', 'c'] as $k) {
            $this->engine->use(Holding::PACKAGE, 1, 7, 2, 10, 'k-'.$k, today: $today);
        }

        $this->assertSame(['33.3300', '33.3300', '33.3400'], array_column($this->store->lines, 'value'));
        $this->assertSame('100.0000', $this->store->holdings['package:1']->released);
        $this->assertSame(0, $this->store->holdings['package:1']->unitsLeft);

        $this->expectExceptionObject(new PrepaidRefused('not_covered'));
        $this->engine->use(Holding::PACKAGE, 1, 7, 2, 10, 'k-d', today: $today);
    }

    public function test_revenue_goes_to_the_serving_branch_or_the_selling_one(): void
    {
        $this->package(1, '90.0000', 3);
        $this->engine->use(Holding::PACKAGE, 1, 7, 2, 10, 'served', today: CarbonImmutable::parse('2027-02-01'));
        $this->assertSame(2, $this->books->moves[0]['branch']);

        $this->store->revenueRule = 'sold';
        $this->engine->use(Holding::PACKAGE, 1, 7, 2, 10, 'sold', today: CarbonImmutable::parse('2027-02-01'));
        $this->assertSame(1, $this->books->moves[1]['branch']);
    }

    public function test_the_same_press_twice_counts_once(): void
    {
        $this->package(1, '90.0000', 3);
        $a = $this->engine->use(Holding::PACKAGE, 1, 7, 2, 10, 'same', today: CarbonImmutable::parse('2027-02-01'));
        $b = $this->engine->use(Holding::PACKAGE, 1, 7, 2, 10, 'same', today: CarbonImmutable::parse('2027-02-01'));

        $this->assertSame($a, $b);
        $this->assertCount(1, $this->store->lines);
    }

    public function test_family_may_use_others_may_not(): void
    {
        $this->package(1, '90.0000', 3);
        $this->store->family = [7 => [8]];
        $this->engine->use(Holding::PACKAGE, 1, 8, 2, 10, 'kid', today: CarbonImmutable::parse('2027-02-01'));
        $this->assertSame(8, $this->store->lines[0]['customer_id']);

        $this->expectExceptionObject(new PrepaidRefused('not_yours'));
        $this->engine->use(Holding::PACKAGE, 1, 9, 2, 10, 'stranger', today: CarbonImmutable::parse('2027-02-01'));
    }

    public function test_a_reversal_is_a_new_line_and_only_once(): void
    {
        $this->package(1, '90.0000', 3);
        $use = $this->engine->use(Holding::PACKAGE, 1, 7, 2, 10, 'x', today: CarbonImmutable::parse('2027-02-01'));
        $this->engine->reverse($use, 'wrong customer');

        $this->assertCount(2, $this->store->lines);
        $this->assertSame('30.0000', $this->store->lines[0]['value'], 'the first line is untouched');
        $this->assertSame(['-30.0000', -1, $use], [$this->store->lines[1]['value'], $this->store->lines[1]['units'], $this->store->lines[1]['reversal_of']]);
        $this->assertSame('0.0000', $this->store->holdings['package:1']->released);
        $this->assertSame(3, $this->store->holdings['package:1']->unitsLeft);
        $this->assertSame('unrelease', $this->books->moves[1]['type']);

        $this->expectExceptionObject(new PrepaidRefused('already_reversed'));
        $this->engine->reverse($use, 'again');
    }

    public function test_an_expired_package_is_refused_and_its_rest_breaks_or_stays(): void
    {
        $this->package(1, '90.0000', 3, '2027-01-31');
        $this->package(2, '60.0000', 2, '2027-01-31');
        $this->engine->use(Holding::PACKAGE, 2, 7, 2, 10, 'early', today: CarbonImmutable::parse('2027-01-20'));

        try {
            $this->engine->use(Holding::PACKAGE, 1, 7, 2, 10, 'late', today: CarbonImmutable::parse('2027-02-01'));
            $this->fail('an expired package was used');
        } catch (PrepaidRefused $e) {
            $this->assertSame('expired', $e->reason);
        }

        $this->assertSame(2, $this->engine->expire(CarbonImmutable::parse('2027-02-01')));
        $breaks = array_values(array_filter($this->store->lines, fn ($l) => $l['reason'] === UseLine::BREAKAGE));
        $this->assertSame(['90.0000', '30.0000'], array_column($breaks, 'value'));
        $this->assertSame('expired', $this->store->holdings['package:1']->state);
        $this->assertSame(0, $this->engine->expire(CarbonImmutable::parse('2027-02-02')), 'once only');

        $this->package(3, '50.0000', 1, '2027-01-31');
        $this->store->breakage = 'never';
        $this->engine->expire(CarbonImmutable::parse('2027-02-01'));
        $this->assertSame('expired', $this->store->holdings['package:3']->state);
        $this->assertSame('50.0000', $this->store->holdings['package:3']->left(), 'kept as a liability');
    }

    public function test_a_wallet_spends_up_to_its_balance(): void
    {
        $this->store->holdings['wallet:5'] = new Holding(Holding::WALLET, 5, 7, 1, '0.0000', '0.0000', 0, 0, Holding::ACTIVE);
        $this->engine->topUp(5, '500');
        $this->engine->use(Holding::WALLET, 5, 7, 2, null, 'w1', amount: '120.50');

        $this->assertSame('379.5000', $this->store->holdings['wallet:5']->left());

        $this->expectExceptionObject(new PrepaidRefused('too_much'));
        $this->engine->use(Holding::WALLET, 5, 7, 2, null, 'w2', amount: '400');
    }

    public function test_a_membership_earns_day_by_day_and_all_on_its_last_day(): void
    {
        // 1–10 Jan = 10 days at 1,000
        $this->store->holdings['membership:4'] = new Holding(Holding::MEMBERSHIP, 4, 7, 3, '1000.0000', '0.0000', 0, 0, Holding::ACTIVE,
            CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-10'));

        $this->assertSame(1, $this->engine->accrue(CarbonImmutable::parse('2027-01-03')));
        $this->assertSame('300.0000', $this->store->holdings['membership:4']->released);
        $this->assertSame(0, $this->engine->accrue(CarbonImmutable::parse('2027-01-03')), 'once a day');
        $this->assertSame(3, $this->books->moves[0]['branch'], 'membership revenue stays with the selling branch');

        $this->engine->accrue(CarbonImmutable::parse('2027-01-10'));
        $this->assertSame('1000.0000', $this->store->holdings['membership:4']->released);

        $this->expectExceptionObject(new PrepaidRefused('wrong_kind'));
        $this->engine->use(Holding::MEMBERSHIP, 4, 7, 3, 10, 'm', today: CarbonImmutable::parse('2027-01-05'));
    }
}

/** স্মৃতির দোকান — ইঞ্জিনের নিয়ম পরখের জন্য, টেবিল ছাড়া। */
final class MemoryPrepaidStore implements PrepaidStore
{
    /** @var array<string, Holding> */
    public array $holdings = [];

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    /** @var array<int, list<int>> মালিক => পরিবারের যারা ব্যবহার করতে পারেন */
    public array $family = [];

    public string $revenueRule = 'served';

    public string $breakage = 'on_expiry';

    public function lockHolding(string $kind, int $id): Holding
    {
        return $this->holdings[$kind.':'.$id] ?? throw new ModelNotFoundException;
    }

    public function findUse(string $idempotencyKey): ?int
    {
        foreach ($this->lines as $i => $l) {
            if ($l['key'] === $idempotencyKey) {
                return $i + 1;
            }
        }

        return null;
    }

    public function covers(Holding $holding, ?int $serviceId): bool
    {
        return $holding->kind === Holding::WALLET || ($serviceId === 10 && $holding->unitsLeft > 0);
    }

    public function mayUse(Holding $holding, int $customerId): bool
    {
        return $customerId === $holding->customerId || in_array($customerId, $this->family[$holding->customerId] ?? [], true);
    }

    public function branchAllowed(Holding $holding, int $branchId): bool
    {
        return true;
    }

    public function insertUse(UseLine $line): int
    {
        $this->lines[] = ['key' => $line->idempotencyKey, 'kind' => $line->kind, 'holding_id' => $line->holdingId, 'reason' => $line->reason,
            'customer_id' => $line->customerId, 'branch_id' => $line->branchId, 'revenue_branch_id' => $line->revenueBranchId,
            'units' => $line->units, 'value' => $line->value, 'service_id' => $line->serviceId, 'reversal_of' => $line->reversalOf];
        $h = $this->holdings[$line->kind.':'.$line->holdingId];
        $this->holdings[$line->kind.':'.$line->holdingId] = new Holding($h->kind, $h->id, $h->customerId, $h->soldBranchId, $h->price,
            bcadd($h->released, $line->value, 4), $h->unitsTotal, $h->unitsLeft - $line->units, $h->state, $h->startsOn, $h->expiresOn, $h->label);

        return count($this->lines);
    }

    public function lockUse(int $useId): array
    {
        $l = $this->lines[$useId - 1] ?? throw new ModelNotFoundException;
        $reversed = array_filter($this->lines, fn ($x) => $x['reversal_of'] === $useId) !== [];

        return ['kind' => $l['kind'], 'holding_id' => $l['holding_id'], 'reason' => $l['reason'], 'customer_id' => $l['customer_id'],
            'branch_id' => $l['branch_id'], 'revenue_branch_id' => $l['revenue_branch_id'], 'units' => $l['units'], 'value' => $l['value'],
            'service_id' => $l['service_id'], 'reversed' => $reversed];
    }

    public function addValue(string $kind, int $id, string $amount, ?string $sourceType, ?int $sourceId): void
    {
        $h = $this->holdings[$kind.':'.$id];
        $this->holdings[$kind.':'.$id] = new Holding($h->kind, $h->id, $h->customerId, $h->soldBranchId, bcadd($h->price, $amount, 4),
            $h->released, $h->unitsTotal, $h->unitsLeft, $h->state, $h->startsOn, $h->expiresOn, $h->label);
    }

    public function dueToExpire(CarbonImmutable $today, int $limit): array
    {
        $out = [];
        foreach ($this->holdings as $h) {
            if ($h->state === Holding::ACTIVE && $h->expiredOn($today)) {
                $out[] = [$h->kind, $h->id];
            }
        }

        return $out;
    }

    public function accruing(CarbonImmutable $today, int $limit): array
    {
        return array_values(array_map(fn (Holding $h) => $h->id,
            array_filter($this->holdings, fn (Holding $h) => $h->kind === Holding::MEMBERSHIP && $h->state === Holding::ACTIVE)));
    }

    public function close(string $kind, int $id, string $state): void
    {
        $h = $this->holdings[$kind.':'.$id];
        $this->holdings[$kind.':'.$id] = new Holding($h->kind, $h->id, $h->customerId, $h->soldBranchId, $h->price, $h->released,
            $h->unitsTotal, $h->unitsLeft, $state, $h->startsOn, $h->expiresOn, $h->label);
    }

    public function revenueBranchRule(): string
    {
        return $this->revenueRule;
    }

    public function breakageRule(): string
    {
        return $this->breakage;
    }

    public function holdingsFor(int $customerId): array
    {
        return array_values($this->holdings);
    }
}

/** স্মৃতির খাতা — কোন শাখায় কত গেল। */
final class MemoryPrepaidBooks implements PrepaidBooks
{
    /** @var list<array{type: string, branch: ?int, amount: string}> */
    public array $moves = [];

    public function release(Holding $holding, int $branchId, string $amount, string $memo): ?int
    {
        $this->moves[] = ['type' => 'release', 'branch' => $branchId, 'amount' => $amount];

        return count($this->moves);
    }

    public function unrelease(Holding $holding, int $branchId, string $amount, string $memo): ?int
    {
        $this->moves[] = ['type' => 'unrelease', 'branch' => $branchId, 'amount' => $amount];

        return count($this->moves);
    }

    public function breakage(Holding $holding, string $amount, string $memo): ?int
    {
        $this->moves[] = ['type' => 'breakage', 'branch' => $holding->soldBranchId, 'amount' => $amount];

        return count($this->moves);
    }
}
