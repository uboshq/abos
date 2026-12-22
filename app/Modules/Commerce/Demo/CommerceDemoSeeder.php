<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Demo;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Models\Hub;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Rider;
use App\Modules\Commerce\Models\RiderRun;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\FlashSales;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\OnlineReturns;
use App\Modules\Commerce\Services\QuickCommerce;
use App\Modules\Commerce\Services\Storefronts;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Services\WarehouseService;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Demo\WalkInCustomer;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesReturnService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A sample online shop in a DEMO company (CO, 19 Dec 2026): one live shop with 20 listings, a hub with an own rider,
 *   10 orders (home delivery and pickup) in every state - placed, picked, on the road, delivered by the rider (the COD in the
 *   books), handed over at the shop with its challan and bill, one returned against its bill - and a flash sale.
 *
 * Books only through the real paths: [[OnlineOrders::place()]] (a sales order that holds its goods), [[QuickCommerce]]
 *   (pick, dispatch, the rider's steps - the parcel engine books the cash), [[DeliveryChallanService]] + [[SalesInvoiceService]]
 *   for the shop hand-over, [[OnlineReturns]] + [[SalesReturnService]] for the return, [[FlashSales::save()]] + submit (it waits
 *   for its signature where the company signs discounts). Stock in by [[StockAdjustmentService::settle()]]. Set-up rows
 *   (shop, listings, price list, hub, rider, zone) are plain rows, as their own screens save them; the shop goes live by [[Storefronts]].
 *
 * Safe to run again: rows looked up by code / name / note, an order goes on from its state, stocked shelves left alone,
 *   one transaction, MARK written last. The company guard is the caller's ([[\App\Console\Commands\CommerceDemo]]).
 */
final class CommerceDemoSeeder
{
    public const MARK = 'commerce.demo_seeded_at';

    public const STARTING_LIMIT_KEY = 'commerce.new_buyer_credit_limit';

    public const STARTING_LIMIT = 5000;

    private const SHOP = 'DEMOSHOP';

    private const PREFIX = 'CDM-';

    /** code => [name, price] */
    private const GOODS = [
        '01' => ['Premium tea 400 g', '420'], '02' => ['Ground coffee 250 g', '680'], '03' => ['Basmati rice 5 kg', '850'],
        '04' => ['Mustard oil 1 L', '290'], '05' => ['Honey 500 g', '550'], '06' => ['Dates 1 kg', '720'], '07' => ['Cashew nuts 250 g', '480'],
        '08' => ['Olive oil 500 ml', '950'], '09' => ['Green tea 25 bags', '260'], '10' => ['Chocolate bar 100 g', '180'],
        '11' => ['Hand wash 250 ml', '160'], '12' => ['Shampoo 340 ml', '420'], '13' => ['Face wash 100 ml', '350'],
        '14' => ['Toothpaste 150 g', '140'], '15' => ['Body lotion 400 ml', '520'], '16' => ['Cotton towel', '450'],
        '17' => ['Steel water bottle', '650'], '18' => ['Lunch box 3 tier', '890'], '19' => ['Ceramic mug', '320'], '20' => ['Tote bag', '380'],
    ];

    /** n => [buyer, phone, fulfilment, area|null, [code => qty], end state] */
    private const ORDERS = [
        0 => ['Rafia Karim', '01715550701', 'delivery', 'Dhanmondi', ['01' => 2, '05' => 1], 'delivered'],
        1 => ['Imran Hossain', '01715550702', 'delivery', 'Gulshan', ['03' => 1, '04' => 2], 'delivered'],
        2 => ['Nadia Sultana', '01715550703', 'delivery', 'Banani', ['12' => 1, '13' => 1, '14' => 2], 'on_road'],
        3 => ['Tanvir Ahmed', '01715550704', 'delivery', 'Dhanmondi', ['17' => 1], 'picked'],
        4 => ['Shampa Roy', '01715550705', 'delivery', 'Gulshan', ['08' => 1, '06' => 1], 'placed'],
        5 => ['Arif Rahman', '01715550706', 'delivery', 'Banani', ['18' => 1, '19' => 2], 'placed'],
        6 => ['Mitu Akter', '01715550707', 'pickup', null, ['10' => 3], 'ready'],
        7 => ['Sohel Rana', '01715550708', 'pickup', null, ['02' => 1, '09' => 2], 'billed'],
        8 => ['Farzana Haque', '01715550709', 'pickup', null, ['15' => 1, '11' => 2], 'billed'],
        9 => ['Kamrul Islam', '01715550710', 'pickup', null, ['16' => 2, '20' => 1], 'returned'],
    ];

    /** @var array<string, Product> */
    private array $products = [];

    private Warehouse $warehouse;

    /** orders left waiting for a signature the company asks for */
    private int $held = 0;

    private int $stuck = 0;

    private Storefront $shop;

    private Rider $rider;

    /**
     * ⓘ The demo businesses use only 010 numbers (CO, 20 Dec 2026: a number that can't reach anyone - [[\Database\Seeders\DemoBusiness\BusinessFile]]);
     *   the sample shop of commerce:demo keeps its 0171 ones. Always 11 digits: the prefix replaces the first four.
     */
    private string $phonePrefix = '0171';

    public function usePhonePrefix(string $prefix): static
    {
        $this->phonePrefix = $prefix;

        return $this;
    }

    private function phone(string $number): string
    {
        return $this->phonePrefix.substr($number, 4);
    }

    public function __construct(
        private readonly SettingsService $settings,
        private readonly WalkInCustomer $walkIn,
        private readonly OnlineOrders $orders,
        private readonly QuickCommerce $quick,
    ) {}

    /**
     * ⭐ নমুনা দোকানে নতুন ক্রেতা ক্যাশ অন ডেলিভারিতে অর্ডার দিতে পারেন — শুরুর বাকি-সীমা 5000 (CO, 20 Dec 2026)।
     * ⓘ আগে বসানো দোকানেও আবার চালালে বসে (একবার-চলার চিহ্নের আগে); কেউ নিজে অঙ্ক বসিয়ে থাকলে তা থাকে।
     */
    private function startingLimit(): void
    {
        $now = trim((string) $this->settings->get(self::STARTING_LIMIT_KEY, '0'));
        if ($now === '' || (preg_match('/^\d{1,14}(\.\d{1,4})?$/', $now) === 1 && bccomp($now, '0', 4) <= 0)) {
            $this->settings->set(self::STARTING_LIMIT_KEY, self::STARTING_LIMIT);
        }
    }

    /** @return array{done: bool, listings: int, orders: int, flash: string, held: int} */
    public function run(Company $company, User $by): array
    {
        $this->startingLimit();

        if (filled($this->settings->get(self::MARK))) {
            return ['done' => false, 'listings' => 0, 'orders' => 0, 'flash' => '', 'held' => 0];
        }

        return DB::transaction(function () use ($company, $by): array {
            $this->walkIn->ensure();
            $branchId = (int) CompanyContext::branchId();
            $this->warehouse = $this->warehouse($company, $branchId);
            $list = $this->catalogue();
            $this->shop = $this->shop($company, $branchId, $list);
            $listings = $this->listings();
            $this->delivery($company);
            $orders = $this->orders($branchId, $by);
            $flash = $this->flashSale();
            $this->settings->set(self::MARK, now()->toIso8601String());

            return ['done' => true, 'listings' => $listings, 'orders' => $orders, 'flash' => $flash, 'held' => $this->held, 'stuck' => $this->stuck];
        });
    }

    private function warehouse(Company $company, int $branchId): Warehouse
    {
        $here = fn () => Warehouse::query()->withoutGlobalScopes(['user-warehouse', Warehouse::VIEWED_BRANCH])->where('branch_id', $branchId)->where('is_active', true);

        return $here()->where('is_default', true)->orderBy('id')->first()
            ?? $here()->orderBy('id')->first()
            ?? app(WarehouseService::class)->create(['company_id' => $company->id, 'branch_id' => $branchId, 'code' => 'WH-WEB',
                'name_en' => 'Online store', 'name_bn' => 'অনলাইন গুদাম']);
    }

    /** 20 products, the shop's price list, and 100 of each on the shelf (once). */
    private function catalogue(): PriceList
    {
        // ⓘ web-only — a general list would reprice every counter sale of these goods ([[ShopPriceLists]], CO 22 Dec 2026)
        $list = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->firstOrCreate(['code' => 'DEMOWEB'], ['name_en' => 'Online shop prices', 'is_active' => true]));
        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->where('is_active', true)->first();
        foreach (self::GOODS as $code => [$name, $price]) {
            $product = Product::query()->firstOrCreate(['code' => self::PREFIX.$code],
                ['name_en' => $name, 'is_service' => false, 'sale_price' => $price, 'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            $this->products[$code] = $product;
            PriceListItem::query()->firstOrCreate(['price_list_id' => $list->id, 'product_id' => $product->id],
                ['price' => $price, 'valid_from' => now()->subDay()->toDateString()]);
            if ($reason !== null && bccomp(app(StockService::class)->floorQty($product, $this->warehouse), '0', 4) <= 0) {
                app(StockAdjustmentService::class)->settle($product, $this->warehouse, '100', $reason, null, null, bcmul($price, '0.7', 2));
            }
        }

        return $list;
    }

    /** The shop: its store, a demo address, then live through [[Storefronts::goLive()]]. */
    private function shop(Company $company, int $branchId, PriceList $list): Storefront
    {
        $shop = Storefront::query()->firstOrCreate(['code' => self::SHOP], ['company_id' => $company->id, 'name_en' => 'Demo online shop',
            'name_bn' => 'নমুনা অনলাইন দোকান', 'branch_id' => $branchId, 'price_list_id' => $list->id, 'status' => StorefrontStatus::DRAFT,
            'default_locale' => 'bn', 'currency' => 'BDT', 'created_by' => auth()->id()]);
        $shops = app(Storefronts::class);
        $shops->addWarehouse($shop, $this->warehouse);
        if (! $shop->domains()->exists()) {
            $shops->addDomain($shop, 'shop-'.strtolower((string) $company->code).'.demo.invalid', true);
        }
        if ($shop->status !== StorefrontStatus::LIVE) {
            $shop = $shops->goLive($shop->fresh());
        }

        return $shop->fresh();
    }

    private function listings(): int
    {
        foreach ($this->products as $product) {
            StorefrontProduct::query()->firstOrCreate(['storefront_id' => $this->shop->id, 'product_id' => $product->id],
                ['company_id' => $this->shop->company_id, 'published' => true, 'created_by' => auth()->id()]);
        }

        return StorefrontProduct::query()->where('storefront_id', $this->shop->id)->count();
    }

    /** A Dhaka zone, a hub on the shop's store for those areas, an own rider and the own-rider courier (cash to the till). */
    private function delivery(Company $company): void
    {
        $areas = ['Dhanmondi', 'Gulshan', 'Banani'];
        DeliveryZone::query()->firstOrCreate(['name' => 'Dhaka city (demo)'], ['company_id' => $company->id, 'areas' => implode(', ', $areas),
            'courier' => 'own', 'charge' => '60', 'days' => 1, 'is_active' => true]);
        $hub = Hub::query()->firstOrCreate(['storefront_id' => $this->shop->id, 'name' => 'Dhaka hub'], ['company_id' => $company->id,
            'warehouse_id' => $this->warehouse->id, 'areas' => $areas, 'promise_minutes' => 60, 'max_open' => 0, 'is_active' => true]);
        $this->rider = Rider::query()->firstOrCreate(['hub_id' => $hub->id, 'name' => 'Rafiq (demo rider)'],
            ['company_id' => $company->id, 'phone' => $this->phone('01715550799'), 'pay_per_drop' => '40', 'is_active' => true]);
        // ⓘ রাইডারের নগদ বসে কোম্পানির চালু নগদ পদ্ধতির খাতে — কমার্স হিসাব মডিউলের ভেতরে হাত দেয় না (depends_on-এ নেই; ba1 লাল, 20 Dec 2026);
        //   নগদ পদ্ধতি না থাকলে নিজের কুরিয়ার বসে না, ডেমো তবু চলে
        // ⓘ a new company's cash method has no account yet (the demo businesses, 20 Dec 2026) - the books then name their cash in hand
        $books = app(OnlineMoneyBooks::class);
        $cashAccount = PaymentMethod::query()->where('kind', 'cash')->where('is_active', true)->whereNotNull('account_id')->orderBy('id')->value('account_id')
            ?? ($books->isAvailable() ? $books->cashAccountId() : null);
        if ($cashAccount !== null && ! CourierAccount::query()->where('courier', 'own')->where('is_active', true)->exists()) {
            $method = PaymentMethod::query()->firstOrCreate(['code' => 'DEMO-RIDER'],
                ['name_en' => 'Rider cash (demo)', 'kind' => 'cash', 'account_id' => (int) $cashAccount, 'is_active' => true]);
            // the couriers page's own write (CourierController::save): one row per company and courier
            CourierAccount::query()->updateOrCreate(['company_id' => $company->id, 'courier' => 'own'], ['payment_method_id' => $method->id,
                'credentials' => [], 'hook_token' => Str::random(40), 'sandbox' => false, 'is_active' => true, 'created_by' => auth()->id()]);
        }
    }

    private function orders(int $branchId, User $by): int
    {
        $count = 0;
        foreach (self::ORDERS as $n => [$name, $phone, $fulfilment, $area, $lines, $end]) {
            $phone = $this->phone($phone);
            $key = 'demo:'.$n;
            $order = OnlineOrder::query()->where('storefront_id', $this->shop->id)->where('note', $key)->first();
            if ($order === null) {
                $customerId = app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), $phone, $name, $branchId);
                // a sample buyer may order on cash on delivery - the books still show what is owed
                Customer::query()->whereKey($customerId)->where('credit_limit', '<', '100000')->update(['credit_limit' => '100000']);
                $order = $this->orders->place($this->shop, ['customer_id' => $customerId, 'fulfilment' => $fulfilment, 'pay_mode' => OnlineOrder::COD,
                    'ship_name' => $name, 'ship_phone' => $phone, 'ship_address' => $area === null ? null : 'House '.(10 + $n).', Road '.(3 + $n).', '.$area,
                    'ship_area' => $area, 'pickup_branch_id' => $fulfilment === 'pickup' ? $branchId : null, 'note' => $key, 'channel' => 'web'],
                    array_map(fn ($code, $qty) => ['product_id' => $this->products[$code]->id, 'qty' => (string) $qty], array_keys($lines), $lines));
            }
            $count++;
            try {
                $this->carry($order->fresh(), $end, $by);
            } catch (HeldForApproval) {
                // the company signs this paper (a challan, a bill, a return): the order waits for that signature, as it would on
                // the screen - a real state worth showing; nothing is signed for anyone here (CO, 19 Dec 2026)
                $this->held++;
            } catch (ValidationException) {
                // ⓘ a step this company refuses (e.g. no own courier yet): the order stays where it got to - one order no longer
                //   takes the whole sample shop back with it (demo businesses, 20 Dec 2026)
                $this->stuck++;
            }
        }

        return $count;
    }

    /** Moves one order on from the state it is in to the state it should show. */
    private function carry(OnlineOrder $order, string $end, User $by): void
    {
        if ($end === 'placed') {
            return;
        }
        if ($order->hub_id !== null) {
            if ($order->status === OnlineOrderStatus::PLACED) {
                $order = $this->quick->donePick($order, (int) $by->id);
            }
            if ($end === 'picked') {
                return;
            }
            $run = RiderRun::query()->where('online_order_id', $order->id)->latest('id')->first()
                ?? ($order->status === OnlineOrderStatus::READY ? $this->quick->dispatch($order, $this->rider, (int) $by->id) : null);
            if ($run === null) {
                return;
            }
            if ($run->status === RiderRun::ASSIGNED) {
                $run = $this->quick->step($run, RiderRun::OUT, null);
            }
            if ($end === 'delivered' && $run->status === RiderRun::OUT) {
                $this->quick->step($run, RiderRun::DELIVERED, null);
            }

            return;
        }

        if ($order->status === OnlineOrderStatus::PLACED) {
            $order = $this->orders->markReady($order);
        }
        if ($end === 'ready') {
            return;
        }
        if ($order->status === OnlineOrderStatus::READY) {
            $order = $this->orders->handOver($order, $order->pickup_code);
        }
        $bill = $this->billOf($order);
        if ($end === 'returned' && $bill !== null) {
            $this->giveBack($order->fresh(), $bill);
        }
    }

    /** The shop hand-over's challan and bill, through Sales (the order's own lines and rates) - once. */
    private function billOf(OnlineOrder $order): ?SalesInvoice
    {
        $so = $order->salesOrder()->with('lines')->first();
        if ($so === null) {
            return null;
        }
        $challan = DeliveryChallan::query()->where('sales_order_id', $so->id)->where('status', '!=', DocumentStatus::CANCELLED)->first();
        $challans = app(DeliveryChallanService::class);
        if ($challan === null) {
            $challan = $challans->create(['sales_order_id' => $so->id, 'customer_id' => $so->customer_id, 'warehouse_id' => $so->warehouse_id,
                'trx_date' => now()->toDateString(), 'own_transport' => true],
                $so->lines->map(fn ($l) => ['product_id' => $l->product_id, 'sales_order_line_id' => $l->id, 'delivered_qty' => (string) $l->ordered_qty,
                    'rate' => (string) $l->rate])->all());
        }
        if ($challan->status === DocumentStatus::DRAFT) {
            $challan = $challans->confirm($challan->fresh());
        }
        $challanLines = $challan->lines()->pluck('id')->all();
        $bill = SalesInvoice::query()->where('status', '!=', DocumentStatus::CANCELLED)
            ->whereHas('lines', fn ($q) => $q->whereIn('delivery_challan_line_id', $challanLines))->first();
        $invoices = app(SalesInvoiceService::class);
        if ($bill === null) {
            $rates = $so->lines->keyBy('id');
            $bill = $invoices->create(['delivery_challan_id' => $challan->id, 'customer_id' => $challan->customer_id, 'warehouse_id' => $challan->warehouse_id,
                'trx_date' => now()->toDateString()],
                $challan->lines()->get()->map(fn ($l) => ['product_id' => $l->product_id, 'delivery_challan_line_id' => $l->id, 'qty' => (string) $l->delivered_qty,
                    'rate' => (string) ($rates->get($l->sales_order_line_id)?->rate ?? $l->rate), 'discount' => '0'])->all());
        }

        return $bill->status === DocumentStatus::DRAFT ? $invoices->confirm($bill) : $bill;
    }

    /** One item back: asked, agreed, received against the bill, the sales return confirmed - once. */
    private function giveBack(OnlineOrder $order, SalesInvoice $bill): void
    {
        $returns = app(OnlineReturns::class);
        $row = OnlineReturn::query()->where('online_order_id', $order->id)->latest('id')->first();
        if ($row === null) {
            $first = $order->salesOrder()->firstOrFail()->lines()->orderBy('id')->firstOrFail();
            $row = $returns->request($order, [['product_id' => $first->product_id, 'qty' => '1']], 'Box arrived damaged', 'staff');
        }
        if ($row->status === OnlineReturn::REQUESTED) {
            $row = $returns->decide($row, true, 'Sorry - we take it back');
        }
        if ($row->status === OnlineReturn::APPROVED) {
            $reason = ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->active()->first()
                ?? ReasonCode::query()->create(['code' => 'DEMO-DMG', 'name_en' => 'Damaged in transit', 'name_bn' => 'পথে নষ্ট',
                    'context' => ReasonCode::SALES_RETURN, 'returns_to_stock' => true, 'is_active' => true]);
            $row = $returns->receive($row, (int) $bill->id, (int) $reason->id);
        }
        $draft = $row->sales_return_id === null ? null : SalesReturn::query()->find($row->sales_return_id);
        if ($draft !== null && $draft->status === DocumentStatus::DRAFT) {
            app(SalesReturnService::class)->confirm($draft);
        }
    }

    /** A weekend flash sale on four listings, 15 percent off - saved and sent (waits for its signature where discounts are signed). */
    private function flashSale(): string
    {
        $sales = app(FlashSales::class);
        $sale = FlashSale::query()->where('storefront_id', $this->shop->id)->where('name', 'Weekend flash sale')->first();
        if ($sale === null) {
            $lines = [];
            foreach (['01', '05', '12', '17'] as $code) {
                $lines[] = ['product_id' => $this->products[$code]->id, 'price' => bcmul(self::GOODS[$code][1], '0.85', 0), 'units_cap' => '20', 'per_buyer' => '2'];
            }
            $sale = $sales->save($this->shop, null, ['name' => 'Weekend flash sale', 'starts_at' => now()->toDateTimeString(),
                'ends_at' => now()->addDays(3)->toDateTimeString()], $lines);
        }
        if (in_array($sale->status, [FlashSale::DRAFT, FlashSale::REJECTED], true)) {
            $sale = $sales->submit($sale);
        }

        return (string) $sale->status;
    }
}
