<?php

declare(strict_types=1);

namespace App\Modules\Pos\Demo;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\Pos\Models\Feedback;
use App\Modules\Promotion\Models\MemberTier;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Services\CustomerGates;
use App\Modules\Promotion\Services\HappyHours;
use App\Modules\Promotion\Services\MemberTiers;
use App\Modules\Promotion\Services\PromotionLifecycle;
use App\Modules\Promotion\Services\PromotionRules;
use App\Modules\Promotion\Support\ConditionKind;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Promotion\Support\ScopeKind;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Inventory\Services\BatchAllocator;
use App\Modules\Inventory\Services\StockService;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Promotion\Models\TierChange;
use App\Modules\Sales\Http\Requests\DirectSaleRules;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\DirectSaleService;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Sales\Support\SalesOrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ রিটেইলের ডেমো (CO, ২০ ডিসেম্বর ২০২৬; ১৯ ডিসেম্বরের পর্দা-অডিটে রিটেইলের ~২০টা পাতা "খালি") — DEMO কোম্পানির পাতাগুলোয় কয়েকটা সারি।
 *
 * ⓘ সব আসল সেবা দিয়ে: অফার [[PromotionLifecycle::draft()]] + [[PromotionRules]] (খসড়াই থাকে — জমা/অনুমোদন মালিকের হাতে, পাশ কাটানো নয়),
 *   বিল [[PosService::checkout()]] আর [[PosService::park()]], শিফট [[ShiftService::open()]] / [[ShiftService::close()]], EMI [[EmiPlanService]],
 *   স্তর [[MemberTiers::recalculate()]]। মতামত পাতার নিজের নিয়মে (এক বিলে একটা)।
 * ⛔ কোনো SMS নয়, সেটিং বদল নয়, কারও ভূমিকা/চাবি নয়। শিফট খুললে শেষে বন্ধ হয় (বন্ধের গোনা আশার চেয়ে ২০ টাকা কম — গরমিলের পাতায় একটা সারি)।
 * ⓘ বারবার চালানো নিরাপদ: প্রতিটা ভাগের নিজের চিহ্ন ("Retail demo" নাম/বর্ণনা) — থাকলে সেই ভাগ ০।
 */
final class RetailDemoSeeder
{
    public const MARK = 'Retail demo';

    /** ⓘ ডেমোর ট্যাক্স-ফ্রি বিলের কূটনৈতিক কাগজের নম্বর — বারবার চালানোয় চিহ্ন */
    public const TAX_FREE_REF = 'DEMO-MOFA-0001';

    /** ⓘ প্রতিটা ছাড়ের অফারের শতাংশ — নামের সাথে মিলিয়ে */
    private const PERCENT = ['stamp_cards' => '10', 'referrals' => '5', 'birthday_rewards' => '15', 'happy_hours' => '10', 'special_discounts' => '7', 'markdowns' => '20'];

    /** @var array<string, int> */
    private array $added = [];

    /** @var list<string> কেন কোনো অংশ বসেনি — কমান্ড টেবিলের নিচে ছাপে */
    private array $notes = [];

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    public function __construct(
        private readonly SettingsService $settings,
        private readonly PromotionLifecycle $offers,
        private readonly PromotionRules $rules,
    ) {}

    /** @return array<string, int> তালিকা => যোগ হওয়া সারি */
    public function run(Company $company, User $user, ?CashTill $till): array
    {
        $this->added = [
            'stamp_cards' => 0, 'cashback' => 0, 'referrals' => 0, 'birthday_rewards' => 0, 'bundles' => 0, 'happy_hours' => 0,
            'special_discounts' => 0, 'markdowns' => 0, 'emi_plans' => 0, 'receipts' => 0, 'held_bills' => 0, 'cash_variance' => 0,
            'feedback' => 0, 'memberships' => 0, 'layaway' => 0, 'preorders' => 0, 'tax_free' => 0, 'store_credit' => 0, 'tier_requests' => 0,
        ];

        $this->notes = [];
        $this->promotions();
        $this->emiPlan();
        if ($till !== null) {
            $this->counter($user, $till);
        }
        $this->feedback();
        $this->added['memberships'] = $this->tiers();
        // ⭐ ব্যাচ ২ (CO, ২০ ডিসেম্বর ২০২৬)
        $this->orders();
        if ($till !== null) {
            $this->taxFree($till);
        }
        // ⭐ ব্যাচ ৩ (CO, ২০ ডিসেম্বর ২০২৬) — এক লেনদেনে: একটা না বসলে দুটোই ফেরে
        DB::transaction(function () use ($user): void {
            $this->storeCredit();
            $this->tierRequest($user);
        });
        $this->cannotFill();

        return $this->added;
    }

