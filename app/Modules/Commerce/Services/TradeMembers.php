<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\DuplicateGuard;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\TradeMember;
use App\Modules\Commerce\Models\TradeRequest;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৫ — B2B প্রতিষ্ঠানের কয়েকজন ক্রেতা (Shopify Plus B2B-র "company contacts"-এর মতো)।
 *
 * ⓘ প্রতিষ্ঠান = শাখার একজন B2B গ্রাহক ([[TradeBuyers::isTrade()]]); খাতা, বাকি, বাকির সীমা, দাম — সব তারই, বিক্রয়ের নিজের নিয়মে।
 *    তার লোকেরা নিজের ফোনে লগইন করেন ([[BuyerLogins]]), অর্ডার যায় প্রতিষ্ঠানের নামে, কে দিলেন তা অর্ডারে লেখা থাকে।
 * ⭐ প্রতিজনের অর্ডার-সীমা: ক্রেতার (buyer) অর্ডার সীমার বেশি হলে অর্ডার বসে না — অনুমোদনকারীর (approver) হ্যাঁ-র অপেক্ষায় থাকে;
 *    হ্যাঁ হলে ঠিক সেই লাইনগুলোই বিক্রয়ের পথে বসে ([[OnlineOrders::place()]]), না হলে কিছুই না।
 * ⛔ নিজের চাওয়ায় নিজে হ্যাঁ নয়; অন্য প্রতিষ্ঠানের চাওয়া দেখা যায় না; এটা কোনো ছাড় বা দাম বদলায় না।
 */
final class TradeMembers
{
    public const SESSION = 'commerce_buyer_member.';

    public function __construct(
        private readonly TradeBuyers $trade,
        private readonly ShopShelf $shelf,
        private readonly SmsOutboxService $sms,
    ) {}

    /** ⓘ ফোনে চেনা লোক — চালু, এই দোকানের শাখায়, আর তার প্রতিষ্ঠান এই দোকানে B2B */
    public function byPhone(Storefront $shop, string $phone): ?TradeMember
    {
        $needle = DuplicateGuard::normalisePhone($phone);

        if (strlen($needle) < 9) {
            return null;
        }

        $member = TradeMember::query()->with('customer.partyType')->where('branch_id', $shop->branch_id)->where('phone', 'like', '%'.substr($needle, -4))
            ->where('is_active', true)->orderBy('id')->get()
            ->first(fn (TradeMember $m) => DuplicateGuard::normalisePhone($m->phone) === $needle); // ⛔ SQL-এ শেষ 4 অঙ্ক, পুরো মিল PHP-তে

        return $member !== null && $this->trade->isTrade($shop, $member->customer) ? $member : null;
    }

    public function logIn(Request $request, Storefront $shop, ?TradeMember $member): void
    {
        if ($member === null) {
            $request->session()->forget(self::SESSION.$shop->id);

            return;
        }

        $request->session()->put(self::SESSION.$shop->id, $member->id);
    }

