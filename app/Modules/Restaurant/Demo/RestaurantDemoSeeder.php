<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Demo;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\BatchService;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Services\WarehouseService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Customer\Models\Customer;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\Equipment;
use App\Modules\Restaurant\Models\GuestProfile;
use App\Modules\Restaurant\Models\HygieneCheck;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Models\OnlineChannel;
use App\Modules\Restaurant\Models\Production;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RecipeLine;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\TableBooking;
use App\Modules\Restaurant\Models\Wastage;
use App\Modules\Restaurant\Services\ProductionService;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Restaurant\Services\TableBookings;
use App\Modules\Restaurant\Services\WastageBook;
use App\Modules\Sales\Demo\WalkInCustomer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A sample restaurant in a DEMO company, so the owner's demo has something on every Restaurant screen (CO, 19 Dec 2026):
 *   12 tables in 2 areas, 2 menu cards with 15 dishes each, 5 made-to-order recipes (with stocked ingredients),
 *   8 orders (dine-in, takeaway, delivery - 2 billed and paid at the counter), 3 table bookings and 2 wastage entries.
 * The screens the first cut left empty (demo walk, 20 Dec 2026) - see extras(): 3 machines (one overdue for service), 2 guest
 *   profiles, 2 delivery channels, a batch recipe with 2 cookings (one confirmed, one draft), today's hygiene checks and a
 *   booking later today. Extras run on every call (each looked up first), so a company seeded before them gets them too, and
 *   a run on another day adds that day's hygiene checks and booking.
 *
 * Books only through the real paths: orders [[RestaurantOrders]] (open, addLine, fire, bill), the counter takes the money
 *   ([[PosService::resume()]] + [[PosService::checkout()]]) and the paid listener closes the order; stock in through
 *   [[StockAdjustmentService::settle()]]; bookings [[TableBookings::book()]]; wastage [[WastageBook::record()]].
 *   Set-up rows (tables, cards, recipes, products) are plain rows, as their own screens save them.
 *
 * Safe to run again: every row is looked up by its code / note / phone first, an order goes on from the state it is in
 *   (open -> billed -> paid), shelves already stocked are not filled again; the whole run is one transaction and the
 *   company setting MARK is written only at the end. The company guard is the caller's ([[\App\Console\Commands\RestaurantDemo]]).
 */
final class RestaurantDemoSeeder
{
    public const MARK = 'restaurant.demo_seeded_at';

    private const PREFIX = 'RDM-';

    /** code => [name, name_bn, section, sale price, stocked (no recipe)] */
    private const DISHES = [
        'SOUP' => ['Chicken corn soup', 'চিকেন কর্ন স্যুপ', 'Starters', '280', true],
        'ROLL' => ['Spring roll', 'স্প্রিং রোল', 'Starters', '220', true],
        'BIRYANI' => ['Chicken biryani', 'চিকেন বিরিয়ানি', 'Mains', '350', false],
        'TEHARI' => ['Beef tehari', 'বিফ তেহারি', 'Mains', '300', false],
        'KACCHI' => ['Kacchi biryani', 'কাচ্চি বিরিয়ানি', 'Mains', '450', false],
        'CURRY' => ['Chicken curry', 'চিকেন কারি', 'Mains', '320', false],
        'FRIED' => ['Chicken fried rice', 'চিকেন ফ্রাইড রাইস', 'Mains', '260', false],
        'GRILL' => ['Grilled chicken', 'গ্রিলড চিকেন', 'Mains', '480', true],
        'STEAK' => ['Beef steak', 'বিফ স্টেক', 'Mains', '750', true],
        'NAAN' => ['Butter naan', 'বাটার নান', 'Sides', '60', true],
        'RICE' => ['Plain rice', 'সাদা ভাত', 'Sides', '80', true],
        'FIRNI' => ['Firni', 'ফিরনি', 'Desserts', '120', true],
        'RASMALAI' => ['Rasmalai', 'রসমালাই', 'Desserts', '150', true],
        'WATER' => ['Mineral water 500 ml', 'মিনারেল ওয়াটার', 'Drinks', '30', true],
        'BORHANI' => ['Borhani', 'বোরহানি', 'Drinks', '90', true],
    ];