    // ── অফার: প্রতিটা পাতার নিজের ছাঁকনি যা চায় ──────────────────────────────

    private function promotions(): void
    {
        $customer = $this->aCustomer();
        $product = Product::query()->where('is_active', true)->orderBy('id')->first();

        $plan = [
            'stamp_cards' => [PromotionType::PERCENT_DISCOUNT, 'Stamp card — 10th visit 10% off', fn (Promotion $o) => app(CustomerGates::class)->set($o, ConditionKind::STAMPS, 10)],
            'referrals' => [PromotionType::PERCENT_DISCOUNT, 'Bring a friend — 5% off', fn (Promotion $o) => app(CustomerGates::class)->set($o, ConditionKind::REFERRAL, 1)],
            'birthday_rewards' => [PromotionType::PERCENT_DISCOUNT, 'Birthday month — 15% off', fn (Promotion $o) => app(CustomerGates::class)->set($o, ConditionKind::BIRTHDAY, 30)],
            'happy_hours' => [PromotionType::PERCENT_DISCOUNT, 'Happy hour 3–5 pm — 10% off', fn (Promotion $o) => app(HappyHours::class)->set($o, '15:00', '17:00', [])],
            'special_discounts' => [PromotionType::PERCENT_DISCOUNT, 'Staff and senior — 7% off', fn (Promotion $o) => $customer !== null ? $this->rules->addScope($o, ScopeKind::CUSTOMER, (int) $customer->id) : null],
            'markdowns' => [PromotionType::PERCENT_DISCOUNT, 'Clearance markdown — 20% off', fn (Promotion $o) => $product !== null ? $this->rules->addScope($o, ScopeKind::PRODUCT, (int) $product->id) : null],
            'cashback' => [PromotionType::CASHBACK, 'Spend 5,000 — ৳200 back as store credit', null],
            'bundles' => [PromotionType::BUNDLE, 'Combo bundle — 2 items 12% off', null],
        ];

        foreach ($plan as $page => [$type, $name, $extra]) {
            $fullName = self::MARK.': '.$name;
            if (Promotion::query()->where('name_en', $fullName)->exists()) {
                continue;
            }
            if (($page === 'special_discounts' && $customer === null) || ($page === 'markdowns' && $product === null)) {
                continue;
            }

            $offer = $this->offers->draft([
                'type' => $type->value, 'name_en' => $fullName,
                'starts_on' => today()->toDateString(), 'ends_on' => today()->addMonths(2)->toDateString(),
            ]);
            $this->rules->addStep($offer, match ($type) {
                PromotionType::CASHBACK => ['condition_kind' => 'value', 'value_from' => '5000', 'benefit_kind' => 'credit', 'amount' => '200'],
                PromotionType::BUNDLE => ['condition_kind' => 'quantity', 'value_from' => '2', 'benefit_kind' => 'percent', 'amount' => '12'],
                default => ['condition_kind' => 'value', 'value_from' => '0', 'benefit_kind' => 'percent', 'amount' => self::PERCENT[$page] ?? '10'],
            });
            if ($extra !== null) {
                $extra($offer);
            }
            $this->added[$page]++;
        }
    }

    // ── EMI প্ল্যান: ব্যাংকের কার্ড থাকলে তবেই ─────────────────────────────────

