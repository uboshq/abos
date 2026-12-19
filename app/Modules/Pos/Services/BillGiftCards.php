<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কাউন্টারের বিলে গিফট কার্ড — বিলের একটা সারি (CO/মালিক, ২০ ডিসেম্বর ২০২৬, রিটেল আদেশের (ঘ); Square/Shopify POS-এর মতো)।
 *
 * ── কীভাবে ───────────────────────────────────────────────────────────
 *   কাউন্টার কার্টে "GIFT-CARD" সেবা-পণ্যের সারি বসায় (দাম = কার্ডের মূল্য, মজুদ/খরচ নেই, ভ্যাট নেই)। বিল নিশ্চিত হলে
 *   [[\App\Modules\Pos\Listeners\IssueGiftCardsSoldOnTheBill]] এখানে ডাকে: সারির পরিমাণ যতটা ততটা কার্ড, আর একটা পুনঃশ্রেণী জাবেদা —
 *   বিলের খাতা টাকাটা বিক্রিতে (৪১xx) বসিয়েছিল, কিন্তু কার্ডের টাকা আয় নয়, দায় (IFRS 15):
 *     ডেবিট বিক্রি (সারির নিট) [+ ডেবিট ৫৩০০ ছাড়ের খরচ, যদি মূল্যের চেয়ে কম নেওয়া হয়ে থাকে] / ক্রেডিট ২১৫১ (কার্ডের মোট মূল্য)।
 *   ⓘ কার্ডের টাকা আয় হয় কার্ডে কেনার দিন ([[GiftCardService::redeem()]])।
 * ── ⛔ নিয়ম (CO-র শর্ত) ─────────────────────────────────────────────
 *   ১. একবারই — চাবি = বিল + সারি (`batch_no` = B{বিল}-{সারি}); শোনার কাজ আবার চললেও দ্বিতীয় কার্ড/জাবেদা নয়।
 *   ২. ঐ সারিতে ছাড়/অফার/পয়েন্ট নয় ([[assertLines()]], [[\App\Modules\Sales\Services\CounterOffers::spreadPoints()]])।
 *   ৩. বিল বাতিল বা ফেরত হলে কার্ড বন্ধ আর জাবেদা উল্টো ([[takeBack()]]); খরচ শুরু হওয়া কার্ড ফেরত হয় না।
 *   ৪. গোপন কোড কেবল প্রথম রসিদে — একবার পড়লেই মোছে ([[receiptCards()]]); আবার ছাপায় ঢাকা।
 */
final class BillGiftCards
{
    public const SETTING = 'pos.gift_card.product';

    private const CODE = 'GIFT-CARD';