    /** kitchen stock: code => [name, cost] */
    private const INGREDIENTS = [
        'I-RICE' => ['Basmati rice (kg)', '120'], 'I-CHICKEN' => ['Chicken (kg)', '320'], 'I-BEEF' => ['Beef (kg)', '750'],
        'I-SPICE' => ['Biryani spice pack', '50'], 'I-OIL' => ['Cooking oil (litre)', '180'],
    ];

    /** made-to-order recipes, one serving: dish => [ingredient => qty] */
    private const RECIPES = [
        'BIRYANI' => ['I-RICE' => '0.2', 'I-CHICKEN' => '0.25', 'I-SPICE' => '0.1', 'I-OIL' => '0.03'],
        'TEHARI' => ['I-RICE' => '0.2', 'I-BEEF' => '0.15', 'I-SPICE' => '0.1', 'I-OIL' => '0.03'],
        'KACCHI' => ['I-RICE' => '0.25', 'I-BEEF' => '0.25', 'I-SPICE' => '0.15', 'I-OIL' => '0.05'],
        'CURRY' => ['I-CHICKEN' => '0.3', 'I-SPICE' => '0.1', 'I-OIL' => '0.04'],
        'FRIED' => ['I-RICE' => '0.25', 'I-CHICKEN' => '0.05', 'I-OIL' => '0.03'],
    ];

    /** code, area, seats, shape */
    private const TABLES = [
        ['H1', 'Hall', 4, 'square'], ['H2', 'Hall', 4, 'square'], ['H3', 'Hall', 4, 'square'], ['H4', 'Hall', 4, 'round'],
        ['H5', 'Hall', 4, 'round'], ['H6', 'Hall', 4, 'round'], ['H7', 'Hall', 6, 'booth'], ['H8', 'Hall', 6, 'booth'],
        ['R1', 'Roof', 2, 'square'], ['R2', 'Roof', 2, 'square'], ['R3', 'Roof', 2, 'bar'], ['R4', 'Roof', 6, 'booth'],
    ];

    /** n => [kind, table|null, guest, address|null, [dish => qty], end state: open|fired|paid] */
    private const ORDERS = [
        0 => ['dine_in', 'H1', 'Rahim family', null, ['BIRYANI' => 2, 'BORHANI' => 2, 'FIRNI' => 2], 'paid'],
        1 => ['takeaway', null, 'Sabbir', null, ['KACCHI' => 1, 'WATER' => 2], 'paid'],
        2 => ['dine_in', 'H2', 'Table of four', null, ['TEHARI' => 2, 'NAAN' => 4], 'fired'],
        3 => ['dine_in', 'R1', 'Couple on the roof', null, ['SOUP' => 2, 'GRILL' => 1], 'fired'],
        4 => ['dine_in', 'H3', 'Walk-in', null, ['STEAK' => 1, 'RICE' => 1], 'open'],
        5 => ['takeaway', null, 'Nabila', null, ['FRIED' => 2, 'ROLL' => 1], 'fired'],
        6 => ['delivery', null, 'Kamal Hossain', 'House 12, Road 5, Dhanmondi', ['CURRY' => 2, 'RICE' => 2], 'fired'],
        7 => ['delivery', null, 'Tania Ahmed', 'Flat 4B, Road 27, Banani', ['BIRYANI' => 3, 'RASMALAI' => 2], 'open'],
    ];

    /** phone => [guest, party, days ahead, time, table|null] */
    private const BOOKINGS = [
        '01715550901' => ['Mahfuz Alam', 2, 1, '13:00', 'R2'],
        '01715550902' => ['Shirin Akter', 6, 1, '20:00', 'H7'],
        '01715550903' => ['Arif Chowdhury', 4, 2, '19:30', null],
    ];

    /** code => [name, location, status, service every days, days since last service] */
    private const EQUIPMENT = [
        'EQ-FRIDGE' => ['Walk-in fridge', 'Back kitchen', 'working', 90, 100],
        'EQ-OVEN' => ['Tandoor oven', 'Hot line', 'working', 180, 30],
        'EQ-DISH' => ['Dishwasher', 'Wash area', 'down', 60, 70],
    ];

    /** name => [kind, commission %, prep minutes] */
    private const CHANNELS = ['Foodpanda Dhanmondi' => ['foodpanda', '25', 25], 'Pathao Food Banani' => ['pathao_food', '20', 30]];