    private function emiPlan(): void
    {
        $card = PaymentMethod::query()->active()->with('account')->orderBy('id')->get()
            ->first(fn (PaymentMethod $m): bool => EmiPlanService::takesEmi($m));
        if ($card === null) {
            // ⓘ ব্যাংকের খাত-বাঁধা কার্ড-পদ্ধতি ছাড়া EMI হয় না — ডেমোর মাস্টার ডেটায় পদ্ধতি বানানো এই কমান্ডের কাজ নয়
            $this->notes[] = 'No bank card payment method (kind bank, with a bank account) — no EMI plans. Add one under Master data › Payment methods, then run again.';

            return;
        }
        if (EmiPlan::query()->where('payment_method_id', $card->id)->exists()) {
            return;
        }

        foreach ([[6, '3'], [12, '4.5']] as [$months, $rate]) {
            app(EmiPlanService::class)->save(['payment_method_id' => $card->id, 'months' => $months, 'merchant_rate' => $rate, 'min_amount' => '5000', 'is_active' => true]);
            $this->added['emi_plans']++;
        }
    }

    // ── কাউন্টার: শিফট খোলা → ৩টা বিল → ১টা রাখা বিল → শিফট বন্ধ ────────────

    private function counter(User $user, CashTill $till): void
    {
        /*
         * ⓘ প্রতিটা অংশের নিজের চিহ্ন (CO, ডেমোর প্রথম চালানো, ২০ ডিসেম্বর ২০২৬): আগে "Retail demo%" এক চিহ্নে গোটা কাউন্টার বাদ পড়ত —
         *   রাখা বিল বসেছিল অথচ তিনটা বিল নয়, আর দ্বিতীয় চালানোয় বিলগুলো আর কখনো বসত না। এখন বিল আর রাখা বিল আলাদা গোনা;
         *   যা নেই কেবল সেটুকু হয়, আর কিছুই না থাকলে শিফট খোলে না।
         */
        $billsHave = SalesInvoice::query()->where('narration', 'like', self::MARK.' bill%')->count();
        $heldHas = SalesInvoice::query()->where('narration', self::MARK.' held bill')->exists();
        $wantBills = max(0, 3 - $billsHave);
        if ($wantBills === 0 && $heldHas) {
            return;
        }
        if (app(ShiftService::class)->openFor((int) $user->id) !== null || CounterShift::query()->open()->where('cash_till_id', $till->id)->exists()) {
            throw ValidationException::withMessages(['till' => 'A shift is already open on this till or for this user — close it first.']);
        }

        $customer = $this->aCustomer();
        [$warehouse, $products] = $this->stockedWarehouse(max($wantBills, 1) + 5, $customer, $till);
        /*
         * ⛔ বসানোর মতো কিছু না থাকলে শিফটই খোলে না (CO, দ্বিতীয় ডেমো চালানো: বিল ফিরলেও প্রতিবার শিফট খুলত আর গরমিলে সারি বাড়ত)।
         *   মজুদ আর দাম — দুটোই শিফটের আগে দেখা; রাখা বিল আগে থেকে থাকলে বিল ছাড়া শিফট অর্থহীন।
         */
        if ($wantBills > 0 && $products->isEmpty()) {
            $this->notes[] = 'No product with both stock and a sale price in the branch warehouses — no counter bills, and no shift opened.';
        }
        if ($products->isEmpty() && ($heldHas || $wantBills > 0)) {
            return;
        }

        /*
         * ⭐ পুরো কাউন্টার এক লেনদেনে (CO, তৃতীয় ডেমো চালানো, ২০ ডিসেম্বর ২০২৬): শিফট খোলা → বিল → রাখা বিল → বন্ধ।
         *   একটা বিলও না বসলে সব ফিরে যায় — খোলা-বন্ধ শিফট, গরমিলের সারি, রাখা বিল কিছুই থাকে না।
         *   প্রতিটা বিল নিজের ভেতরের লেনদেনে (savepoint): একটা ফিরলে কেবল সেটুকু ফেরে, পরের পণ্য চেষ্টা হয় — রায় checkout নিজেই দেয়।
         * ⓘ লেনদেনের বাইরে কিছু যায় না: বিলের ঘটনা [[SalesInvoiceService]] DB::afterCommit-এ — ফেরত গেলে ছোঁড়াই হয় না,
         *   আর ফেরা savepoint-এর ডাক Laravel ১৩ ফেলে দেয়। শিফট/কাউন্টারের সেবায় queue বা dispatch নেই (পড়ে দেখা)।
         */
        $before = $this->added;
        $notesBefore = count($this->notes);

        try {
            DB::transaction(function () use ($till, $warehouse, $customer, $products, $wantBills, $billsHave, $heldHas): void {
                $shifts = app(ShiftService::class);
                $shift = $shifts->open($till, '1000', self::MARK.' shift');

                foreach ($products as $product) {
                    if ($this->added['receipts'] >= $wantBills) {
                        break;
                    }
                    // ⓘ দর পণ্যের মান দাম — কাউন্টারের পর্দা আর দরের নিয়ম যে সেবা পড়ে ([[SalesPrice::for()]]); নিজে বানানো দর "০%"-এর নিয়মে ফিরত
                    $rate = $this->priceOf($product, $customer);
                    try {
                        DB::transaction(fn () => app(PosService::class)->checkout([
                            'warehouse_id' => $warehouse->id,
                            'customer_id' => $customer?->id,
                            'account_id' => $till->account_id,
                            // ⓘ ক্যাশিয়ারকে দামের দ্বিগুণ নগদ — ভ্যাট থাকলেও বাকি পড়ে না, বাকিটা ফেরত নগদ (কাউন্টারের আসল ধারা)
                            'paid' => bcmul($rate, '2', 2),
                            'narration' => self::MARK.' bill '.($billsHave + $this->added['receipts'] + 1),
                            'idempotency_key' => 'retail-demo-'.CompanyContext::id().'-'.uniqid(),
                        ], [['product_id' => $product->id, 'qty' => '1', 'rate' => $rate]]));
                        $this->added['receipts']++;
                    } catch (ValidationException $e) {
                        // ⛔ আর চুপ নয় (প্রথম ডেমো চালানোয় তিনটা বিলই নীরবে ফিরেছিল) — কারণটা টেবিলের নিচে ছাপা হয়
                        $this->notes[] = 'Bill with product '.$product->id.' refused: '.self::said($e);
                    }
                }

                if ($wantBills > 0 && $this->added['receipts'] === 0) {
                    throw new NoDemoBill;
                }

                if (! $heldHas) {
                    $product = $products->first() ?? Product::query()->where('is_active', true)->orderBy('id')->first();
                    if ($product !== null) {
                        try {
                            DB::transaction(fn () => app(PosService::class)->park([
                                'warehouse_id' => $warehouse->id, 'customer_id' => $customer?->id,
                                'narration' => self::MARK.' held bill', 'idempotency_key' => 'retail-demo-park-'.uniqid(),
                            ], [['product_id' => $product->id, 'qty' => '1', 'rate' => $this->priceOf($product, $customer)]]));
                            $this->added['held_bills'] = 1;
                        } catch (ValidationException $e) {
                            $this->notes[] = 'Held bill refused: '.self::said($e);
                        }
                    }
                }

                // ⓘ শিফট খুললে বন্ধ — গোনা আশার চেয়ে ২০ টাকা কম, যাতে গরমিলের পাতায় একটা দেখার মতো সারি থাকে
                $expected = (string) ($shifts->figures($shift->fresh())['expected'] ?? '1000');
                $counted = bccomp($expected, '20', 4) > 0 ? bcsub($expected, '20', 4) : $expected;
                $shifts->close($shift->fresh(), $counted, self::MARK.' close (৳20 short on purpose)');
                $this->added['cash_variance']++;
            });
        } catch (NoDemoBill) {
            // ⓘ সব ফিরে গেছে — গোনাও আগের জায়গায়; কেন ফিরল তা ওপরের নোটে, এক লাইনে সারাংশ
            $this->added = $before;
            $this->notes[] = 'No counter bill landed ('.(count($this->notes) - $notesBefore).' refused) — the shift, held bill and close were rolled back.';
        } catch (\Throwable $e) {
            $this->added = $before;

            throw $e;
        }
    }