    /** ⓘ এই দোকানে লগইন করা লোক — প্রতিষ্ঠান মিলতে হবে, লোক চালু থাকতে হবে; না হলে কেউ নয় (প্রতিষ্ঠান নিজে) */
    public function current(Request $request, Storefront $shop, ?Customer $customer): ?TradeMember
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION.$shop->id) : null;

        if ($customer === null || ! is_int($id)) {
            return null;
        }

        return TradeMember::query()->whereKey($id)->where('customer_id', $customer->id)->where('is_active', true)->first();
    }

    /** ⓘ প্রতিষ্ঠান নিজে (নিজের ফোনে লগইন) বা অনুমোদনকারী — এরাই হ্যাঁ/না বলেন */
    public function canDecide(?TradeMember $member): bool
    {
        return $member === null || $member->approves();
    }

    /** @param list<array{product_id: int, qty: string}> $lines ক্রেতাকে দেখানো দামে মোট (B2B দাম; অচেনা দামের লাইন বসবেই না) */
    public function estimate(Storefront $shop, array $lines, ?int $customerId = null): string
    {
        $products = Product::query()->whereIn('id', array_map(fn (array $l) => (int) $l['product_id'], $lines))->get();
        $shelf = $this->shelf->linesFor($shop, $products->all(), null, true, $customerId);
        $total = '0';

        foreach ($lines as $l) {
            $price = ($shelf[(int) $l['product_id']] ?? null)?->shownPrice();

            if ($price !== null) {
                $total = bcadd($total, bcmul($price, (string) $l['qty'], 4), 4);
            }
        }

        return bcadd($total, '0', 2);
    }

    public function needsApproval(?TradeMember $member, string $total): bool
    {
        return $member !== null && ! $member->approves() && $member->order_limit !== null && bccomp($total, (string) $member->order_limit, 2) > 0;
    }

    /**
     * @param  array<string, mixed>  $payload  [[OnlineOrders::place()]]-এর ঘর (customer_id আর ঘর-সময় বাদে; '_slot' = বাছা ঘর)
     * @param  list<array{product_id: int, qty: string}>  $lines
     */
    public function ask(Storefront $shop, TradeMember $member, array $payload, array $lines, string $total): TradeRequest
    {
        $waiting = TradeRequest::query()->where('member_id', $member->id)->where('status', TradeRequest::WAITING)->count();

        if ($waiting >= TradeRequest::MAX_WAITING) {
            throw ValidationException::withMessages(['qty' => __('commerce::trade.refuse.too_many', ['max' => TradeRequest::MAX_WAITING])]);
        }

        $row = TradeRequest::query()->create([
            'company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'customer_id' => $member->customer_id, 'member_id' => $member->id,
            'payload' => $payload, 'lines' => $lines, 'total' => $total, 'status' => TradeRequest::WAITING,
        ]);

        // ⓘ অনুমোদনকারীদের ফোনে খবর (কোম্পানির নিজের SMS সারিতে)
        $text = __('commerce::trade.sms_ask', ['shop' => $shop->name(), 'name' => $member->name, 'total' => $total]);
        TradeMember::query()->where('customer_id', $member->customer_id)->where('role', TradeMember::APPROVER)->where('is_active', true)
            ->get()->each(fn (TradeMember $a) => $this->sms->queue($a->phone, $text, 'commerce_trade_ask', $row->id));

        return $row;
    }

    /** ⭐ হ্যাঁ হলে ঠিক সেই অর্ডার বিক্রয়ের পথে (দাম আর বাকির সীমা তখনকার); না হলে কিছুই বসে না */
    public function decide(Storefront $shop, TradeRequest $ask, Customer $customer, ?TradeMember $by, bool $yes, ?string $note = null): ?OnlineOrder
    {
        if (! $this->canDecide($by) || (int) $ask->customer_id !== (int) $customer->id || (int) $ask->storefront_id !== (int) $shop->id) {
            abort(403);
        }

        if ($by !== null && (int) $by->id === (int) $ask->member_id) {
            throw ValidationException::withMessages(['trade' => __('commerce::trade.refuse.own')]);
        }

        $order = DB::transaction(function () use ($shop, $ask, $customer, $by, $yes, $note) {
            /** @var TradeRequest $row */
            $row = TradeRequest::query()->whereKey($ask->id)->lockForUpdate()->firstOrFail();

            if ($row->status !== TradeRequest::WAITING) {
                throw ValidationException::withMessages(['trade' => __('commerce::trade.refuse.decided')]);
            }

            $placed = null;

            if ($yes) {
                // ⛔ দোকান সাময়িক বন্ধ থাকলে অনুমোদনেও অর্ডার বসে না — চেকআউটের একই নিয়ম ([[ShopPauses]]); অনুরোধ অপেক্ষাতেই থাকে
                if (app(ShopPauses::class)->current($shop) !== null) {
                    throw ValidationException::withMessages(['trade' => __('commerce::shop_pause.refuse.closed')]);
                }

                $payload = (array) $row->payload;
                $slot = app(TimeSlots::class)->take($shop, isset($payload['_slot']) ? (string) $payload['_slot'] : null);
                unset($payload['_slot']);
                $placed = app(OnlineOrders::class)->place($shop, [...$payload, 'customer_id' => (int) $customer->id, ...$slot], (array) $row->lines);
                $placed->forceFill(['trade_member_id' => $row->member_id])->save();
            }

            $row->forceFill([
                'status' => $yes ? TradeRequest::APPROVED : TradeRequest::REFUSED,
                'decided_by' => $by?->id, 'decided_note' => $note !== null ? mb_substr($note, 0, 300) : null,
                'decided_at' => now(), 'online_order_id' => $placed?->id,
            ])->save();

            return $placed;
        });

        $member = $ask->member;

        if ($member !== null) {
            $this->sms->queue($member->phone, __($yes ? 'commerce::trade.sms_yes' : 'commerce::trade.sms_no', ['shop' => $shop->name(), 'total' => (string) $ask->total]),
                'commerce_trade_decided', $ask->id);
        }

        return $order;
    }
}