    /** the guest profiles go on the company's first customers (not the cash customer): [diet, allergies, seating, likes] */
    private const GUESTS = [['halal', 'Prawn', 'Window table', 'Less spicy'], ['vegetarian', null, 'Roof', 'Borhani']];

    /** today's checks: [area, spot, reading|null, passed (unmeasured areas), action when it fails] */
    private const HYGIENE = [
        ['fridge', 'Walk-in fridge', '4', null, null],
        ['hot_hold', 'Biryani pot', '58', null, 'Pot back on the burner, checked again in 15 minutes'],
        ['cleaning', 'Kitchen floor', null, true, null],
    ];

    /** batch-cooked plain rice: one cooking of 10 plates takes [ingredient => qty]; cookings: narration => [plates, confirm] */
    private const BATCH = ['RICE', '10', ['I-RICE' => '1.2', 'I-OIL' => '0.05']];

    private const COOKINGS = ['demo:cook:1' => ['20', true], 'demo:cook:2' => ['10', false]];

    /** a booking later today, so the bookings screen (it opens on today) is not empty: phone => [guest, party, table] */
    private const TODAY = ['01715550904' => ['Nusrat Jahan', 4, 'H5']];

    /** n => [code (dish or ingredient), qty, cause] */
    private const WASTE = [1 => ['I-CHICKEN', '1.5', 'spoiled'], 2 => ['FIRNI', '3', 'dropped']];

    /** @var array<string, Product> */
    private array $products = [];

    /**
     * ⓘ নমুনার ফোনের শুরু — `restaurant:demo` আগের মতো 0171; Managio-র ধরন-ধরন ডেমো বিজনেসে 010 (CO, ২০ ডিসেম্বর ২০২৬) —
     *   [[usePhonePrefix()]]। তালিকায় লেখা নম্বরগুলো (0171…) এখান দিয়েই যায়, শেষের অঙ্ক একই থাকে, নম্বর সবসময় ১১ অঙ্ক।
     */
    private string $phonePrefix = '0171';

    public function usePhonePrefix(string $prefix): static
    {
        $this->phonePrefix = $prefix;

        return $this;
    }

    /**
     * ⓘ নমুনার কোন খাবার দোকানের নিজের পণ্য — নমুনার কোড => দোকানের পণ্য-কোড (ডেমো বিজনেসের ফাইলে একই খাবার আগেই আছে, যেমন
     *   KACCHI => RD-KACCHI); তখন নতুন RDM- পণ্য নয়, ওটাই — নইলে মেনুতে একই কাচ্চি দুবার। সেবা-পণ্যে মজুদ বসানো হয় না।
     *
     * @var array<string, string>
     */
    private array $adopt = [];

    /** @param  array<string, string>  $map */
    public function adopt(array $map): static
    {
        $this->adopt = $map;

        return $this;
    }

    /**
     * ⓘ রেসিপি এই চালানোর জন্য — খাবার => [উপকরণ => পরিমাণ], চাবি নমুনার কোড (BIRYANI, I-RICE) বা দোকানের পণ্য-কোড (RD-MOROG,
     *   RI-MUTTON); না দিলে নমুনার নিজের ([[self::RECIPES]])। ডেমো বিজনেসের মাটন কাচ্চি গরুর মাংসে রান্না হয় না।
     *
     * @var array<string, array<string, string>>|null
     */
    private ?array $recipes = null;

    /** @param  array<string, array<string, string>>  $recipes */
    public function useRecipes(array $recipes): static
    {
        $this->recipes = $recipes;

        return $this;
    }

    /** ⓘ ডেমো বিজনেসের মূল শাখার গুদাম — ছাঁচ শুরুর মজুদ যেখানে রেখেছে; না দিলে নমুনার নিজের খোঁজ ([[warehouse()]]) */
    private ?Warehouse $store = null;

    public function useWarehouse(Warehouse $store): static
    {
        $this->store = $store;

        return $this;
    }

    /** নমুনার কোড বা দোকানের পণ্য-কোড → পণ্য */
    private function productFor(string $key): Product
    {
        return $this->products[$key] ?? Product::query()->where('code', $key)->firstOrFail();
    }

    private function phone(string $listed): string
    {
        if ($this->phonePrefix === '0171') {
            return $listed;
        }
        $tail = substr($listed, 4);

        return $this->phonePrefix.str_pad($tail, 11 - strlen($this->phonePrefix), '0', STR_PAD_LEFT);
    }