    // ── ব্যাচ ২: লেঅ্যাওয়ে আর প্রি-অর্ডার — খসড়া আদেশ ─────────────────────

    /**
     * ⓘ [[SalesOrderService::create()]]-এ খসড়া — জমা/অনুমোদন মালিকের হাতে (অফারের মতোই)। লেঅ্যাওয়ে মাল ধরে জমার পরে, খসড়ায় নয়।
     *   ⓘ পাতার "অগ্রিম" ঘর গ্রাহকের খাতার জমা থেকে — অগ্রিম নেওয়া আসল রসিদ, তাই এখানে নয়।
     */
    private function orders(): void
    {
        $plan = [SalesOrderStatus::SOURCE_LAYAWAY => 'layaway', SalesOrderStatus::SOURCE_PREORDER => 'preorders'];
        $customer = $this->aCustomer();
        if ($customer === null) {
            $this->notes[] = 'No active customer besides walk-in — no layaway or pre-order.';

            return;
        }

        foreach ($plan as $source => $page) {
            if (SalesOrder::query()->where('source', $source)->where('narration', 'like', self::MARK.'%')->exists()) {
                continue;
            }
            $refused = [];
            // ⓘ প্রথম দামি পণ্য যেটা আদেশের শাখায় বেচা যায় — রায় আদেশের সেবার ([[SellableHere]])
            foreach (Product::query()->where('is_active', true)->orderBy('id')->limit(40)->get() as $product) {
                $rate = $this->priceOf($product, $customer);
                if (bccomp($rate, '0', 4) <= 0) {
                    continue;
                }
                try {
                    DB::transaction(fn () => app(SalesOrderService::class)->create([
                        'customer_id' => $customer->id, 'source' => $source,
                        'deliver_on' => $source === SalesOrderStatus::SOURCE_PREORDER ? today()->addDays(14)->toDateString() : null,
                        'narration' => self::MARK.' '.$page,
                    ], [['product_id' => $product->id, 'ordered_qty' => '2', 'rate' => $rate]]));
                    $this->added[$page]++;
                    $refused = [];
                    break;
                } catch (ValidationException $e) {
                    $refused[] = self::said($e);
                }
            }
            if ($refused !== []) {
                $this->notes[] = ucfirst($page).' order refused: '.$refused[0];
            }
        }
    }