    /** ⓘ প্রথম রসিদ কতক্ষণ কোড দেখাতে পারে */
    private const PIN_SECONDS = 900;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly GiftCardService $cards,
        private readonly VoucherService $vouchers,
    ) {}

    /** ⓘ কাউন্টারের গিফট কার্ড পণ্য — সেটিংয়ে কোড; না থাকলে প্রথম দরকারে খোলা (সেবা, মজুদ নেই) */
    public function productId(): ?int
    {
        if (! CompanyContext::has()) {
            return null;
        }
        $code = trim((string) $this->settings->get(self::SETTING, ''));
        if ($code !== '') {
            $found = Product::query()->where('code', $code)->first();
            if ($found !== null && $found->isService()) {
                return (int) $found->id;
            }
        }

        return DB::transaction(function (): int {
            $code = self::CODE;
            for ($n = 2; ; $n++) {
                $same = Product::query()->where('code', $code)->lockForUpdate()->first();
                if ($same === null) {
                    $product = Product::query()->create([
                        'code' => $code, 'name_en' => 'Gift card', 'name_bn' => 'গিফট কার্ড', 'is_service' => true,
                        'status' => DocumentStatus::CONFIRMED, 'is_active' => true, 'created_by' => auth()->id(),
                    ]);
                    break;
                }
                if ($same->isService()) {
                    $product = $same;
                    break;
                }
                $code = self::CODE.'-'.$n;
            }
            $this->settings->set(self::SETTING, $code);

            return (int) $product->id;
        });
    }

    /** ⓘ পণ্যটা গিফট কার্ডের কি না — খোলা ছাড়াই (নেই মানে না) */
    public function isCardProduct(int $productId): bool
    {
        $code = trim((string) $this->settings->get(self::SETTING, ''));

        return $code !== '' && Product::query()->whereKey($productId)->where('code', $code)->exists();
    }

    /**
     * ⛔ বিল বসার আগে — গিফট কার্ডের সারিতে হাতের ছাড় নয়, পরিমাণ পূর্ণ সংখ্যা, মূল্য শূন্যের বেশি।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function assertLines(array $lines): void
    {
        $code = trim((string) $this->settings->get(self::SETTING, ''));
        if ($code === '') {
            return;
        }
        $id = Product::query()->where('code', $code)->value('id');
        foreach ($lines as $i => $line) {
            if ((int) ($line['product_id'] ?? $line['id'] ?? 0) !== (int) $id) {
                continue;
            }
            $qty = (string) ($line['qty'] ?? '0');
            $rate = (string) ($line['rate'] ?? '0');
            if (preg_match('/^\d+(\.0+)?$/', $qty) !== 1 || bccomp($qty, '1', 4) < 0 || bccomp($qty, (string) GiftCardService::BULK_MAX, 4) > 0) {
                throw ValidationException::withMessages(["lines.$i.qty" => __('pos::gift.line_qty')]);
            }
            if (! is_numeric($rate) || bccomp($rate, '0', 4) <= 0) {
                throw ValidationException::withMessages(["lines.$i.rate" => __('pos::gift.amount_bad')]);
            }
            if (is_numeric($line['discount'] ?? null) && bccomp((string) $line['discount'], '0', 4) > 0) {
                throw ValidationException::withMessages(["lines.$i.discount" => __('pos::gift.line_no_discount')]);
            }
        }
    }

    /**
     * ⭐ বিল নিশ্চিত হলে — প্রতিটা গিফট-কার্ড সারির কার্ড আর পুনঃশ্রেণী জাবেদা, একবারই।
     *
     * @return int কয়টা কার্ড খোলা হল
     */
    public function issueFor(SalesInvoice $invoice): int
    {
        $code = trim((string) $this->settings->get(self::SETTING, ''));
        if ($code === '') {
            return 0;
        }
        $productId = (int) Product::query()->where('code', $code)->value('id');
        $lines = SalesInvoiceLine::query()->where('sales_invoice_id', $invoice->id)->where('product_id', $productId)->orderBy('id')->get();
        if ($lines->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($invoice, $lines): int {
            // ⓘ বিলে তালা — একই বিল দুই শোনায় একসাথে এলে দ্বিতীয়টা প্রথমটার লেখা দেখে
            SalesInvoice::acrossBranches()->whereKey($invoice->id)->lockForUpdate()->first();
            $made = 0;
            $pins = [];
            foreach ($lines as $line) {
                $batch = self::batchOf((int) $invoice->id, (int) $line->id);
                if (GiftCard::query()->where('batch_no', $batch)->exists()) {
                    continue;
                }
                $count = max(1, (int) $line->qty);
                $face = bcadd((string) $line->rate, '0', 4);
                $faceTotal = bcmul($face, (string) $count, 4);
                $charged = $this->lineNet($line);

                $voucher = $this->reclass($invoice, $faceTotal, $charged, false);
                for ($i = 0; $i < $count; $i++) {
                    $card = GiftCard::query()->create([
                        'company_id' => $invoice->company_id, 'branch_id' => $invoice->branch_id, 'kind' => GiftCard::GIFT,
                        'code' => $this->newCode(), 'customer_id' => null, 'amount' => $face, 'balance' => $face,
                        'status' => GiftCard::ACTIVE, 'note' => (string) $invoice->document_no, 'created_by' => auth()->id(),
                        'origin' => GiftCard::SOLD, 'batch_no' => $batch, 'delivery' => 'print',
                    ]);
                    $expiry = (int) $this->settings->get('pos.gift_card.valid_days', 0);
                    if ($expiry > 0) {
                        $card->forceFill(['expires_on' => now()->addDays($expiry)->toDateString()])->save();
                    }
                    GiftCardMove::query()->create([
                        'company_id' => $card->company_id, 'gift_card_id' => $card->id, 'kind' => GiftCardMove::ISSUE,
                        'amount' => $face, 'balance_after' => $face, 'voucher_id' => $voucher->id, 'invoice_id' => $invoice->id,
                        'note' => (string) $invoice->document_no, 'ref' => $batch.':'.$i, 'created_by' => auth()->id(),
                    ]);
                    $card->auditAction('gift_card_sold', __('pos::gift.audit', ['code' => $card->code, 'amount' => $face]));
                    $pins[] = ['code' => (string) $card->code, 'amount' => $face, 'pin' => $this->cards->issuePin($card)];
                    $made++;
                }
            }
            if ($pins !== []) {
                // ⓘ কেবল প্রথম রসিদের জন্য, অল্প সময় — একবার পড়লেই মোছে
                // ⛔ খোলা কোড ক্যাশের সারিতে লেখা নয় — এনক্রিপ্ট করে (কোড কেবল হ্যাশে থাকে, এটা প্রথম রসিদের জন্য অল্প সময়)
                Cache::put(self::pinKey((int) $invoice->id), \Illuminate\Support\Facades\Crypt::encryptString(json_encode($pins, JSON_THROW_ON_ERROR)), self::PIN_SECONDS);
            }

            return $made;
        });
    }

    /**
     * ⭐ বিল বাতিল (`cancel:`) বা ফেরত (`return:{id}`) — ঐ গিফট-কার্ড সারির কার্ড বন্ধ আর জাবেদা উল্টো।
     * ⛔ যে কার্ডে খরচ শুরু হয়েছে সেটা ফেরত নয় — পুরো বাতিল/ফেরতই থামে (টাকা দুইবার ফেরত যেত)।
     */
    public function takeBack(SalesInvoice $invoice, string $ref): void
    {
        $cards = GiftCard::query()->where('batch_no', 'like', 'B'.$invoice->id.'-%')->orderBy('id');
        if (! (clone $cards)->exists()) {
            return;
        }

        $want = null;
        if (str_starts_with($ref, 'return:')) {
            // ⓘ ফেরতে কেবল ফেরত আসা গিফট-কার্ড সারির পরিমাণ
            $returnId = (int) substr($ref, 7);
            $productId = $this->productIdIfAny();
            $want = (int) DB::table('sal_return_lines')->where('company_id', $invoice->company_id)
                ->where('sales_return_id', $returnId)->where('product_id', $productId)->sum('qty');
            if ($want <= 0) {
                return;
            }
        }

        $open = $cards->whereNotIn('status', [GiftCard::CLOSED, GiftCard::VOID])->lockForUpdate()->get();
        $take = $want === null ? $open : $open->take($want);
        if ($want !== null && $take->count() < $want) {
            throw ValidationException::withMessages(['lines' => __('pos::gift.line_already_closed')]);
        }
        foreach ($take as $card) {
            if (bccomp((string) $card->balance, (string) $card->amount, 4) !== 0 || $card->status !== GiftCard::ACTIVE) {
                throw ValidationException::withMessages(['lines' => __('pos::gift.line_spent', ['code' => $card->code])]);
            }
        }
        if ($take->isEmpty()) {
            return;
        }

        $face = array_reduce($take->all(), fn (string $c, GiftCard $g) => bcadd($c, (string) $g->amount, 4), '0');
        // ⓘ নেওয়া টাকা — সারির মূল্যের অনুপাতে (ছাড় নেই বলে সাধারণত সমান)
        $charged = $face;
        $firstLine = (int) substr((string) $take->first()->batch_no, strlen('B'.$invoice->id.'-'));
        $line = SalesInvoiceLine::query()->whereKey($firstLine)->first();
        if ($line !== null) {
            $lineFace = bcmul((string) $line->rate, (string) max(1, (int) $line->qty), 4);
            if (bccomp($lineFace, '0', 4) > 0) {
                $charged = bcdiv(bcmul($this->lineNet($line), $face, 8), $lineFace, 4);
            }
        }
        $voucher = $this->reclass($invoice, $face, $charged, true);

        foreach ($take as $card) {
            $left = (string) $card->balance;
            $card->forceFill(['balance' => 0, 'status' => GiftCard::CLOSED, 'closed_at' => now()])->save();
            GiftCardMove::query()->create([
                'company_id' => $card->company_id, 'gift_card_id' => $card->id, 'kind' => GiftCardMove::REFUND,
                'amount' => $left, 'balance_after' => 0, 'voucher_id' => $voucher->id, 'invoice_id' => $invoice->id,
                'note' => $ref, 'ref' => $ref.':'.$card->id, 'created_by' => auth()->id(),
            ]);
            $card->auditAction('gift_card_closed', __('pos::gift.closed_audit', ['code' => $card->code, 'amount' => $left, 'reason' => $ref]));
        }
    }

    /**
     * ⓘ রসিদের জন্য — এই বিলের কার্ড; গোপন কোড কেবল প্রথমবার (তারপর মোছা), আবার ছাপায় `null`।
     *
     * @return list<array{code: string, amount: string, pin: string|null}>
     */
    public function receiptCards(int $invoiceId): array
    {
        // ⓘ মেরামতের পথ — বিল নিশ্চিত অথচ কার্ড খোলেনি (শোনার কাজ মাঝপথে থেমেছিল) হলে এখন খোলে; একবারই ([[issueFor()]])
        $invoice = SalesInvoice::query()->find($invoiceId);
        if ($invoice !== null && $invoice->status === DocumentStatus::CONFIRMED && ! GiftCard::query()->where('batch_no', 'like', 'B'.$invoiceId.'-%')->exists()) {
            $this->issueFor($invoice);
        }
        $sealed = Cache::pull(self::pinKey($invoiceId));
        try {
            $pins = is_string($sealed) ? json_decode(\Illuminate\Support\Facades\Crypt::decryptString($sealed), true, 4, JSON_THROW_ON_ERROR) : [];
        } catch (\Throwable) {
            $pins = [];
        }
        $pinOf = [];
        foreach (is_array($pins) ? $pins : [] as $p) {
            $pinOf[(string) $p['code']] = (string) $p['pin'];
        }

        return GiftCard::query()->where('batch_no', 'like', 'B'.$invoiceId.'-%')->orderBy('id')->get()
            ->map(fn (GiftCard $c) => ['code' => (string) $c->code, 'amount' => (string) $c->amount, 'pin' => $pinOf[(string) $c->code] ?? null])
            ->values()->all();
    }

    public static function batchOf(int $invoiceId, int $lineId): string
    {
        return 'B'.$invoiceId.'-'.$lineId;
    }

    private static function pinKey(int $invoiceId): string
    {
        return 'pos.bill_cards.pins.'.CompanyContext::id().'.'.$invoiceId;
    }

    private function productIdIfAny(): int
    {
        $code = trim((string) $this->settings->get(self::SETTING, ''));

        return $code === '' ? 0 : (int) Product::query()->where('code', $code)->value('id');
    }

    /** ⓘ সারির নিট (ভ্যাট বাদে) — সারির রাখা মোট থাকলে সেটা, নয়তো পরিমাণ × দর − ছাড় */
    private function lineNet(SalesInvoiceLine $line): string
    {
        $gross = bcmul((string) $line->qty, (string) $line->rate, 4);
        $net = bcsub($gross, (string) ($line->discount ?? '0'), 4);

        return bccomp($net, '0', 4) > 0 ? $net : '0';
    }

    /**
     * ⓘ পুনঃশ্রেণী — ডেবিট বিক্রি (নেওয়া) + ৫৩০০ (মূল্যের চেয়ে কম নেওয়া অংশ) / ক্রেডিট ২১৫১ (মূল্য); `$back` হলে উল্টো।
     */
    private function reclass(SalesInvoice $invoice, string $face, string $charged, bool $back): Voucher
    {
        $charged = bccomp($charged, $face, 4) > 0 ? $face : $charged;
        $gap = bcsub($face, $charged, 4);
        $sales = (int) StandardChart::accountFor(StandardChart::SALES)->id;
        $liability = (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id;
        $discount = (int) StandardChart::accountFor(StandardChart::DISCOUNT_GIVEN)->id;
        $side = fn (string $amount, bool $debit) => ($debit xor $back) ? ['debit' => $amount, 'credit' => '0'] : ['debit' => '0', 'credit' => $amount];
        $narration = __($back ? 'pos::gift.narration_bill_back' : 'pos::gift.narration_bill', ['no' => $invoice->document_no]);

        $lines = [];
        if (bccomp($charged, '0', 4) > 0) {
            $lines[] = ['account_id' => $sales, 'narration' => $narration] + $side($charged, true);
        }
        if (bccomp($gap, '0', 4) > 0) {
            $lines[] = ['account_id' => $discount, 'narration' => $narration] + $side($gap, true);
        }
        $lines[] = ['account_id' => $liability, 'narration' => $narration] + $side($face, false);

        return $this->vouchers->post($this->vouchers->create([
            'type' => Voucher::JOURNAL,
            'trx_date' => now()->toDateString(),
            'branch_id' => $invoice->branch_id,
            'narration' => $narration,
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $lines));
    }

    /** ১৬ অঙ্কের নম্বর — [[GiftCardService]]-এর একই ধাঁচ */
    private function newCode(): string
    {
        do {
            $code = implode('-', array_map(fn () => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT), range(1, 4)));
        } while (GiftCard::query()->where('code', $code)->exists());

        return $code;
    }
}
