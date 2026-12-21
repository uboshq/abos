<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\RestOrderLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ রেস্টুরেন্টের অর্ডার — খোলা, পদ যোগ, রান্নাঘরে পাঠানো, বাতিল, টেবিল বদল, বিলে তোলা (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 *
 * ── টাকা কোথায় নেওয়া হয় ────────────────────────────────────────────
 * ⭐ এখানে নয়। "বিলে তুলুন" অর্ডারটাকে কাউন্টারের **রাখা বিল** বানিয়ে কাউন্টারে পাঠায় ([[PosService::park()]], `to_counter`),
 *   আর ক্যাশিয়ার আগের মতোই টাকা নেন — ভ্যাট, ছাড়ের সই, ভাগ করা বিল, কার্ড/MFS, খাতা, মজুদ সব একই পথে।
 *   ⛔ তাই এখানে দ্বিতীয় কোনো টাকার নিয়ম নেই। বিল পাকা হলে [[CloseTheOrderWhenItsBillIsPaid]] অর্ডার বন্ধ করে।
 *
 * ── রান্নাঘর ─────────────────────────────────────────────────────────
 * প্রতিটা লাইন নিজের উৎস ধরে একবারই টিকিট পায় ([[RestOrder::KITCHEN_SOURCE]])। ⛔ বিল পাকা হলে বিলের পুরো টিকিট আবার যায় না —
 *   [[SendTheOrderToTheKitchen]] অর্ডার থেকে আসা বিল চেনে আর ছেড়ে দেয়।
 */
final class RestaurantOrders
{
    use ReadsTheRowUnderLock;

    public function __construct(private readonly KitchenTicketService $kitchen, private readonly PosService $pos) {}

    /** @param array{kind: string, table_id?: int|null, covers?: int|null, guest_name?: string|null, guest_phone?: string|null, menu_card_id?: int|null, note?: string|null, delivery_address?: string|null, customer_id?: int|null} $data */
    public function open(array $data, User $by): RestOrder
    {
        return DB::transaction(function () use ($data, $by): RestOrder {
            $branchId = RestaurantBranch::required();
            $kind = $data['kind'];
            $tableId = $kind === RestOrder::DINE_IN ? ($data['table_id'] ?? null) : null;

            if ($kind === RestOrder::DINE_IN) {
                if ($tableId === null) {
                    throw ValidationException::withMessages(['table_id' => __('restaurant::orders.table_needed')]);
                }
                $table = DiningTable::query()->where('branch_id', $branchId)->lockForUpdate()->findOrFail($tableId);
                $this->guardTableFree($table);
                // ⭐ অতিথি বসলেন মানে টেবিল পরিষ্কার হয়ে গেছে — "পরিষ্কার বাকি" দাগ নিজে ওঠে, নইলে বিল শেষে আবার দাগ পড়ার আগ পর্যন্ত
                //   বোর্ডে ভুল খবর থাকত (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)
                if ((bool) $table->needs_cleaning) {
                    $table->forceFill(['needs_cleaning' => false])->save();
                }
            }
            if ($kind === RestOrder::DELIVERY && blank($data['delivery_address'] ?? null)) {
                throw ValidationException::withMessages(['delivery_address' => __('restaurant::orders.address_needed')]);
            }

            $order = RestOrder::query()->create([
                'company_id' => CompanyContext::id(), 'branch_id' => $branchId, 'kind' => $kind, 'table_id' => $tableId,
                'covers' => max(1, (int) ($data['covers'] ?? 1)), 'customer_id' => $data['customer_id'] ?? null,
                'guest_name' => $data['guest_name'] ?? null, 'guest_phone' => $data['guest_phone'] ?? null,
                'waiter_id' => $by->id, 'menu_card_id' => $data['menu_card_id'] ?? $this->cardFor($kind)?->id,
                'status' => RestOrder::OPEN, 'note' => $data['note'] ?? null,
                'delivery_address' => $kind === RestOrder::DELIVERY ? ($data['delivery_address'] ?? null) : null,
                'delivery_state' => $kind === RestOrder::DINE_IN ? null : DeliveryDesk::PREPARING,
                'opened_by' => $by->id,
            ]);
            $order->forceFill(['order_no' => 'RO-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)])->save();

            return $order;
        });
    }

    /** ⓘ এখন চলা কার্ড, পথ ধরে — না থাকলে null (তখন পণ্যের দাম)। */
    public function cardFor(string $kind): ?MenuCard
    {
        $branchId = CompanyContext::branchId();

        return MenuCard::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->orderBy('sort')->orderBy('id')->get()
            ->first(fn (MenuCard $c) => $c->isOpenAt(now(), $kind));
    }

    public function addLine(RestOrder $order, Product $product, string $qty, int $course, ?string $note, User $by): RestOrderLine
    {
        $this->guardOpen($order);
        if (bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages(['qty' => __('restaurant::orders.qty_needed')]);
        }

        $item = $order->menu_card_id === null ? null
            : MenuCardItem::query()->where('menu_card_id', $order->menu_card_id)->where('product_id', $product->id)->first();
        if ($item !== null && ! $item->is_available) {
            throw ValidationException::withMessages(['product' => __('restaurant::orders.sold_out', ['dish' => $product->name()])]);
        }

        $rate = $item?->effectivePrice() ?? (string) ($product->sale_price ?? '0');
        // ⛔ দাম ছাড়া বিক্রি নয় — মালিকের নিয়ম (২৩ সেপ্টেম্বর ২০২৬), কাউন্টারের মতোই
        if (bccomp($rate, '0', 4) <= 0) {
            throw ValidationException::withMessages(['product' => __('restaurant::orders.no_price', ['dish' => $product->name()])]);
        }

        return RestOrderLine::query()->create(['company_id' => $order->company_id, 'order_id' => $order->id, 'product_id' => $product->id,
            'qty' => $qty, 'rate' => $rate, 'course' => max(1, min(9, $course)), 'note' => filled($note) ? trim((string) $note) : null, 'added_by' => $by->id]);
    }

    /** ⭐ রান্নাঘরে পাঠানো — যা এখনো যায়নি, কেবল সেগুলো; ফেরত: কয়টা লাইন গেল। ⓘ `course` দিলে কেবল ঐ কোর্স ("এখন মেইন")। */
    public function fire(RestOrder $order, ?int $course = null): int
    {
        $this->guardOpen($order);

        return DB::transaction(function () use ($order, $course): int {
            $lines = RestOrderLine::query()->with('product')->where('order_id', $order->id)
                ->whereNull('fired_at')->whereNull('voided_at')
                ->when($course !== null, fn ($q) => $q->where('course', $course))
                ->lockForUpdate()->get();

            $where = $order->table?->code ?? __('restaurant::orders.kind_'.$order->kind);
            foreach ($lines as $line) {
                if ($line->product !== null) {
                    $this->kitchen->raise(RestOrder::KITCHEN_SOURCE, (int) $line->id, (string) $order->order_no,
                        [['product' => $line->product, 'qty' => (string) $line->qty]], (int) $order->branch_id,
                        trim($where.($line->note ? ' · '.$line->note : '')));
                }
                $line->forceFill(['fired_at' => now()])->save();
            }

            return $lines->count();
        });
    }

    /**
     * ⭐ লাইন বাতিল — রান্নাঘরে না গেলে মুছে যায়; গেলে কারণসহ "বাতিল" থাকে আর টিকিট ওঠে।
     * ⛔ পাঠানো লাইন বাতিলে আলাদা চাবি (`restaurant.order.void`) — রান্না হওয়া খাবার মানে টাকা।
     */
    public function voidLine(RestOrderLine $line, ?string $reason, User $by): void
    {
        $order = $line->order;
        $this->guardOpen($order);

        if ($line->fired_at === null) {
            $line->delete();

            return;
        }
        if (! $by->can('restaurant.order.void')) {
            throw ValidationException::withMessages(['reason' => __('restaurant::orders.void_needs_key')]);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('restaurant::orders.reason_needed')]);
        }

        DB::transaction(function () use ($line, $reason, $by): void {
            $line->forceFill(['voided_at' => now(), 'void_reason' => trim((string) $reason), 'voided_by' => $by->id])->save();
            $this->kitchen->withdraw(RestOrder::KITCHEN_SOURCE, (int) $line->id);
        });
    }

    public function moveTable(RestOrder $order, DiningTable $to): void
    {
        $this->guardOpen($order);
        if ($order->kind !== RestOrder::DINE_IN || $to->branch_id !== $order->branch_id) {
            throw ValidationException::withMessages(['table_id' => __('restaurant::orders.table_busy')]);
        }

        DB::transaction(function () use ($order, $to): void {
            $locked = DiningTable::query()->lockForUpdate()->findOrFail($to->id);
            $this->guardTableFree($locked, $order->id);
            $order->forceFill(['table_id' => $locked->id])->save();
        });
    }

    /**
     * ⭐ বিলে তোলা — বাকি লাইন রান্নাঘরে, তারপর রাখা বিল বানিয়ে কাউন্টারে।
     */
    public function bill(RestOrder $order, User $by): SalesInvoice
    {
        $this->guardOpen($order);
        $this->fire($order);

        $lines = RestOrderLine::query()->where('order_id', $order->id)->whereNull('voided_at')->orderBy('id')->get();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['order' => __('restaurant::orders.nothing_to_bill')]);
        }

        return DB::transaction(function () use ($order, $lines, $by): SalesInvoice {
            $where = $order->table?->code ?? __('restaurant::orders.kind_'.$order->kind);
            // the menu card's own price passes the sales price rule - only those lines, vouched inside this call ([[RestaurantPricedBills]])
            /*
             * ⭐ সার্ভিস চার্জ — কেবল বসে খাওয়ার বিলে, পদের দামের যোগফলের ওপর (গভীর অডিট, ২১ ডিসেম্বর ২০২৬; সেটিং
             *   `restaurant.service_charge_percent`, ০ = নেই)। ⓘ বিলের "খরচ" ঘরে বসে, কাউন্টার খুললে সেখানেই দেখায় ও বদলানো যায়।
             */
            $pct = (string) (app(\App\Core\Services\SettingsService::class)->get('restaurant.service_charge_percent', 0) ?: '0');
            $service = $order->kind === RestOrder::DINE_IN && is_numeric($pct) && bccomp($pct, '0', 4) > 0
                ? number_format((float) bcdiv(bcmul((string) $lines->reduce(fn ($sum, RestOrderLine $l) => bcadd($sum, bcmul((string) $l->qty, (string) $l->rate, 4), 4), '0'), $pct, 4), '100', 4), 2, '.', '')
                : null;

            $invoice = RestaurantPricedBills::vouching($this->cardPriced($order, $lines), fn () => $this->pos->park([
                'customer_id' => $order->customer_id,
                'narration' => mb_substr($order->order_no.' · '.$where.($order->guest_name ? ' · '.$order->guest_name : ''), 0, 120),
            ] + ($service !== null && bccomp($service, '0', 2) > 0 ? ['freight_charge' => $service] : []), $lines->map(fn (RestOrderLine $l) => ['product_id' => $l->product_id, 'qty' => (string) $l->qty, 'rate' => (string) $l->rate, 'discount' => '0'])->all()));

            $invoice->forceFill(['to_counter_at' => now(), 'to_counter_by' => $by->id])->save();
            $order->forceFill(['status' => RestOrder::BILLED, 'sales_invoice_id' => $invoice->id, 'billed_at' => now()])->save();

            return $invoice;
        });
    }

    /**
     * The lines whose rate is the order's menu card price for that dish today - a hand-changed rate is not vouched.
     *
     * @param  \Illuminate\Support\Collection<int, RestOrderLine>  $lines
     * @return list<array{product_id: int, rate: string, reason: string}>
     */
    private function cardPriced(RestOrder $order, \Illuminate\Support\Collection $lines): array
    {
        if ($order->menu_card_id === null) {
            return [];
        }
        $card = MenuCard::query()->find($order->menu_card_id);
        $items = MenuCardItem::query()->with('product')->where('menu_card_id', $order->menu_card_id)
            ->whereIn('product_id', $lines->pluck('product_id')->unique()->all())->get()->keyBy('product_id');

        $out = [];
        foreach ($lines as $l) {
            $item = $items->get($l->product_id);
            if ($item !== null && bccomp($item->effectivePrice(), (string) $l->rate, 4) === 0) {
                $out[] = ['product_id' => (int) $l->product_id, 'rate' => (string) $l->rate,
                    'reason' => __('restaurant::orders.priced_by_card', ['card' => $card?->code ?? ''])];
            }
        }

        return $out;
    }

    /** ⓘ কাউন্টারে বিলটা বাতিল/মোছা হলে অর্ডার আবার খোলা যায়, যাতে টেবিল আটকে না থাকে। */
    public function reopenIfBillDropped(RestOrder $order): bool
    {
        if ($order->status !== RestOrder::BILLED) {
            return false;
        }
        $invoice = SalesInvoice::query()->withTrashed()->find($order->sales_invoice_id);
        if ($invoice !== null && $invoice->deleted_at === null && $invoice->status !== DocumentStatus::CANCELLED) {
            return false;
        }

        $order->forceFill(['status' => RestOrder::OPEN, 'sales_invoice_id' => null, 'billed_at' => null])->save();

        return true;
    }

    /** ⭐ বাতিল — কেবল খোলা অর্ডার; রান্নাঘরে কিছু গিয়ে থাকলে বাতিলের চাবি আর কারণ লাগে। */
    public function cancel(RestOrder $order, ?string $reason, User $by): void
    {
        $this->guardOpen($order);
        $fired = RestOrderLine::query()->where('order_id', $order->id)->whereNotNull('fired_at')->whereNull('voided_at')->get();

        if ($fired->isNotEmpty() && ! $by->can('restaurant.order.void')) {
            throw ValidationException::withMessages(['reason' => __('restaurant::orders.void_needs_key')]);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('restaurant::orders.reason_needed')]);
        }

        DB::transaction(function () use ($order, $fired, $reason, $by): void {
            // ⓘ abos-64 (fc20) — একই সময়ে বিল হয়ে গেলে বা আগেই বাতিল হলে আর বাতিল নয়
            $this->lockFresh($order);
            $this->guardOpen($order);
            foreach ($fired as $line) {
                $line->forceFill(['voided_at' => now(), 'void_reason' => trim((string) $reason), 'voided_by' => $by->id])->save();
                $this->kitchen->withdraw(RestOrder::KITCHEN_SOURCE, (int) $line->id);
            }
            $order->forceFill(['status' => RestOrder::CANCELLED, 'cancel_reason' => trim((string) $reason)])->save();
        });
    }

    /** ⭐ বিল পাকা — অর্ডার বন্ধ, বসার টেবিল "পরিষ্কার বাকি"। */
    public function markPaid(RestOrder $order): void
    {
        if ($order->status === RestOrder::PAID) {
            return;
        }
        $order->forceFill(['status' => RestOrder::PAID, 'paid_at' => now()])->save();
        if ($order->table_id !== null) {
            DiningTable::query()->whereKey($order->table_id)->update(['needs_cleaning' => true]);
        }
    }

    private function guardOpen(RestOrder $order): void
    {
        if ($order->status !== RestOrder::OPEN) {
            throw ValidationException::withMessages(['order' => __('restaurant::orders.not_open', ['no' => $order->order_no])]);
        }
    }

    private function guardTableFree(DiningTable $table, ?int $exceptOrderId = null): void
    {
        $busy = ! $table->is_active || RestOrder::query()->where('table_id', $table->id)->whereIn('status', RestOrder::LIVE)
            ->when($exceptOrderId !== null, fn ($q) => $q->whereKeyNot($exceptOrderId))->exists();

        if ($busy) {
            throw ValidationException::withMessages(['table_id' => __('restaurant::orders.table_busy')]);
        }
    }
}