    // ── ব্যাচ ২: ট্যাক্স-ফ্রি — অফিস কাউন্টারের আসল পথ ─────────────────────

    /**
     * ⓘ ভ্যাটমুক্ত বিল কেবল সরাসরি বিক্রয়ে ([[CounterVat]]) — তাই ঘরগুলো [[DirectSaleRules::store()]]-এ যাচাই, তারপর
     *   [[DirectSaleService::complete()]], পর্দার পথ হুবহু। কূটনৈতিক কারণ, কাগজের নম্বরসহ (কাগজ ছাড়া হলে পাতা লালে দেখায়)।
     *   নিজের savepoint-এ — ফিরলে কিছুই থাকে না, কারণ নোটে। নগদ ঠিক বিলের সমান (ভ্যাট ০)।
     */
    private function taxFree(CashTill $till): void
    {
        // ⓘ চিহ্ন বিলের কাগজের নম্বর — বর্ণনা চালানে যায়, বিলে নয় ([[CounterVat::exemption()]] বিলেই বসে)
        if (SalesInvoice::query()->where('vat_exempt_ref', self::TAX_FREE_REF)->exists()) {
            return;
        }
        $customer = $this->aCustomer();
        $cash = PaymentMethod::query()->active()->where('code', 'CASH')->first();
        [$warehouse, $products] = $this->stockedWarehouse(4, $customer);
        if ($customer === null || $cash === null || $till->account_id === null || $products->isEmpty()) {
            $this->notes[] = 'Tax-free bill skipped: needs a customer, the CASH payment method, a till account and a product in stock.';

            return;
        }

        $refused = [];
        foreach ($products as $product) {
            $rate = bcadd($this->priceOf($product, $customer), '0', 2);
            $line = ['product_id' => $product->id, 'qty' => '1', 'rate' => $rate];
            /*
             * ⭐ লট-ধরা পণ্যে লট বলা (CO, mgo-তে supershop: "এই পণ্যে লট বাছতে হবে") — সরাসরি বিক্রয় লট না বললে থামে; লট আসে কাউন্টারের
             *   নিজের বাছাই থেকে ([[BatchAllocator::preview()]], মেয়াদ আগে যায় যেটার), পণ্য বাছার সময় যেটা দেখে [[sellable()]] রাখা হয়েছে।
             */
            if ($product->track_batch) {
                $lot = app(BatchAllocator::class)->preview($product, $warehouse, '1')[0]['batch'] ?? null;
                if ($lot === null) {
                    continue;
                }
                $line['batch_id'] = $lot->id;
            }
            $input = [
                'own_transport' => '1', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
                'lines' => [$line],
                'deposits' => [['amount' => $rate, 'account_id' => $till->account_id, 'payment_method_id' => $cash->id]],
                'vat_mode' => 'exempt', 'vat_exempt_reason' => 'diplomatic', 'vat_exempt_ref' => self::TAX_FREE_REF,
                'narration' => self::MARK.' tax-free bill',
            ];
            try {
                DB::transaction(function () use ($input): void {
                    $data = Validator::make($input, DirectSaleRules::store((int) CompanyContext::id(), $input))->validate();
                    app(DirectSaleService::class)->complete($data, $data['lines'], []);
                });
                $this->added['tax_free']++;

                return;
            } catch (ValidationException $e) {
                $refused[] = self::said($e);
            }
        }
        $this->notes[] = 'Tax-free bill refused: '.($refused[0] ?? '—');
    }