    /** @var array<string, int> */
    private array $tables = [];

    private Warehouse $warehouse;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly WalkInCustomer $walkIn,
        private readonly RestaurantOrders $orders,
        private readonly TableBookings $bookings,
        private readonly WastageBook $wastage,
    ) {}

    /** @return array{done: bool, orders: int, paid: int, bookings: int, extras: int} */
    public function run(Company $company, User $by): array
    {
        $first = blank($this->settings->get(self::MARK));

        return DB::transaction(function () use ($company, $by, $first): array {
            $walkIn = $this->walkIn->ensure();
            $this->warehouse = $this->warehouse($company);
            $this->catalogue();
            $this->tables($company);
            [$orders, $paid, $booked] = [0, 0, 0];
            if ($first) {
                $this->stockIn();
                $this->recipes();
                $this->cards($company);
                [$orders, $paid] = $this->orders($by);
                $booked = $this->bookings($by);
                $this->waste($by);
                $this->settings->set(self::MARK, now()->toIso8601String());
            }
            $extras = $this->extras($company, $by, (int) $walkIn->id);

            return ['done' => $first || $extras > 0, 'orders' => $orders, 'paid' => $paid, 'bookings' => $booked, 'extras' => $extras];
        });
    }

    /** The rows the first cut left out - each looked up before it is made; returns how many were made now. */
    private function extras(Company $company, User $by, int $walkInId): int
    {
        $made = 0;
        $branchId = CompanyContext::branchId();

        foreach (self::EQUIPMENT as $code => [$name, $where, $status, $every, $since]) {
            if (Equipment::query()->where('code', $code)->exists()) {
                continue;
            }
            Equipment::query()->create(['company_id' => $company->id, 'branch_id' => $branchId, 'code' => $code, 'name' => $name, 'location' => $where,
                'status' => $status, 'service_every_days' => $every, 'last_serviced_on' => now()->subDays($since)->toDateString(),
                'bought_on' => now()->subYears(2)->toDateString(), 'note' => 'demo', 'created_by' => $by->id]);
            $made++;
        }

        foreach (self::CHANNELS as $name => [$kind, $pct, $prep]) {
            if (OnlineChannel::query()->where('name', $name)->exists()) {
                continue;
            }
            OnlineChannel::query()->create(['company_id' => $company->id, 'kind' => $kind, 'name' => $name, 'commission_pct' => $pct,
                'prep_minutes' => $prep, 'is_active' => true, 'created_by' => $by->id]);
            $made++;
        }

        $customers = Customer::query()->inViewedBranch()->whereKeyNot($walkInId)->orderBy('id')->limit(count(self::GUESTS))->get();
        foreach ($customers->values() as $i => $customer) {
            [$diet, $allergies, $seating, $likes] = self::GUESTS[$i];
            if (GuestProfile::query()->where('customer_id', $customer->id)->exists()) {
                continue;
            }
            GuestProfile::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'diet' => $diet, 'allergies' => $allergies,
                'seating' => $seating, 'likes' => $likes, 'note' => 'demo', 'created_by' => $by->id]);
            $made++;
        }

        foreach (self::HYGIENE as [$area, $spot, $reading, $passed, $action]) {
            if (HygieneCheck::query()->where('area', $area)->where('spot', $spot)->whereDate('checked_at', today())->exists()) {
                continue;
            }
            $ok = HygieneCheck::measured($area) ? HygieneCheck::passes($area, (string) $reading) : (bool) $passed;
            HygieneCheck::query()->create(['company_id' => $company->id, 'branch_id' => $branchId, 'checked_at' => now(), 'area' => $area,
                'spot' => $spot, 'reading' => $reading, 'passed' => $ok, 'action_taken' => $ok ? null : $action, 'checked_by' => $by->id]);
            $made++;
        }

        $made += $this->cookings();
        $made += $this->bookingToday($by);

        return $made;
    }

    /** A batch recipe (plain rice, 10 plates a pot) and its cookings, through the cooking service - the first confirmed, the second a draft. */
    private function cookings(): int
    {
        [$dish, $yield, $lines] = self::BATCH;
        $recipe = Recipe::query()->firstOrCreate(['product_id' => $this->products[$dish]->id],
            ['company_id' => CompanyContext::id(), 'kind' => Recipe::BATCH, 'yield_qty' => $yield, 'is_active' => true, 'note' => 'demo']);
        if (! $recipe->lines()->exists()) {
            $sort = 0;
            foreach ($lines as $ingredient => $qty) {
                RecipeLine::query()->create(['company_id' => CompanyContext::id(), 'recipe_id' => $recipe->id,
                    'product_id' => $this->products[$ingredient]->id, 'qty' => $qty, 'waste_pct' => '0', 'sort' => $sort++]);
            }
        }

        $made = 0;
        $service = app(ProductionService::class);
        foreach (self::COOKINGS as $note => [$plates, $confirm]) {
            if (Production::query()->where('narration', $note)->exists()) {
                continue;
            }
            $cooking = $service->create(['recipe_id' => $recipe->id, 'qty' => $plates, 'trx_date' => now()->toDateString(),
                'warehouse_id' => $this->warehouse->id, 'narration' => $note]);
            $made++;
            if ($confirm) {
                try {
                    // its own savepoint: a company whose cookings wait for a signature keeps this one as a draft, and the run goes on
                    DB::transaction(fn () => $service->confirm($cooking->fresh()));
                } catch (ValidationException) {
                }
            }
        }

        return $made;
    }

    /** One booking later today (an hour from now, on the half hour) - none when that falls on tomorrow. */
    private function bookingToday(User $by): int
    {
        $at = CarbonImmutable::now()->addHour()->second(0);
        $at = $at->minute < 30 ? $at->minute(30) : $at->addHour()->minute(0);
        if (! $at->isSameDay(CarbonImmutable::now())) {
            return 0;
        }
        $made = 0;
        foreach (self::TODAY as $listed => [$guest, $party, $table]) {
            $phone = $this->phone((string) $listed);
            if (TableBooking::query()->where('guest_phone', $phone)->whereDate('starts_at', $at->toDateString())->exists()) {
                continue;
            }
            $this->bookings->book(['guest_name' => $guest, 'guest_phone' => $phone, 'party_size' => $party, 'starts_at' => $at->format('Y-m-d H:i'),
                'minutes' => 90, 'table_id' => $this->tables[$table], 'note' => 'demo'], $by);
            $made++;
        }

        return $made;
    }

    /** The branch's own store - made through Inventory's service when the branch has none. */
    private function warehouse(Company $company): Warehouse
    {
        // ⓘ ডেমো বিজনেস যে গুদামে মাল রেখেছে সেটাই — অন্য খালি গুদাম ধরলে নমুনা সেখানে "মজুদ নেই" দেখে লট ছাড়া মাল ঢোকাতে চাইত
        if ($this->store !== null) {
            return $this->store;
        }
        $branchId = (int) CompanyContext::branchId();
        $here = fn () => Warehouse::query()->withoutGlobalScopes(['user-warehouse', Warehouse::VIEWED_BRANCH])->where('branch_id', $branchId)->where('is_active', true);

        return $here()->where('is_default', true)->orderBy('id')->first()
            ?? $here()->orderBy('id')->first()
            ?? app(WarehouseService::class)->create(['company_id' => $company->id, 'branch_id' => $branchId, 'code' => 'WH-KITCHEN',
                'name_en' => 'Kitchen store', 'name_bn' => 'রান্নাঘরের গুদাম']);
    }

    private function catalogue(): void
    {
        foreach (self::DISHES as $code => [$en, $bn, , $price]) {
            if (isset($this->adopt[$code])) {
                $this->products[$code] = Product::query()->where('code', $this->adopt[$code])->firstOrFail();

                continue;
            }
            $this->products[$code] = Product::query()->firstOrCreate(['code' => self::PREFIX.$code],
                ['name_en' => $en, 'name_bn' => $bn, 'is_service' => false, 'sale_price' => $price, 'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        }
        foreach (self::INGREDIENTS as $code => [$en, $cost]) {
            if (isset($this->adopt[$code])) {
                $this->products[$code] = Product::query()->where('code', $this->adopt[$code])->firstOrFail();

                continue;
            }
            $this->products[$code] = Product::query()->firstOrCreate(['code' => self::PREFIX.$code],
                ['name_en' => $en, 'is_service' => false, 'sale_price' => '0', 'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        }
    }

    /** Ingredients and the dishes sold off the shelf (no recipe) - once: a shelf that already holds stock is left alone. */
    private function stockIn(): void
    {
        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->where('is_active', true)->first();
        if ($reason === null) {
            return;
        }
        $costs = array_map(fn (array $i) => $i[1], self::INGREDIENTS);
        foreach (self::DISHES as $code => [, , , $price, $stocked]) {
            if ($stocked) {
                $costs[$code] = bcmul($price, '0.4', 2);
            }
        }
        foreach ($costs as $code => $cost) {
            /*
             * ⓘ দোকানের নিজের পণ্য (ডেমো বিজনেসের ফাইল, [[adopt()]]) — তার মজুদ ফাইলের (শুরুর লট, ক্রয়); এখানে ভরা নয়: গল্প তাক
             *   খালি করে ফেললে লট নম্বর ছাড়া ২০০টা ঢোকাতে চাইত (mgo রান: "Mineral water … লট নম্বরটা লিখতে হবে")। সেবা-খাবারে মজুদই নেই।
             */
            if (isset($this->adopt[$code]) || (bool) $this->products[$code]->is_service) {
                continue;
            }
            if (bccomp(app(StockService::class)->floorQty($this->products[$code], $this->warehouse), '0', 4) > 0) {
                continue;
            }
            // ⓘ a lot-tracked good (a demo business's own drinks and raw stock) comes in with its lot - "no goods in without a lot"
            //   ([[OpeningStockService]]'s rule; mgo restaurant run, CO 20 Dec 2026: "Mineral water 500ml ... lot number")
            $product = $this->products[$code];
            $lot = $product->track_batch
                ? app(BatchService::class)->receive($product, 'DEMO-SHELF-'.$code, now()->addDays(180)->toDateString())
                : null;
            app(StockAdjustmentService::class)->settle($product, $this->warehouse, '200', $reason, null, null, $cost, $lot);
        }
    }

    private function recipes(): void
    {
        foreach ($this->recipes ?? self::RECIPES as $dish => $lines) {
            $recipe = Recipe::query()->firstOrCreate(['product_id' => $this->productFor($dish)->id],
                ['company_id' => CompanyContext::id(), 'kind' => Recipe::TO_ORDER, 'yield_qty' => '1', 'is_active' => true, 'note' => 'demo']);
            if ($recipe->lines()->exists()) {
                continue;
            }
            $sort = 0;
            foreach ($lines as $ingredient => $qty) {
                RecipeLine::query()->create(['company_id' => CompanyContext::id(), 'recipe_id' => $recipe->id,
                    'product_id' => $this->productFor($ingredient)->id, 'qty' => $qty, 'waste_pct' => '0', 'sort' => $sort++]);
            }
        }
    }

    private function tables(Company $company): void
    {
        $branchId = (int) CompanyContext::branchId();
        foreach (self::TABLES as $i => [$code, $area, $seats, $shape]) {
            $this->tables[$code] = (int) DiningTable::query()->firstOrCreate(['company_id' => $company->id, 'branch_id' => $branchId, 'code' => $code],
                ['area' => $area, 'seats' => $seats, 'shape' => $shape, 'sort' => $i, 'is_active' => true, 'needs_cleaning' => false])->id;
        }
    }

    /** All day for every way of selling (product price), and an online card for delivery at 10 percent more. */
    private function cards(Company $company): void
    {
        foreach ([['ONLINE', 'Online menu', 'অনলাইন মেনু', 'delivery', '1.10', 0], ['ALLDAY', 'All day menu', 'সারাদিনের মেনু', 'all', null, 1]]
            as [$code, $en, $bn, $channel, $markup, $sort]) {
            $card = MenuCard::query()->firstOrCreate(['company_id' => $company->id, 'code' => $code],
                ['name_en' => $en, 'name_bn' => $bn, 'branch_id' => null, 'channel' => $channel, 'days' => '1234567',
                    'starts_at' => null, 'ends_at' => null, 'sort' => $sort, 'is_active' => true]);
            $n = 0;
            foreach (self::DISHES as $dish => [, , $section, $price]) {
                MenuCardItem::query()->firstOrCreate(['menu_card_id' => $card->id, 'product_id' => $this->products[$dish]->id],
                    ['company_id' => $company->id, 'section' => $section, 'price' => $markup === null ? null : bcmul($price, $markup, 0),
                        'is_available' => true, 'sort' => $n++]);
            }
        }
    }

    /** @return array{0: int, 1: int} orders there, paid ones */
    private function orders(User $by): array
    {
        $count = 0;
        $paid = 0;
        foreach (self::ORDERS as $n => [$kind, $table, $guest, $address, $lines, $end]) {
            $key = 'demo:'.$n;
            $order = RestOrder::query()->where('note', $key)->first();
            if ($order === null) {
                $order = $this->orders->open(['kind' => $kind, 'table_id' => $table === null ? null : $this->tables[$table],
                    'covers' => $kind === RestOrder::DINE_IN ? 2 + $n % 3 : 1, 'guest_name' => $guest, 'guest_phone' => $this->phone(sprintf('0171555%04d', 800 + $n)),
                    'delivery_address' => $address, 'note' => $key], $by);
                foreach ($lines as $dish => $qty) {
                    $this->orders->addLine($order, $this->products[$dish], (string) $qty, $dish === 'SOUP' || $dish === 'ROLL' ? 1 : 2, null, $by);
                }
            }
            $count++;
            if ($order->status === RestOrder::OPEN && $end === 'fired') {
                $this->orders->fire($order);
            }
            if ($end !== 'paid') {
                continue;
            }
            if ($order->status === RestOrder::OPEN) {
                $this->orders->bill($order, $by);
                $order = $order->fresh();
            }
            $invoice = $order->sales_invoice_id === null ? null : SalesInvoice::query()->find($order->sales_invoice_id);
            if ($invoice !== null && $invoice->status === DocumentStatus::DRAFT) {
                $this->takePayment($invoice, 'rdemo:pay:'.$n);
            }
            $paid += (int) ($invoice !== null);
        }

        return [$count, $paid];
    }

    /** The cashier picks the held bill up and takes the whole amount in cash - the counter's own path. */
    private function takePayment(SalesInvoice $invoice, string $key): void
    {
        $till = app(CashTillService::class)->ensurePrimaryTill();
        $pos = app(PosService::class);
        $invoice = $pos->resume($invoice->fresh());
        $lines = $invoice->lines->map(fn ($l): array => ['product_id' => (int) $l->product_id, 'qty' => (string) $l->qty, 'rate' => (string) $l->rate])->values()->all();
        $pos->checkout(['customer_id' => $invoice->customer_id, 'warehouse_id' => $this->warehouse->id, 'account_id' => (int) $till->account_id,
            'paid' => (string) $invoice->total, 'idempotency_key' => $key, 'resumed_invoice_id' => $invoice->id, 'resume_invoice_id' => $invoice->id], $lines);
    }

    private function bookings(User $by): int
    {
        $made = 0;
        foreach (self::BOOKINGS as $listed => [$guest, $party, $ahead, $time, $table]) {
            $phone = $this->phone((string) $listed);
            if (TableBooking::query()->where('guest_phone', $phone)->exists()) {
                $made++;

                continue;
            }
            $this->bookings->book(['guest_name' => $guest, 'guest_phone' => $phone, 'party_size' => $party,
                'starts_at' => CarbonImmutable::today()->addDays($ahead)->format('Y-m-d').' '.$time, 'minutes' => 90,
                'table_id' => $table === null ? null : $this->tables[$table], 'note' => 'demo'], $by);
            $made++;
        }

        return $made;
    }

    private function waste(User $by): void
    {
        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->where('is_active', true)->first();
        if ($reason === null) {
            return;
        }
        foreach (self::WASTE as $n => [$code, $qty, $cause]) {
            $note = 'demo:'.$n;
            if (Wastage::query()->where('note', $note)->exists()) {
                continue;
            }
            // ⓘ রেসিপি ছাড়া সেবা-খাবার (ফাইলের ফিরনি) — তাক থেকে কিছু যায় না, নষ্টের খাতাও নয়
            $product = $this->products[$code];
            if ((bool) $product->is_service && ! Recipe::query()->where('product_id', $product->id)->where('is_active', true)->exists()) {
                continue;
            }
            $this->wastage->record(['product_id' => $this->products[$code]->id, 'qty' => $qty, 'cause' => $cause,
                'reason_code_id' => $reason->id, 'warehouse_id' => $this->warehouse->id, 'note' => $note], $by);
        }
    }
}
