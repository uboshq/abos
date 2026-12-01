<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ মজুদের পাহারা প্রতিটা ভগ্নাংশে থামে, আর থামার বার্তায় সংখ্যাটা ঠিক যেমন আছে তেমন — "8.25", "8.2500" নয়; "7", "7." নয়;
 * "0", ফাঁকা নয় (Infection inf2d, ২৯ নভেম্বর ২০২৬: StockService-এ টিকে থাকা mutant — বাছা লটে আটকানো/তোলা হয়নি,
 * বিক্রয়যোগ্য, লটের তাক, আটকানো, আর ০.০০০৪-এর চলাচল)।
 *
 * ⓘ বার্তা পুরোটা মেলানো হয় `__()` দিয়ে বানিয়ে — ভাষা যাই হোক, সংখ্যার চেহারা একই।
 */
final class TheStockGuardsNameEveryFractionTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
    }

    public function test_a_chosen_lot_that_is_held_says_how_much_is_held_and_how_much_can_go(): void
    {
        $p = $this->product(lots: true);

        // ⓘ তাকে ১০.৫, আটকানো ২.২৫ — বেচা যায় ৮.২৫; চাওয়া ৯
        $a = $this->lotWith($p, 'A', floor: '10.5', hold: '2.25');
        $this->assertSays('qty', $this->held($a, '8.25', '2.25'), fn () => $this->sell($p, '9', $a));

        // ⓘ গোটা সংখ্যা — "7" আর "3", "7." বা "7.0000" নয়
        $b = $this->lotWith($p, 'B', floor: '10', hold: '3');
        $this->assertSays('qty', $this->held($b, '7', '3'), fn () => $this->sell($p, '8', $b));

        // ⓘ পুরোটাই আটকানো — বেচা যায় "0", ফাঁকা নয়
        $c = $this->lotWith($p, 'C', floor: '5', hold: '5');
        $this->assertSays('qty', $this->held($c, '0', '5'), fn () => $this->sell($p, '1', $c));

        // ⓘ বেচা যায় ৮.২৫০৪, চাওয়া ৮.২৫০৫ — চতুর্থ ঘরেই কম
        $d = $this->lotWith($p, 'D', floor: '10.5', hold: '2.2496');
        $this->assertSays('qty', $this->held($d, '8.2504', '2.2496'), fn () => $this->sell($p, '8.2505', $d));

        // ⓘ তাকে ঠিক চাওয়ার সমান (১০), তার ১ আটকানো — কারণটা "আটকানো", "কম" নয়
        $e = $this->lotWith($p, 'E', floor: '10', hold: '1');
        $this->assertSays('qty', $this->held($e, '9', '1'), fn () => $this->sell($p, '10', $e));

        // ⓘ তাকে ১০.৫, চাওয়া ১০.৫০০৪, কিছু আটকানো নয় — কারণটা "কম"
        $f = $this->lotWith($p, 'F', floor: '10.5');
        $this->assertSays('qty', __('inventory::validation.chosen_lot_short', ['lot' => $f->batch_no, 'available' => '10.5']),
            fn () => $this->sell($p, '10.5004', $f));
    }

    public function test_a_chosen_lot_not_yet_on_the_shelf_says_how_much_is_waiting(): void
    {
        $p = $this->product(lots: true);

        $g = $this->lotWith($p, 'G', floor: '2.5', unplaced: '1.25');
        $this->assertSays('qty', $this->waiting($g, '1.25', '2.5'), fn () => $this->sell($p, '3', $g));

        // ⓘ কেবল ০.০০০৪ অপেক্ষায়, তাকে কিছু নেই — "0" বেচা যায়, ০.০০০৪ অপেক্ষায়
        $h = $this->lotWith($p, 'H', unplaced: '0.0004');
        $this->assertSays('qty', $this->waiting($h, '0.0004', '0'), fn () => $this->sell($p, '1', $h));
    }

    public function test_a_sale_from_what_is_available_names_the_available_to_the_last_digit(): void
    {
        // ⓘ তাকে ১০, অন্য আদেশে ধরা ৭.৫ — বেচা যায় ২.৫
        $p = $this->plainWith(floor: '10', reservedForOthers: '7.5');
        $this->assertSays('qty', $this->available($p, '2.5'), fn () => $this->sell($p, '3', available: true));
        $this->assertSays('qty', $this->available($p, '2.5'), fn () => $this->sell($p, '2.5004', available: true));
        $this->assertInstanceOf(StockMovement::class, $this->sell($p, '2.5', available: true)[0]);

        $this->assertSays('qty', $this->available($q = $this->plainWith(floor: '10', reservedForOthers: '8'), '2'),
            fn () => $this->sell($q, '3', available: true));

        // ⓘ ধরা তাকের চেয়ে বেশি (−২) — বার্তায় "0"
        $this->assertSays('qty', $this->available($r = $this->plainWith(floor: '10', reservedForOthers: '12'), '0'),
            fn () => $this->sell($r, '1', available: true));

        // ⓘ তাকে ১০, অন্যের ধরা ৭.৪৯৯৬, নিজের DO-তে ধরা ২.০০০৫ — বাকি ০.৪৯৯৯ + নিজের ২.০০০৫ = ২.৫০০৪ বেচা যায়
        $s = $this->plainWith(floor: '10', reservedForOthers: '7.4996');
        $this->stock()->move(product: $s, warehouse: $this->warehouse, sourceType: 'test_do', sourceId: 9, reserved: '2.0005');
        $this->assertInstanceOf(StockMovement::class, $this->sell($s, '2.5004', available: true, own: [['test_do', 9]])[0],
            '⛔ নিজের DO-র ভগ্নাংশ গোনা হল না।');

        // ⓘ তাকে ১, অন্যের ধরা ০.৯৯৯৬, নিজের DO-তে কেবল ০.০০০৪ — তবু সেটা এই বিক্রির
        $t = $this->plainWith(floor: '1', reservedForOthers: '0.9996');
        $this->stock()->move(product: $t, warehouse: $this->warehouse, sourceType: 'test_do', sourceId: 10, reserved: '0.0004');
        $this->assertInstanceOf(StockMovement::class, $this->sell($t, '0.0004', available: true, own: [['test_do', 10]])[0],
            '⛔ নিজের DO-র ০.০০০৪ "কিছু নেই" ধরা হল।');

        // ⓘ ৩ বেরোয়, নিজের ধরা ২.৯৯৯৬ ছাড়ে — বাইরের ০.০০০৪ লাগে, আর বেচা যায় শূন্য
        $u = $this->plainWith(floor: '10', reservedForOthers: '10');
        $this->assertSays('qty', $this->available($u, '0'),
            fn () => $this->stock()->issue(product: $u, warehouse: $this->warehouse, sourceType: 'test_sale', sourceId: 11, qty: '3', reserved: '-2.9996', fromAvailable: true));
    }

    public function test_a_lot_and_a_hold_never_go_below_zero_by_any_fraction(): void
    {
        // ⓘ লট A-তে ২.৫, লট B-তে ১০ — পণ্যের মোট যথেষ্ট, লট A নয়
        $p = $this->product(lots: true);
        $a = $this->lotWith($p, 'LA', floor: '2.5');
        $this->lotWith($p, 'LB', floor: '10');
        $short = __('inventory::validation.lot_floor_short', ['product' => $p->name(), 'lot' => $a->batch_no, 'have' => '2.5000']);
        $this->assertSays('qty', $short, fn () => $this->out($p, floor: '-3', batch: $a));
        $this->assertSays('qty', $short, fn () => $this->out($p, floor: '-2.5004', batch: $a));
        $this->assertInstanceOf(StockMovement::class, $this->out($p, floor: '-2.5', batch: $a));

        // ⓘ আটকানো ১.২৫ — ১.২৫০৪ ছাড়া যায় না, ১.২৫ যায়
        $q = $this->plainWith(floor: '10', hold: '1.25');
        $held = __('inventory::validation.hold_short', ['product' => $q->name(), 'warehouse' => $this->warehouse->name(), 'have' => '1.2500']);
        $this->assertSays('qty', $held, fn () => $this->out($q, hold: '-1.2504'));
        $this->assertInstanceOf(StockMovement::class, $this->out($q, hold: '-1.25'));

        // ⓘ লট A-তে আটকানো ১, লট B-তে ৫ — লট A থেকে ২ ছাড়া যায় না, পণ্যের মোট ৬ হলেও
        $r = $this->product(lots: true);
        $ra = $this->lotWith($r, 'HA', floor: '5', hold: '1');
        $this->lotWith($r, 'HB', floor: '5', hold: '5');
        $this->assertSays('qty', __('inventory::validation.hold_short', ['product' => $r->name(), 'warehouse' => $this->warehouse->name(), 'have' => '1.0000']),
            fn () => $this->out($r, hold: '-2', batch: $ra));
    }

    public function test_one_ten_thousandth_is_a_movement_and_its_shortage_is_refused(): void
    {
        $p = $this->product();

        foreach (['floor', 'reserved', 'hold', 'free', 'freeReserved', 'unplaced', 'unplacedFree'] as $field) {
            $this->assertInstanceOf(StockMovement::class, $this->out($p, ...[$field => '0.0004']), "⛔ {$field}-এ ০.০০০৪ \"কিছুই নড়েনি\" ধরা হল।");
        }

        $this->assertSays('qty', __('inventory::validation.nothing_moves'), fn () => $this->out($p));

        // ⓘ খালি পণ্য — ০.০০০৪-ও বেরোয় না, আটকানো থেকে ছাড়ে না, ফ্রি থেকে দেয় না
        $empty = $this->product();
        $this->assertThrows(fn () => $this->out($empty, floor: '-0.0004'), ValidationException::class);
        $this->assertThrows(fn () => $this->out($empty, hold: '-0.0004'), ValidationException::class);
        $this->assertThrows(fn () => $this->out($empty, free: '-0.0004'), ValidationException::class);
        $this->assertSame(0, StockMovement::query()->where('product_id', $empty->id)->count(), '⛔ খালি পণ্যে ঋণাত্মক সারি পড়ল।');
    }

    /**
     * ⭐ শেষ এককটা আর ঠিক সমান পরিমাণ সবসময় যায় — পাহারা "বেশি" চাইলে থামে, "সমান" চাইলে নয় (Infection inf2s, ৩০ নভেম্বর
     * ২০২৬: `>`→`>=` আর `<=`→`<` টিকে ছিল — তাক, ফ্রি, আটকানো)।
     */
    public function test_the_exact_balance_always_goes_and_nothing_is_never_held(): void
    {
        $p = $this->plainWith(floor: '10');
        $this->assertInstanceOf(StockMovement::class, $this->out($p, floor: '-10'), '⛔ তাকের পুরো ১০ বের করা গেল না।');

        $f = $this->product();
        $this->out($f, free: '3');
        $this->assertInstanceOf(StockMovement::class, $this->out($f, free: '-3'), '⛔ ফ্রি ভাণ্ডারের পুরো ৩ দেওয়া গেল না।');

        // ⓘ বেচা যায় ৬ (তাক ১০ − ধরা ৪) — ঠিক ৬ আটকানো যায়
        $h = $this->plainWith(floor: '10', reservedForOthers: '4');
        $this->assertInstanceOf(StockMovement::class, $this->hold($h, '6'), '⛔ যা বেচা যায় ঠিক ততটা আটকানো গেল না।');

        $this->assertSays('qty', __('inventory::validation.hold_needs_quantity'), fn () => $this->hold($this->plainWith(floor: '5'), '0'));
        $this->assertSays('qty', __('inventory::validation.hold_needs_quantity'), fn () => $this->hold($this->plainWith(floor: '5'), '0.00001'));
        $this->assertInstanceOf(StockMovement::class, $this->hold($this->plainWith(floor: '5'), '0.0004'), '⛔ ০.০০০৪ আটকানো "শূন্য" ধরা হল।');

        // ⓘ বেচা যায় ৫, চাওয়া ৫.০০০৪ — চতুর্থ ঘরেই বেশি
        $this->assertSays('qty', __('inventory::validation.not_enough_available', ['available' => '5.0000']),
            fn () => $this->hold($this->plainWith(floor: '5'), '5.0004'));
    }

    /** ⭐ আটকানোর কাগজ — না বললে `stock_hold` আর পণ্যের id; বললে ঠিক যেটা বলা হল (অডিট গ৩; Infection inf2s)। */
    public function test_a_hold_is_booked_on_the_paper_it_names(): void
    {
        $p = $this->plainWith(floor: '10');

        $plain = $this->hold($p, '2');
        $this->assertSame([StockService::HOLD, $p->id], [$plain->source_type, (int) $plain->source_id]);

        $named = $this->hold($p, '3', sourceType: 'quality_wait', sourceId: 77);
        $this->assertSame(['quality_wait', 77], [$named->source_type, (int) $named->source_id], '⛔ পরিদর্শনের আটকানো সাধারণ আটকানোর নামে বসল।');
    }

    /** ⭐ গোটা সংখ্যার বার্তা — "10", "1" বা "10." নয় (Infection inf2s: লটের আটকানো/অপেক্ষা/কম বার্তায় টিকে থাকা mutant)। */
    public function test_whole_numbers_in_a_lot_refusal_keep_their_zeros(): void
    {
        $p = $this->product(lots: true);

        // ⓘ তাকে ১০, পুরোটাই আটকানো — "আটকানো 10", "1" নয়
        $a = $this->lotWith($p, 'W1', floor: '10', hold: '10');
        $this->assertSays('qty', $this->held($a, '0', '10'), fn () => $this->sell($p, '5', $a));

        // ⓘ তাকে ১, অপেক্ষায় ২০ — "20", "2." নয়
        $b = $this->lotWith($p, 'W2', floor: '1', unplaced: '20');
        $this->assertSays('qty', $this->waiting($b, '20', '1'), fn () => $this->sell($p, '3', $b));

        // ⓘ তাকে ১০, কিছু আটকানো নয় — "10", "10." নয়
        $c = $this->lotWith($p, 'W3', floor: '10');
        $this->assertSays('qty', __('inventory::validation.chosen_lot_short', ['lot' => $c->batch_no, 'available' => '10']), fn () => $this->sell($p, '11', $c));
    }

    /** ⭐ তাক আর ফ্রি ভাণ্ডারের ঘাটতির বার্তা — কোন ঘরে, কোন পণ্য, কোন গুদাম, কত আছে (Infection inf2s: বার্তার ঘর বাদ পড়লেও টিকত)। */
    public function test_a_floor_or_free_shortage_names_the_product_the_warehouse_and_what_is_there(): void
    {
        $p = $this->plainWith(floor: '2');
        $this->assertSays('qty', __('inventory::validation.not_enough_on_floor', ['product' => $p->name(), 'warehouse' => $this->warehouse->name(), 'have' => '2.0000']),
            fn () => $this->out($p, floor: '-3'));

        $f = $this->product();
        $this->out($f, free: '2');
        $this->assertSays('free_qty', __('inventory::validation.not_enough_free', ['product' => $f->name(), 'warehouse' => $this->warehouse->name(), 'have' => '2.0000']),
            fn () => $this->out($f, free: '-3'));
    }

    /**
     * ⭐ চলাচলের সারি গুদামের শাখায় বসে, চালকের শাখায় নয় — আর বলা তারিখে (Infection inf2s: `branch_id` আর `trx_date`-এর
     * `??` উল্টালেও টিকত)।
     */
    public function test_a_movement_sits_in_its_warehouses_branch_on_the_date_it_was_given(): void
    {
        $other = Warehouse::query()->where('code', 'WH-NTK')->firstOrFail();
        $this->assertNotSame((int) CompanyContext::branchId(), (int) $other->branch_id, 'প্রস্তুতিটাই ভুল — অন্য শাখার গুদাম লাগবে।');

        $p = $this->product();
        $m = $this->stock()->move(product: $p, warehouse: $other, sourceType: 'test_move', sourceId: ++$this->n, floor: '1');
        $this->assertSame((int) $other->branch_id, (int) $m->branch_id, '⛔ নেত্রকোনার গুদামের মাল চালকের শাখায় লেখা হল।');

        $yesterday = now()->subDay()->toDateString();
        $d = $this->stock()->move(product: $p, warehouse: $this->warehouse, sourceType: 'test_move', sourceId: ++$this->n, floor: '1', date: $yesterday);
        $this->assertSame($yesterday, Carbon::parse($d->fresh()->trx_date)->toDateString(),'⛔ লেখা তারিখ ফেলে আজকের তারিখ বসল।');
    }

    /** ⭐ বিক্রি নয় এমন বের করা (বিনাশ, ফেরত) "পাওয়া যায়" দেখে না, তাক দেখে — ডিফল্ট `fromAvailable: false` (গ১১; Infection inf2s)। */
    public function test_an_issue_that_is_not_a_sale_looks_at_the_shelf_not_at_what_is_promised(): void
    {
        $p = $this->plainWith(floor: '10', reservedForOthers: '10');
        $out = $this->stock()->issue(product: $p, warehouse: $this->warehouse, sourceType: 'test_disposal', sourceId: ++$this->n, qty: '5');
        $this->assertInstanceOf(StockMovement::class, $out[0], '⛔ তাকে ১০ থাকতেও বিনাশের ৫ "পাওয়া যায় না" বলে থামল।');
    }

    /**
     * ⭐ বাছা লটে ঠিক যতটা আছে, ততটাই যায় — "কম আছে" কেবল কম থাকলে (Infection, ১ ডিসেম্বর ২০২৬: বাছা লটের
     * `bccomp($have, $qty) < 0` → `<= 0` টিকে ছিল — তাহলে লটের শেষ কার্টনটা কখনো বিক্রি হত না)।
     */
    public function test_a_chosen_lot_gives_exactly_what_it_has(): void
    {
        $p = $this->product(lots: true);
        $lot = $this->lotWith($p, 'EX', floor: '10');

        $moves = $this->sell($p, '10', batch: $lot);

        $this->assertCount(1, $moves);
        $this->assertSame((int) $lot->id, (int) $moves[0]->batch_id, '⛔ বাছা লট থেকে যায়নি।');
        $this->assertSame(0, bccomp((string) $moves[0]->floor_change, '-10', 4), '⛔ বাছা লটের পুরো ১০ বের হয়নি।');
    }

    /**
     * ⭐ লট না বললে মেয়াদ পেরোনো লট থেকে বিক্রি হয় না — ডিফল্ট `anyLot: false` (মজুদ ছ১৩; Infection, ১ ডিসেম্বর ২০২৬:
     * ডিফল্ট `true` করলেও টিকে ছিল)। ⓘ আগে-মেয়াদ আগে (FEFO) হলেও মেয়াদ পেরোনোটা বাদ, তাই নতুন লট থেকে যায়।
     */
    public function test_an_unnamed_lot_sale_never_takes_from_an_expired_lot(): void
    {
        $p = $this->product(lots: true);
        $expired = Batch::query()->create(['product_id' => $p->id, 'batch_no' => 'OLD-'.$p->id,
            'expiry_date' => now()->subDays(3)->toDateString(), 'mrp' => '100']);
        $this->out($p, floor: '5', batch: $expired);
        $fresh = $this->lotWith($p, 'NEW', floor: '5');

        $moves = $this->sell($p, '5');

        $this->assertNotEmpty($moves);
        foreach ($moves as $m) {
            $this->assertNotSame((int) $expired->id, (int) $m->batch_id, '⛔ মেয়াদ পেরোনো লট থেকে বিক্রি হল।');
        }
        $this->assertSame((int) $fresh->id, (int) $moves[0]->batch_id);
    }

    // ── সাহায্য ─────────────────────────────────────────────────────────

    private function hold(Product $p, string $qty, ?string $sourceType = null, ?int $sourceId = null): StockMovement
    {
        $reason = ReasonCode::query()->where('context', ReasonCode::HOLD)->orderBy('id')->firstOrFail();

        return $this->stock()->hold(product: $p, warehouse: $this->warehouse, qty: $qty, reason: $reason, sourceType: $sourceType, sourceId: $sourceId);
    }

    private function held(Batch $lot, string $available, string $held): string
    {
        return __('inventory::validation.chosen_lot_held', ['lot' => $lot->batch_no, 'available' => $available, 'held' => $held]);
    }

    private function waiting(Batch $lot, string $waiting, string $available): string
    {
        return __('inventory::validation.chosen_lot_not_shelved', ['lot' => $lot->batch_no, 'available' => $available, 'waiting' => $waiting]);
    }

    private function available(Product $p, string $available): string
    {
        return __('inventory::validation.not_enough_available_to_sell', ['product' => $p->name(), 'warehouse' => $this->warehouse->name(), 'available' => $available]);
    }

    private function assertSays(string $field, string $expected, \Closure $act): void
    {
        try {
            $act();
            $this->fail("⛔ থামার কথা, থামল না: {$expected}");
        } catch (ValidationException $e) {
            $this->assertSame($expected, (string) ($e->errors()[$field][0] ?? '∅'), '⛔ থামার বার্তার সংখ্যা ভুল।');
        }
    }

    /** @param list<array{0: string, 1: int}> $own @return list<StockMovement> */
    private function sell(Product $p, string $qty, ?Batch $batch = null, bool $available = false, array $own = []): array
    {
        return $this->stock()->issue(product: $p, warehouse: $this->warehouse, sourceType: 'test_sale', sourceId: ++$this->n,
            qty: $qty, batch: $batch, fromAvailable: $available, ownReservations: $own);
    }

    private function out(Product $p, string $floor = '0', string $reserved = '0', string $hold = '0', string $free = '0',
        string $freeReserved = '0', string $unplaced = '0', string $unplacedFree = '0', ?Batch $batch = null): StockMovement
    {
        return $this->stock()->move(product: $p, warehouse: $this->warehouse, sourceType: 'test_move', sourceId: ++$this->n,
            floor: $floor, reserved: $reserved, hold: $hold, free: $free, freeReserved: $freeReserved, batch: $batch,
            unplaced: $unplaced, unplacedFree: $unplacedFree);
    }

    private function lotWith(Product $p, string $no, string $floor = '0', string $hold = '0', string $unplaced = '0'): Batch
    {
        $lot = Batch::query()->create(['product_id' => $p->id, 'batch_no' => $no.'-'.$p->id,
            'expiry_date' => now()->addYear()->toDateString(), 'mrp' => '100']);

        foreach (['floor' => $floor, 'unplaced' => $unplaced, 'hold' => $hold] as $field => $qty) {
            if (bccomp($qty, '0', 4) !== 0) {
                $this->out($p, ...[$field => $qty, 'batch' => $lot]);
            }
        }

        return $lot;
    }

    private function plainWith(string $floor, string $reservedForOthers = '0', string $hold = '0'): Product
    {
        $p = $this->product();
        $this->out($p, floor: $floor);

        if (bccomp($reservedForOthers, '0', 4) !== 0) {
            $this->stock()->move(product: $p, warehouse: $this->warehouse, sourceType: 'test_order', sourceId: ++$this->n, reserved: $reservedForOthers);
        }

        if (bccomp($hold, '0', 4) !== 0) {
            $this->out($p, hold: $hold);
        }

        return $p;
    }

    private function product(bool $lots = false): Product
    {
        $p = Product::query()->create(['code' => 'SG-'.mb_substr(md5(uniqid('', true)), 0, 8), 'name_en' => 'Guard probe',
            'name_bn' => 'পাহারার নমুনা', 'unit_id' => Unit::query()->where('code', 'PCS')->firstOrFail()->id, 'is_active' => true]);
        $p->forceFill(['track_batch' => $lots])->save();

        return $p;
    }

    private function stock(): StockService
    {
        return app(StockService::class);
    }
}