    // ── ব্যাচ ৩: স্টোর ক্রেডিট আর স্তর-বদলের আবেদন ──────────────────────────

    /**
     * ⓘ পর্দার পথ হুবহু — [[GiftCardService::credit()]]: স্টোর ক্রেডিট আসে গ্রাহকের অগ্রিম জমা থেকে (খাতায় ঋণাত্মক পাওনা),
     *   জমার বেশি নয়, কারণসহ; ভাউচার ২১৫১ ↔ পাওনা। ⛔ অগ্রিম কারও না থাকলে বানানো রসিদ নয় — নোটে বলা হয়।
     *   ⓘ এই কাজে অনুমোদনের ধাপ নেই (পর্দাতেও নেই) — বসলে বসে।
     */
    private function storeCredit(): void
    {
        if (GiftCard::query()->where('kind', GiftCard::CREDIT)->where('note', 'like', self::MARK.'%')->exists()) {
            return;
        }
        $walkIn = (int) $this->settings->get('sales.walkin_customer_id', 0);
        $customer = Customer::query()->where('is_active', true)->when($walkIn > 0, fn ($q) => $q->whereKeyNot($walkIn))
            ->orderBy('id')->limit(200)->get()
            ->first(fn (Customer $c): bool => bccomp((string) $c->outstanding(), '-0.01', 4) <= 0);
        if ($customer === null) {
            $this->notes[] = 'Store credit skipped: no customer has an advance on account (store credit is made from an advance) — take one under Collections, then run again.';

            return;
        }
        $have = bcsub('0', (string) $customer->outstanding(), 2);
        $amount = bccomp($have, '500', 2) > 0 ? '500.00' : $have;

        app(GiftCardService::class)->credit($customer, $amount, null, self::MARK.': part of the customer\'s advance kept as store credit');
        $this->added['store_credit']++;
    }

