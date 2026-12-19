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

    /** ⓘ প্রতিটা ছাড়ের অফারের শতাংশ — নামের সাথে মিলিয়ে */
    private const PERCENT = ['stamp_cards' => '10', 'referrals' => '5', 'birthday_rewards' => '15', 'happy_hours' => '10', 'special_discounts' => '7', 'markdowns' => '20'];

    /** @var array<string, int> */
    private array $added = [];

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
            'feedback' => 0, 'memberships' => 0,
        ];

        $this->promotions();
        $this->emiPlan();
        if ($till !== null) {
            $this->counter($user, $till);
        }
        $this->feedback();
        $this->added['memberships'] = $this->tiers();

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
        if ($card === null || EmiPlan::query()->where('payment_method_id', $card->id)->exists()) {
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
        if (SalesInvoice::query()->where('narration', 'like', self::MARK.'%')->exists()) {
            return;
        }
        if (app(ShiftService::class)->openFor((int) $user->id) !== null || CounterShift::query()->open()->where('cash_till_id', $till->id)->exists()) {
            throw ValidationException::withMessages(['till' => 'A shift is already open on this till or for this user — close it first.']);
        }

        $warehouse = Warehouse::query()->where('is_default', true)->first() ?? Warehouse::query()->orderBy('id')->firstOrFail();
        $shifts = app(ShiftService::class);
        $shift = $shifts->open($till, '1000', self::MARK.' shift');

        try {
            $customer = $this->aCustomer();
            $n = 0;
            foreach ($this->sellable($warehouse) as $product) {
                if ($n >= 3) {
                    break;
                }
                $rate = (string) max(100, (int) ((string) ($product->sale_price ?? 0)));
                try {
                    app(PosService::class)->checkout([
                        'warehouse_id' => $warehouse->id,
                        'customer_id' => $customer?->id,
                        'account_id' => $till->account_id,
                        'paid' => $rate,
                        'narration' => self::MARK.' bill '.($n + 1),
                        'idempotency_key' => 'retail-demo-'.CompanyContext::id().'-'.$n.'-'.uniqid(),
                    ], [['product_id' => $product->id, 'qty' => '1', 'rate' => $rate]]);
                    $n++;
                } catch (ValidationException) {
                    continue;   // ⓘ মজুদ নেই বা এই পণ্য কাউন্টারে চলে না — পরেরটা
                }
            }
            $this->added['receipts'] = $n;

            $product = $this->sellable($warehouse)->first();
            if ($product !== null) {
                try {
                    app(PosService::class)->park([
                        'warehouse_id' => $warehouse->id, 'customer_id' => $customer?->id,
                        'narration' => self::MARK.' held bill', 'idempotency_key' => 'retail-demo-park-'.uniqid(),
                    ], [['product_id' => $product->id, 'qty' => '1', 'rate' => '250']]);
                    $this->added['held_bills'] = 1;
                } catch (ValidationException) {
                    // ⓘ রাখা বিল না হলে বাকিগুলো থামে না
                }
            }
        } finally {
            // ⓘ শিফট খুললে বন্ধ — গোনা আশার চেয়ে ২০ টাকা কম, যাতে গরমিলের পাতায় একটা দেখার মতো সারি থাকে
            $expected = (string) ($shifts->figures($shift->fresh())['expected'] ?? '1000');
            $counted = bccomp($expected, '20', 4) > 0 ? bcsub($expected, '20', 4) : $expected;
            $shifts->close($shift->fresh(), $counted, self::MARK.' close (৳20 short on purpose)');
            $this->added['cash_variance'] = 1;
        }
    }

    /** @return \Illuminate\Support\Collection<int, Product> */
    private function sellable(Warehouse $warehouse): \Illuminate\Support\Collection
    {
        return Product::query()->where('is_active', true)->orderBy('id')->limit(15)->get();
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