    /**
     * ⓘ কেবল আবেদন — [[MemberTiers::requestChange()]]; অনুমোদন মালিকের হাতে। ⛔ স্তর বদলের অনুমোদনের ধাপ না থাকলে এই সেবা
     *   বড় কর্তার বদল সাথে সাথে বসায় — তখন আবেদন নয়, বদল হত; তাই ধাপ না থাকলে কিছুই নয়, নোটে কারণ।
     */
    private function tierRequest(User $user): void
    {
        if (TierChange::query()->where('reason', 'like', self::MARK.'%')->exists()) {
            return;
        }
        if (! app(ApprovalEngine::class)->requires(MemberTiers::MODULE, MemberTiers::ACTION, null, class_basename(TierChange::class))) {
            $this->notes[] = 'Tier change request skipped: no approval flow for member tier changes, so a change would apply at once — only a request is wanted.';

            return;
        }
        MemberTier::ensureFor();
        $tiers = app(MemberTiers::class);
        $waiting = TierChange::query()->where('status', TierChange::PENDING)->pluck('customer_id')->all();
        $walkIn = (int) $this->settings->get('sales.walkin_customer_id', 0);
        $customer = Customer::query()->where('is_active', true)->when($walkIn > 0, fn ($q) => $q->whereKeyNot($walkIn))
            ->whereNotIn('id', $waiting)->orderBy('id')->first();
        if ($customer === null) {
            $this->notes[] = 'Tier change request skipped: no customer without a waiting request.';

            return;
        }
        $now = $tiers->rowOf((int) $customer->id)?->tier_id;
        $to = $tiers->tiers(true)->filter(fn (MemberTier $t): bool => (int) $t->id !== (int) $now)->sortByDesc('min_spend')->first();
        if ($to === null) {
            $this->notes[] = 'Tier change request skipped: no other active tier to ask for.';

            return;
        }

        $change = $tiers->requestChange($customer, $to, self::MARK.': long-standing customer, asks for a higher tier', $user);
        if ($change->status !== TierChange::PENDING) {
            // ⛔ পাহারা — আবেদনই চাওয়া, বসানো বদল নয়; লেনদেন ফেরে
            throw new \RuntimeException('The tier change did not wait for approval ('.$change->status.') — rolled back.');
        }
        $this->added['tier_requests']++;
    }

    /** ⓘ যে পাতা এই কমান্ড ভরে না, আর কেন — টেবিলের নিচে, যাতে "খালি" দেখে কেউ ভুল না বোঝে */
    private function cannotFill(): void
    {
        if ($this->added['emi_plans'] === 0 && ! EmiPlan::query()->exists()) {
            $this->notes[] = 'Installments stay empty: an EMI sale needs an EMI plan (see the EMI note).';
        }
        // ⛔ নগদ তোলা/ব্যাংকে জমায় সাক্ষীর PIN লাগে — কারও PIN বানানো বা চাওয়া এই কমান্ডের কাজ নয়
        $this->notes[] = 'Cash in/out stays as it is: each move needs a witness and their PIN — do one from the counter screen.';
        // ⓘ ওয়ারেন্টি সারি আসে নম্বর-রাখা পণ্যের কেনা থেকে — মাস্টার ডেটা আর ক্রয়, এই কমান্ডের বাইরে
        $this->notes[] = 'Warranty fills from serial-numbered goods with a warranty end date (bought in, then sold) — not made here.';
        // ⓘ ই-রসিদ পাঠানো = আসল SMS/মেইল — বন্ধ; ডেমোর বিলগুলো পাতায় "পাঠানো হয়নি" হয়ে দেখায়
        $this->notes[] = 'E-receipts: nothing is sent (no SMS or mail); the demo bills show there as not sent.';
    }

    /** ⓘ ফেরার কারণ এক লাইনে */
    private static function said(ValidationException $e): string
    {
        return implode(' ', array_map('strval', array_merge(...array_values($e->errors()))));
    }

    /**
     * ⓘ গুদাম: টিলের শাখার, না থাকলে (ডেমোর টিল ৯ শাখাহীন) চলতি শাখার, তারপর কোম্পানির মূল — যেটায় প্রথমে মজুদ মেলে।
     *   ⛔ প্রথম ডেমো চালানো মূল গুদাম ৩ নিয়েছিল, যার প্রথম ১৫টা পণ্যে মজুদ শূন্য (২০ ডিসেম্বর ২০২৬, পড়ে দেখা)।
     *
     * @return array{0: Warehouse, 1: \Illuminate\Support\Collection<int, Product>}
     */
    private function stockedWarehouse(int $want, ?Customer $customer, ?CashTill $till = null): array
    {
        $branchId = $till?->branch_id ?? CompanyContext::branchId();
        $candidates = Warehouse::query()->where(fn ($q) => $q->where('branch_id', $branchId)->orWhere('is_default', true))
            ->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [(int) $branchId])->orderByDesc('is_default')->orderBy('id')->get();
        $warehouse = $candidates->first() ?? Warehouse::query()->orderBy('id')->firstOrFail();
        foreach ($candidates as $candidate) {
            $products = $this->sellable($candidate, $want, $customer);
            if ($products->isNotEmpty()) {
                return [$candidate, $products];
            }
        }

        return [$warehouse, collect()];
    }

    /**
     * ⓘ মজুদ আছে এমন পণ্য — গুদামে অন্তত ১টা (প্রথম ডেমো চালানোয় প্রথম ১৫টা পণ্যের মজুদ ছিল না, তাই সব বিল ফিরেছিল)।
     * ⭐ লট-ধরা পণ্যে লটে বসানো পরিমাণ — checkout-এর মজুদ যে [[BatchAllocator]] দিয়ে লট বাছে, তারই [[BatchAllocator::preview()]]
     *   (CO, তৃতীয় চালানো: তাকের মোট দেখে বাছা ১১০/১৩২/১৫৬ ফিরেছিল "লট ধরা শুরুর আগের মাল" বলে)। ⓘ ২০২৭-০২-০৩-এর পর সব পণ্যই লট-ধরা।
     *   কয়েকটা বাড়তি প্রার্থী ফেরে — শেষ রায় checkout-এর, একটা ফিরলে পরেরটা।
     *
     * @return \Illuminate\Support\Collection<int, Product>
     */
    private function sellable(Warehouse $warehouse, int $want, ?Customer $customer): \Illuminate\Support\Collection
    {
        $stock = app(StockService::class);
        $lots = app(BatchAllocator::class);
        $found = collect();
        if ($want === 0) {
            return $found;
        }
        foreach (Product::query()->where('is_active', true)->orderBy('id')->limit(400)->cursor() as $product) {
            if (bccomp($this->priceOf($product, $customer), '0', 4) > 0 && bccomp($stock->availableQty($product, $warehouse), '1', 4) >= 0
                && (! $product->track_batch || bccomp(self::inLots($lots->preview($product, $warehouse, '1')), '1', 4) >= 0)) {
                $found->push($product);
                if ($found->count() >= $want) {
                    break;
                }
            }
        }

        return $found;
    }

    /** @param list<array{batch: mixed, qty: string}> $slices */
    private static function inLots(array $slices): string
    {
        return array_reduce($slices, fn (string $sum, array $slice): string => bcadd($sum, (string) $slice['qty'], 4), '0');
    }

    /** ⓘ এই গ্রাহকের আজকের মান দাম — দর তালিকা, না থাকলে পণ্যের দাম ([[SalesPrice]]) */
    private function priceOf(Product $product, ?Customer $customer): string
    {
        return (string) app(\App\Modules\Sales\Services\SalesPrice::class)->for($customer, $product, today()->toDateString())->price;
    }

    // ── মতামত: ডেমো বিলে, এক বিলে একটা ────────────────────────────────────

    private function feedback(): void
    {
        $words = [5 => 'Quick counter, friendly staff', 4 => 'Good prices', 2 => 'Long queue at noon'];
        $bills = SalesInvoice::query()->where('narration', 'like', self::MARK.' bill%')->orderBy('id')->get();

        foreach ($bills->values() as $i => $bill) {
            $rating = array_keys($words)[$i] ?? null;
            if ($rating === null || Feedback::query()->where('invoice_id', $bill->id)->exists()) {
                continue;
            }
            Feedback::query()->create([
                'company_id' => CompanyContext::id(), 'branch_id' => $bill->branch_id, 'invoice_id' => $bill->id,
                'customer_id' => $bill->customer_id, 'rating' => $rating, 'comment' => $words[$rating], 'created_by' => auth()->id(),
            ]);
            $this->added['feedback']++;
        }
    }

    // ── সদস্যপদ: স্তর বসানো আর কেনা দিয়ে হিসাব — নতুন সদস্যের সারি গোনা ─────

    private function tiers(): int
    {
        MemberTier::ensureFor(CompanyContext::id());
        $before = \App\Modules\Promotion\Models\CustomerTier::query()->count();
        app(MemberTiers::class)->recalculate();

        return max(0, \App\Modules\Promotion\Models\CustomerTier::query()->count() - $before);
    }

    private function aCustomer(): ?Customer
    {
        $walkIn = (int) $this->settings->get('sales.walkin_customer_id', 0);

        return Customer::query()->where('is_active', true)->when($walkIn > 0, fn ($q) => $q->whereKeyNot($walkIn))->orderBy('id')->first();
    }
}
