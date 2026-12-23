<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\OpeningBalanceService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Notifications\GiftCardMail;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গিফট কার্ড আর স্টোর ক্রেডিট (মালিক, ১৮ ডিসেম্বর ২০২৬: Retail মেনুর "শীঘ্রই" শেষ করো)।
 *
 * ── খাতা (IFRS 15 — আগে নেওয়া টাকা আয় নয়, দায়) ─────────────────────
 *   গিফট কার্ড বেচা:   ডেবিট টাকার খাত (নগদ/ব্যাংক)     / ক্রেডিট ২১৫১ দায়
 *   স্টোর ক্রেডিট দেওয়া: ডেবিট ক্রেতার পাওনা (তার অগ্রিম কমে) / ক্রেডিট ২১৫১ দায়
 *   কার্ডে কেনা (পরের ধাপ, কাউন্টারে): ডেবিট ২১৫১ / ক্রেডিট ক্রেতার পাওনা — তখনই বিক্রি।
 * ⛔ স্টোর ক্রেডিট কেবল ক্রেতার নিজের জমা থেকে (খাতায় তার অগ্রিম/ফেরতের পাওনা যতটুকু) — হাওয়া থেকে টাকা নয়।
 * ⛔ ব্যালান্স বদলায় কেবল এখানে, কার্ডের সারিতে তালা দিয়ে; প্রতিবার একটা নড়াচড়ার সারি।
 */
final class GiftCardService
{
    public function __construct(private readonly VoucherService $vouchers) {}

    /** গিফট কার্ড বেচা — ক্রেতা টাকা দিলেন, কার্ড পেলেন */
    public function sell(string $amount, int $moneyAccountId, ?Customer $customer, ?string $expiresOn, ?string $note, ?string $reference = null): GiftCard
    {
        $amount = $this->amount($amount);
        $liability = StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY);

        return DB::transaction(function () use ($amount, $moneyAccountId, $customer, $expiresOn, $note, $liability, $reference): GiftCard {
            $card = $this->open(GiftCard::GIFT, $amount, $customer, $expiresOn, $note);

            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::RECEIPT,
                'trx_date' => now()->toDateString(),
                'branch_id' => $card->branch_id,
                'instrument' => $this->instrumentFor($moneyAccountId),
                // ⓘ a bank/MFS account needs its transaction number (VoucherService's bank reference rule); cash leaves it empty
                'instrument_no' => filled($reference) ? trim((string) $reference) : null,
                'narration' => __('pos::gift.narration_sell', ['code' => $card->code]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::RECEIPT,
                fromAccountId: (int) $liability->id,
                toAccountId: $moneyAccountId,
                amount: $amount,
            )));

            $this->move($card, GiftCardMove::ISSUE, $amount, (int) $voucher->id, null, $note);
            $card->auditAction('gift_card_sold', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $card;
        });
    }

    /**
     * ⭐ পুরনো ব্যবস্থার কার্ড — নম্বর আর বাকি টাকা যেমন ছিল (আমদানি, বিউটি পরিকল্পনা §৭-১৮; ১৯ ডিসেম্বর ২০২৬; [[GiftCardOpeningImporter]])।
     * ⓘ খাতায় খোলা জের: ক্রেডিট ২১৫১ / ডেবিট খোলা মূলধন ([[OpeningBalanceService::forLiability()]]) — কেউ আজ টাকা দেননি।
     * ⛔ নম্বর কোম্পানিতে একটাই (টেবিলের অনন্য চাবি) — একই কার্ড দুবার বসে না।
     */
    public function opening(string $code, string $amount, ?Customer $customer, ?string $expiresOn, ?int $branchId): GiftCard
    {
        $amount = $this->amount($amount);

        return DB::transaction(function () use ($code, $amount, $customer, $expiresOn, $branchId): GiftCard {
            $card = GiftCard::query()->create([
                'company_id' => CompanyContext::id(), 'branch_id' => $branchId, 'kind' => GiftCard::GIFT, 'code' => trim($code),
                'customer_id' => $customer?->id, 'amount' => $amount, 'balance' => $amount, 'status' => GiftCard::ACTIVE,
                'expires_on' => $expiresOn, 'note' => __('pos::gift.opening_note'), 'created_by' => auth()->id(),
            ]);
            app(OpeningBalanceService::class)->forLiability(
                'pos_gift_card', (int) $card->id, $card->code, $amount, StandardChart::GIFT_CARD_LIABILITY, null, $branchId);

            $this->move($card, GiftCardMove::ISSUE, $amount, null, null, __('pos::gift.opening_note'));
            $card->auditAction('gift_card_opening', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $card;
        });
    }

    /** স্টোর ক্রেডিট — নামের ক্রেতার নিজের জমা (অগ্রিম/ফেরতের পাওনা) কার্ডে তুলে দেওয়া */
    public function credit(Customer $customer, string $amount, ?string $expiresOn, string $note): GiftCard
    {
        $amount = $this->amount($amount);
        $liability = StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY);
        $receivable = StandardChart::accountFor(StandardChart::RECEIVABLE);

        return DB::transaction(function () use ($customer, $amount, $expiresOn, $note, $liability, $receivable): GiftCard {
            // ⛔ ক্রেতার জমা (খাতায় ঋণাত্মক পাওনা) যতটুকু, তার বেশি নয় — একই লেনদেনে আবার পড়ে
            $owed = bcsub('0', Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail()->outstanding(), 4);
            if (bccomp($amount, $owed, 4) > 0) {
                throw ValidationException::withMessages(['amount' => __('pos::gift.credit_over', ['have' => bccomp($owed, '0', 4) > 0 ? $owed : '0'])]);
            }

            $card = $this->open(GiftCard::CREDIT, $amount, $customer, $expiresOn, $note);

            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::JOURNAL,
                'trx_date' => now()->toDateString(),
                'branch_id' => $card->branch_id,
                'party_type' => 'customer',
                'party_id' => $customer->id,
                'narration' => __('pos::gift.narration_credit', ['code' => $card->code]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::JOURNAL,
                fromAccountId: (int) $liability->id,
                toAccountId: (int) $receivable->id,
                amount: $amount,
            )));

            $this->move($card, GiftCardMove::ISSUE, $amount, (int) $voucher->id, null, $note);
            $card->auditAction('store_credit_given', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $card;
        });
    }

    /**
     * ⭐ ক্যাশব্যাক — কেনার পরে ক্রেতার নামে স্টোর ক্রেডিট (Retail, ১৮ ডিসেম্বর ২০২৬; অফার সই হয়ে চালু, [[CounterOffers::earnOn()]])।
     * ⓘ [[credit()]]-এর মতো কার্ড, কিন্তু উৎস ছাড়ের খরচ: ডেবিট ৫৩০০ / ক্রেডিট ২১৫১ — ক্রেতার নিজের জমা কাটে না।
     * ⓘ মেয়াদ সেটিং `promotion.cashback_days` (ফাঁকা/০ = মেয়াদ নেই)।
     */
    public function cashback(Customer $customer, string $amount, SalesInvoice $invoice, string $why = 'cashback'): GiftCard
    {
        $amount = $this->amount($amount);
        $liability = StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY);
        $expense = StandardChart::accountFor(StandardChart::DISCOUNT_GIVEN);
        $days = (int) app(SettingsService::class)->get('promotion.cashback_days', 90);

        return DB::transaction(function () use ($customer, $amount, $invoice, $liability, $expense, $days, $why): GiftCard {
            // ⓘ রেফারেলের পুরস্কারও একই পথে — যিনি নিয়ে এলেন তাঁর নামে ([[CounterOffers::earnOn()]])
            $note = __($why === 'referral' ? 'pos::gift.referral_note' : 'pos::gift.cashback_note', ['no' => $invoice->document_no]);
            $card = $this->open(GiftCard::CREDIT, $amount, $customer, $days > 0 ? now()->addDays($days)->toDateString() : null, $note);
            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::JOURNAL,
                'trx_date' => now()->toDateString(),
                'branch_id' => $card->branch_id,
                'narration' => __('pos::gift.narration_cashback', ['code' => $card->code, 'no' => $invoice->document_no]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::JOURNAL,
                fromAccountId: (int) $liability->id,
                toAccountId: (int) $expense->id,
                amount: $amount,
            )));
            $this->move($card, GiftCardMove::ISSUE, $amount, (int) $voucher->id, (int) $invoice->id, $note);
            $card->auditAction('cashback_given', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $card;
        });
    }

    /** @var array<string, string> ঘটনা → ক্রেতার নিজের কার্ডের ঘাটতি (এই অনুরোধে; ফেরতের নগদ থেকে কাটতে) */
    private static array $shortByRef = [];

    /**
     * ⭐ ক্যাশব্যাক/রেফারেলের ক্রেডিট ফেরত নেওয়া — বিল ফেরত বা বাতিলে (CO/মালিক, ১৮ ডিসেম্বর ২০২৬)।
     *
     * ⓘ যে কার্ডগুলো এই বিলের জন্য খুলেছিল ([[cashback()]], ISSUE-এর `invoice_id`), প্রতিটা থেকে দেওয়া অঙ্কের `$fraction` ভাগ:
     *   কার্ডে যত বাকি তত পর্যন্ত কাটা — ডেবিট ২১৫১ / ক্রেডিট ৫৩০০; বাকিটা (আগেই খরচ হয়ে গেলে) কার্ডের মালিকের পাওনায় —
     *   ডেবিট ক্রেতার পাওনা / ক্রেডিট ৫৩০০। ক্রেতার নিজের ঘাটতিটা কাউন্টারের নগদ ফেরত থেকে কমে ([[PosService::takeBack()]]),
     *   তাই পাওনা শূন্যে মেলে; নগদ না গেলে পাওনাই থাকে।
     * ⛔ এক কার্ডে এক ঘটনায় একবার (`ref` ইউনিক); কয়েক ঘটনা মিলে দেওয়া অঙ্কের বেশি নয়। প্রতিটা ঘটনা খাতায়, নড়াচড়ায় আর অডিটে।
     *
     * @return array{taken: string, short: string, buyer_short: string}
     */
    public function clawback(SalesInvoice $invoice, string $ref, string $fraction): array
    {
        $fraction = bccomp($fraction, '0', 6) < 0 ? '0' : (bccomp($fraction, '1', 6) > 0 ? '1' : $fraction);
        $out = ['taken' => '0', 'short' => '0', 'buyer_short' => '0'];
        // ⓘ only the bill's cashback/referral credit (kind CREDIT) — a gift card SOLD on the same bill also carries an ISSUE move with
        //   this invoice_id, but the buyer paid for it; its return is [[BillGiftCards::takeBack()]] (rt22b: clawback emptied it first)
        $cardIds = GiftCard::query()->where('kind', GiftCard::CREDIT)
            ->whereIn('id', GiftCardMove::query()->where('kind', GiftCardMove::ISSUE)->where('invoice_id', $invoice->id)->select('gift_card_id'))
            ->pluck('id');
        if ($cardIds->isEmpty() || bccomp($fraction, '0', 6) === 0) {
            return $out;
        }

        return DB::transaction(function () use ($invoice, $ref, $fraction, $cardIds, $out): array {
            $liability = StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY);
            $expense = StandardChart::accountFor(StandardChart::DISCOUNT_GIVEN);
            $receivable = StandardChart::accountFor(StandardChart::RECEIVABLE);

            foreach (GiftCard::query()->whereKey($cardIds)->orderBy('id')->lockForUpdate()->get() as $card) {
                $moves = GiftCardMove::query()->where('gift_card_id', $card->id)->where('kind', GiftCardMove::CLAWBACK);
                if ((clone $moves)->whereIn('ref', [$ref, $ref.':short'])->exists()) {
                    continue;
                }
                $room = bcsub((string) $card->amount, (string) (clone $moves)->sum('amount'), 4);
                $due = bcdiv(bcmul((string) $card->amount, $fraction, 6), '1', 2);
                $due = bccomp($due, $room, 4) > 0 ? $room : $due;
                if (bccomp($due, '0', 4) <= 0) {
                    continue;
                }
                $take = bccomp($due, (string) $card->balance, 4) > 0 ? (string) $card->balance : $due;
                $short = bcsub($due, $take, 4);
                $note = __('pos::gift.clawback_note', ['no' => $invoice->document_no]);

                if (bccomp($take, '0', 4) > 0) {
                    $voucher = $this->journal($card, $note, (int) $expense->id, (int) $liability->id, $take, null);
                    $card->balance = bcsub((string) $card->balance, $take, 4);
                    $card->save();
                    $this->clawMove($card, $take, (int) $voucher->id, (int) $invoice->id, $note, $ref);
                }
                if (bccomp($short, '0', 4) > 0) {
                    // ⓘ কার্ডের টাকা আগেই খরচ — ঘাটতি কার্ডের মালিকের পাওনায়
                    $voucher = $this->journal($card, __('pos::gift.clawback_short', ['no' => $invoice->document_no]), (int) $expense->id, (int) $receivable->id, $short, $card->customer_id);
                    $this->clawMove($card, $short, (int) $voucher->id, (int) $invoice->id, __('pos::gift.clawback_short', ['no' => $invoice->document_no]), $ref.':short');
                    if ((int) $card->customer_id === (int) $invoice->customer_id) {
                        $out['buyer_short'] = bcadd($out['buyer_short'], $short, 4);
                    }
                }
                $card->auditAction('cashback_taken_back', __('pos::gift.clawback_audit', ['code' => $card->code, 'taken' => $take, 'short' => $short, 'no' => $invoice->document_no]));
                $out['taken'] = bcadd($out['taken'], $take, 4);
                $out['short'] = bcadd($out['short'], $short, 4);
            }
            self::$shortByRef[$ref] = $out['buyer_short'];

            return $out;
        });
    }

    /** ⓘ এই অনুরোধে ঘটনার ক্রেতা-ঘাটতি — কাউন্টারের নগদ ফেরত থেকে কমাতে */
    public static function shortfallOf(string $ref): string
    {
        return self::$shortByRef[$ref] ?? '0';
    }

    /** ⓘ ডেবিট `$debitId` / ক্রেডিট `$creditId` — দুই সারির জাবেদা; পাওনার সারিতে ক্রেতা */
    private function journal(GiftCard $card, string $narration, int $creditId, int $debitId, string $amount, ?int $customerId): Voucher
    {
        return $this->vouchers->post($this->vouchers->create(array_filter([
            'type' => Voucher::JOURNAL,
            'trx_date' => now()->toDateString(),
            'branch_id' => $card->branch_id,
            'party_type' => $customerId !== null ? 'customer' : null,
            'party_id' => $customerId,
            'narration' => $narration,
            'origin' => Voucher::ORIGIN_COUNTER,
        ], fn ($v) => $v !== null), $this->vouchers->twoLineEntry(
            type: Voucher::JOURNAL,
            fromAccountId: $creditId,
            toAccountId: $debitId,
            amount: $amount,
        )));
    }

    private function clawMove(GiftCard $card, string $amount, int $voucherId, int $invoiceId, string $note, string $ref): void
    {
        GiftCardMove::query()->create([
            'company_id' => $card->company_id, 'gift_card_id' => $card->id, 'kind' => GiftCardMove::CLAWBACK,
            'amount' => $amount, 'balance_after' => $card->balance, 'voucher_id' => $voucherId, 'invoice_id' => $invoiceId,
            'note' => $note, 'ref' => $ref, 'created_by' => auth()->id(),
        ]);
    }

    /**
     * ⭐ কাউন্টারে কার্ডে কেনা — যাচাই কেবল পড়ে, বিলের খসড়া বসার আগে (কিছু লেখে না)।
     * ⛔ মেয়াদ শেষ, বন্ধ, ব্যালান্সের বেশি, বা স্টোর ক্রেডিট অন্য ক্রেতার — চলে না।
     */
    public function assertCanRedeem(string $code, string $amount, ?Customer $customer, ?string $pin = null): void
    {
        $card = $this->find($code);
        $this->usable($card, $this->amountFor('gift_card.amount', $amount), $customer);

        $said = $this->pinCheck($card, $pin);
        if ($said !== self::PIN_OK) {
            throw ValidationException::withMessages(['gift_card.pin' => __($said === self::PIN_LOCKED ? 'pos::gift.pin_locked' : 'pos::gift.pin_wrong')]);
        }
    }

    public const PIN_OK = 'ok';

    public const PIN_WRONG = 'wrong';

    public const PIN_LOCKED = 'locked';

    /** ⓘ কার্ডপ্রতি ভুলের সীমা — এতবার ভুলে তালা, এত সেকেন্ড */
    public const PIN_TRIES = 5;

    public const PIN_LOCK_SECONDS = 900;

    /**
     * ⭐ গোপন কোড মেলানো, কার্ডপ্রতি গোনা (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬) — ৫ বার ভুলে ১৫ মিনিট তালা,
     * কাউন্টারের খোঁজা আর বিল দুই পথেই একই গোনা; তালার সময় ঠিক কোডও চলে না। মিললে গোনা মোছে।
     * ⓘ কোড ছাড়া পুরনো কার্ড — গোনার কিছু নেই।
     */
    /**
     * ⛔ অনলাইনে কার্ডে পরিশোধের আগে গোপন কোড — আগে কেবল নম্বরেই খরচ হত, যে নম্বরটা দেখেছে (ছাপা কার্ড, ছবি) সে-ই খরচ করতে পারত
     *   (নিরাপত্তা নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬; [[AGiftCardSpentOnlineAsksItsSecretCodeTest]])। কাউন্টারের একই [[pinCheck()]]।
     */
    public function assertPin(string $code, ?string $pin): void
    {
        $said = $this->pinCheck($this->find($code), $pin);

        if ($said !== self::PIN_OK) {
            throw ValidationException::withMessages(['gift_card.pin' => __($said === self::PIN_LOCKED ? 'pos::gift.pin_locked' : 'pos::gift.pin_wrong')]);
        }
    }

    public function pinCheck(GiftCard $card, ?string $pin): string
    {
        if ((string) ($card->getAttribute('pin_hash') ?? '') === '') {
            return self::PIN_OK;
        }

        $key = 'pos.gift_pin.'.$card->id;
        if (RateLimiter::tooManyAttempts($key, self::PIN_TRIES)) {
            return self::PIN_LOCKED;
        }

        if ($this->pinMatches($card, $pin)) {
            RateLimiter::clear($key);

            return self::PIN_OK;
        }

        RateLimiter::hit($key, self::PIN_LOCK_SECONDS);

        return RateLimiter::tooManyAttempts($key, self::PIN_TRIES) ? self::PIN_LOCKED : self::PIN_WRONG;
    }

    /**
     * ⭐ নতুন কার্ডের গোপন কোড (মালিক, ১৯ ডিসেম্বর ২০২৬) — ছয় অঙ্ক, কেবল হ্যাশ রাখা; আসল কোডটা একবারই ফেরে, ক্রেতাকে দিতে।
     */
    public function issuePin(GiftCard $card): string
    {
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $card->forceFill(['pin_hash' => Hash::make($pin)])->save();

        return $pin;
    }

    /** ⓘ গোপন কোড ছাড়া পুরনো কার্ড — কেবল নম্বরেই চলে */
    public function pinMatches(GiftCard $card, ?string $pin): bool
    {
        $hash = (string) ($card->getAttribute('pin_hash') ?? '');

        return $hash === '' || Hash::check(trim((string) $pin), $hash);
    }

    /**
     * ⭐ বিল পাকা হওয়ার লেনদেনের ভেতরে — কার্ডে তালা, ব্যালান্স কমানো, নড়াচড়া, আর খাতা:
     *   ডেবিট ২১৫১ দায় / ক্রেডিট ক্রেতার পাওনা (বিলের একটা অংশ শোধ; বদলের টাকার একই পথ)।
     */
    public function redeem(string $code, string $amount, Customer $customer, SalesInvoice $invoice): GiftCard
    {
        $amount = $this->amountFor('gift_card.amount', $amount);
        $card = GiftCard::query()->whereKey($this->find($code)->id)->lockForUpdate()->firstOrFail();
        $this->usable($card, $amount, $customer);

        $voucher = $this->vouchers->post($this->vouchers->create([
            'type' => Voucher::JOURNAL,
            'trx_date' => $invoice->trx_date?->toDateString() ?? now()->toDateString(),
            'branch_id' => $invoice->branch_id,
            'party_type' => 'customer',
            'party_id' => $customer->id,
            'narration' => __('pos::gift.narration_redeem', ['code' => $card->code, 'bill' => $invoice->document_no]),
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $this->vouchers->twoLineEntry(
            type: Voucher::JOURNAL,
            fromAccountId: (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
            toAccountId: (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id,
            amount: $amount,
        )));

        $card->balance = bcsub((string) $card->balance, $amount, 4);
        if (bccomp((string) $card->balance, '0', 4) === 0) {
            $card->status = GiftCard::USED;
        }
        $card->save();

        $this->move($card, GiftCardMove::REDEEM, $amount, (int) $voucher->id, (int) $invoice->id, null);
        $card->auditAction('gift_card_spent', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

        return $card;
    }

    /**
     * ⭐ অনলাইন অর্ডারে কার্ডে পরিশোধ (Digital Commerce D5ঘ, 23 Dec 2026) — বিল তখনো হয়নি, তাই টাকা ক্রেতার অগ্রিমে বসে:
     *   ডেবিট ২১৫১ দায় / ক্রেডিট ক্রেতার পাওনা — কাউন্টারের [[redeem()]]-এর একই খাতা, বিলের বদলে অর্ডারের নম্বর।
     * ⛔ একই নিয়ম: মেয়াদ, অবস্থা, ব্যালান্স, স্টোর ক্রেডিট কেবল নিজের। ডাকতে হবে লেনদেনের ভেতরে।
     */
    public function redeemForOrder(string $code, string $amount, Customer $customer, int $branchId, string $orderNo, string $ref): GiftCardMove
    {
        $amount = $this->amountFor('gift_card.amount', $amount);
        $card = GiftCard::query()->whereKey($this->find($code)->id)->lockForUpdate()->firstOrFail();
        $this->usable($card, $amount, $customer);

        $voucher = $this->vouchers->post($this->vouchers->create([
            'type' => Voucher::JOURNAL,
            'trx_date' => now()->toDateString(),
            'branch_id' => $branchId,
            'party_type' => 'customer',
            'party_id' => $customer->id,
            'narration' => __('pos::gift.narration_redeem', ['code' => $card->code, 'bill' => $orderNo]),
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $this->vouchers->twoLineEntry(
            type: Voucher::JOURNAL,
            fromAccountId: (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
            toAccountId: (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id,
            amount: $amount,
        )));

        $card->balance = bcsub((string) $card->balance, $amount, 4);
        if (bccomp((string) $card->balance, '0', 4) === 0) {
            $card->status = GiftCard::USED;
        }
        $card->save();

        $move = GiftCardMove::query()->create([
            'company_id' => $card->company_id, 'gift_card_id' => $card->id, 'kind' => GiftCardMove::REDEEM,
            'amount' => $amount, 'balance_after' => $card->balance, 'voucher_id' => $voucher->id, 'invoice_id' => null,
            'note' => $orderNo, 'ref' => $ref, 'created_by' => auth()->id(),
        ]);
        $card->auditAction('gift_card_spent', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

        return $move;
    }

    /**
     * ⭐ অনলাইন অর্ডারে খরচ হওয়া টাকা কার্ডে ফেরত — উল্টো খাতা: ডেবিট ক্রেতার পাওনা / ক্রেডিট ২১৫১ দায়।
     * ⛔ একবারই (একই ref-এ দ্বিতীয় ফেরত নয়); ⛔ ক্রেতার অগ্রিম তখনো ততটা থাকতে হবে — বিলে খরচ হয়ে গেলে নয় ([[credit()]]-এর একই নিয়ম)।
     * ⓘ মেয়াদ পেরোনো কার্ডেও ফেরত বসে — ক্রেতার টাকা; খরচ করা যাবে কিনা কার্ডের নিজের মেয়াদে।
     */
    public function restoreForOrder(GiftCardMove $spent, Customer $customer, int $branchId, string $ref): GiftCardMove
    {
        return DB::transaction(function () use ($spent, $customer, $branchId, $ref): GiftCardMove {
            $card = GiftCard::query()->whereKey($spent->gift_card_id)->lockForUpdate()->firstOrFail();

            if ($spent->kind !== GiftCardMove::REDEEM || GiftCardMove::query()->where('gift_card_id', $card->id)->where('ref', $ref)->exists()) {
                throw ValidationException::withMessages(['gift_card.code' => __('pos::gift.already_restored')]);
            }

            $amount = (string) $spent->amount;
            $owed = bcsub('0', Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail()->outstanding(), 4);
            if (bccomp($amount, $owed, 4) > 0) {
                throw ValidationException::withMessages(['gift_card.code' => __('pos::gift.restore_over', ['have' => bccomp($owed, '0', 4) > 0 ? $owed : '0'])]);
            }

            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::JOURNAL,
                'trx_date' => now()->toDateString(),
                'branch_id' => $branchId,
                'party_type' => 'customer',
                'party_id' => $customer->id,
                'narration' => __('pos::gift.narration_restore', ['code' => $card->code, 'ref' => (string) $spent->note]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::JOURNAL,
                fromAccountId: (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id,
                toAccountId: (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
                amount: $amount,
            )));

            $card->balance = bcadd((string) $card->balance, $amount, 4);
            $card->status = GiftCard::ACTIVE;
            $card->save();

            $move = GiftCardMove::query()->create([
                'company_id' => $card->company_id, 'gift_card_id' => $card->id, 'kind' => GiftCardMove::RESTORE,
                'amount' => $amount, 'balance_after' => $card->balance, 'voucher_id' => $voucher->id, 'invoice_id' => null,
                'note' => $spent->note, 'ref' => $ref, 'created_by' => auth()->id(),
            ]);
            $card->auditAction('gift_card_restored', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $move;
        });
    }

    // ═══════════════════ ⭐ গিফট কার্ডের পুরো জীবন (CO/মালিক, ২০ ডিসেম্বর ২০২৬; Shopify POS / Square / Lightspeed) ═══════════════════

    /** ⓘ সইয়ের ছকে কাজের নাম — Pos মডিউলের `approvals`-এ ঘোষিত */
    public const MODULE = 'pos';

    public const FREE_ACTION = 'gift_card_free';

    /** ⓘ একসাথে কতগুলো কার্ড বানানো যায় (কর্পোরেট অর্ডার) */
    public const BULK_MAX = 500;

    /**
     * ⭐ কার্ডের মানুষজন আর ধরন — কে কিনলেন, কে পাবেন, বার্তা, ছাপা না ই-গিফট। ⓘ কেবল লেখা; খাতা বা ব্যালান্সে হাত দেয় না।
     *
     * @param  array<string, mixed>  $who
     */
    public function describe(GiftCard $card, array $who, string $origin): GiftCard
    {
        $keep = ['buyer_name', 'buyer_mobile', 'buyer_email', 'recipient_name', 'recipient_mobile', 'recipient_email', 'message', 'delivery'];
        $data = ['origin' => $origin];
        foreach ($keep as $key) {
            $value = trim((string) ($who[$key] ?? ''));
            $data[$key] = $value === '' ? null : $value;
        }
        if ($data['delivery'] !== null && ! in_array($data['delivery'], GiftCard::DELIVERIES, true)) {
            $data['delivery'] = null;
        }
        $card->forceFill($data)->save();

        return $card;
    }

    /**
     * ⭐ একসাথে অনেক কার্ড (কর্পোরেট) — একই মূল্য, একই মেয়াদ, একটাই রসিদ ভাউচার; প্রতিটা কার্ডে নিজের নম্বর, গোপন কোড আর নড়াচড়া।
     *   খাতা: ডেবিট টাকার খাত (মোট) / ক্রেডিট ২১৫১ দায় (মোট)। ⓘ গোপন কোডগুলো একবারই ফেরে — পর্দায় দেখিয়ে ছাপার জন্য।
     *
     * @param  array<string, mixed>  $who
     * @return array{batch: string, cards: list<array{code: string, pin: string}>}
     */
    public function bulk(int $count, string $amount, int $moneyAccountId, ?string $expiresOn, array $who, ?string $reference = null): array
    {
        if ($count < 2 || $count > self::BULK_MAX) {
            throw ValidationException::withMessages(['count' => __('pos::gift.bulk_count', ['max' => self::BULK_MAX])]);
        }
        $amount = $this->amount($amount);
        $total = bcmul($amount, (string) $count, 4);
        $liability = StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY);

        return DB::transaction(function () use ($count, $amount, $total, $moneyAccountId, $expiresOn, $who, $liability, $reference): array {
            $batch = 'GB-'.now()->format('ymd').'-'.strtoupper(Str::random(5));
            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::RECEIPT,
                'trx_date' => now()->toDateString(),
                'branch_id' => CompanyContext::branchId(),
                'instrument' => $this->instrumentFor($moneyAccountId),
                // ⓘ a bank/MFS account needs its transaction number (VoucherService's bank reference rule); cash leaves it empty
                'instrument_no' => filled($reference) ? trim((string) $reference) : null,
                'narration' => __('pos::gift.narration_bulk', ['batch' => $batch, 'count' => $count]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::RECEIPT,
                fromAccountId: (int) $liability->id,
                toAccountId: $moneyAccountId,
                amount: $total,
            )));

            $out = [];
            for ($i = 0; $i < $count; $i++) {
                $card = $this->open(GiftCard::GIFT, $amount, null, $expiresOn, $batch);
                $this->describe($card, $who, GiftCard::BULK);
                $card->forceFill(['batch_no' => $batch])->save();
                $this->move($card, GiftCardMove::ISSUE, $amount, (int) $voucher->id, null, $batch);
                $out[] = ['code' => (string) $card->code, 'pin' => $this->issuePin($card)];
                $card->auditAction('gift_card_sold', __('pos::gift.bulk_audit', ['code' => $card->code, 'amount' => $amount, 'batch' => $batch]));
            }

            return ['batch' => $batch, 'cards' => $out];
        });
    }

    /**
     * ⭐ বিনামূল্যের কার্ড — প্রচার বা ক্ষতিপূরণ: কারণ লাগবে, সই লাগবে।
     *   সইয়ের ছক চালু থাকলে কার্ড "সইয়ের অপেক্ষা"-য় (ব্যালান্স ০, খাতায় কিছু নয়); শেষ সইয়ে চালু: ডেবিট ৫৩০০ ছাড়ের খরচ / ক্রেডিট ২১৫১।
     *   ছক বন্ধ থাকলে কেবল মালিক (সুপার অ্যাডমিন) সরাসরি দিতে পারেন ([[MemberTiers::requestChange()]]-এর একই নিয়ম)।
     *
     * @param  array<string, mixed>  $who
     */
    public function giveFree(string $amount, string $reason, ?string $expiresOn, array $who, User $by): GiftCard
    {
        $amount = $this->amount($amount);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('pos::gift.reason_needed')]);
        }
        $approvals = app(ApprovalEngine::class);
        $flowOn = $approvals->requires(self::MODULE, self::FREE_ACTION, $amount, class_basename(GiftCard::class));
        if (! $flowOn && ! CustomerService::isSuperAdmin($by)) {
            throw ValidationException::withMessages(['reason' => __('pos::gift.free_needs_flow')]);
        }

        return DB::transaction(function () use ($amount, $reason, $expiresOn, $who, $by, $flowOn, $approvals): GiftCard {
            $card = $this->open(GiftCard::GIFT, $amount, null, $expiresOn, null);
            $card->forceFill(['status' => GiftCard::PENDING, 'balance' => 0, 'reason' => mb_substr($reason, 0, 300)])->save();
            $this->describe($card, $who, GiftCard::FREE);

            if (! $flowOn) {
                return $this->activateFree($card);
            }

            $approval = $approvals->request(
                document: $card,
                module: self::MODULE,
                action: self::FREE_ACTION,
                amount: $amount,
                reason: __('pos::gift.free_word', ['code' => $card->code, 'amount' => Money::format($amount, 2), 'reason' => $reason]),
                userId: $by->id,
            );
            if ($approval === null) {
                throw ValidationException::withMessages(['reason' => __('pos::gift.free_needs_flow')]);
            }
            $card->forceFill(['approval_id' => $approval->id])->save();

            return $card->fresh() ?? $card;
        });
    }

    /** ⭐ শেষ সই পড়লে কার্ড চালু, "না" হলে বাতিল ([[\App\Modules\Pos\Listeners\ApplyTheSignedFreeGiftCard]]) */
    public function applySignedFree(Approval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $card = GiftCard::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)->lockForUpdate()->first();
            if ($card === null || $card->status !== GiftCard::PENDING) {
                return;
            }
            if ($approval->status === Approval::REJECTED) {
                $card->forceFill(['status' => GiftCard::VOID, 'closed_at' => now()])->save();
                $card->auditAction('gift_card_free_refused', __('pos::gift.audit', ['code' => $card->code, 'amount' => (string) $card->amount]));

                return;
            }
            if ($approval->status === Approval::APPROVED) {
                CompanyContext::forCompany((int) $card->company_id, fn () => $this->activateFree($card));
            }
        });
    }

    private function activateFree(GiftCard $card): GiftCard
    {
        $amount = (string) $card->amount;
        $voucher = $this->journal($card, __('pos::gift.narration_free', ['code' => $card->code, 'reason' => (string) $card->reason]),
            (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id,
            (int) StandardChart::accountFor(StandardChart::DISCOUNT_GIVEN)->id, $amount, null);
        $card->forceFill(['status' => GiftCard::ACTIVE, 'balance' => $amount])->save();
        $this->move($card, GiftCardMove::ISSUE, $amount, (int) $voucher->id, null, (string) $card->reason);
        $card->auditAction('gift_card_free_given', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

        return $card;
    }

    /**
     * ⭐ কার্ডে আবার টাকা ভরা — কেবল গিফট কার্ড, চালু বা শূন্য, মেয়াদের ভেতরে।
     *   খাতা: ডেবিট টাকার খাত / ক্রেডিট ২১৫১ ([[sell()]]-এর একই পথ)।
     */
    public function reload(GiftCard $card, string $amount, int $moneyAccountId, ?string $reference = null): GiftCard
    {
        $amount = $this->amount($amount);

        return DB::transaction(function () use ($card, $amount, $moneyAccountId, $reference): GiftCard {
            $card = GiftCard::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
            if ($card->kind !== GiftCard::GIFT || ! in_array($card->status, [GiftCard::ACTIVE, GiftCard::USED], true) || $card->isExpired()) {
                throw ValidationException::withMessages(['amount' => __('pos::gift.cant_reload')]);
            }
            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::RECEIPT,
                'trx_date' => now()->toDateString(),
                'branch_id' => $card->branch_id,
                'instrument' => $this->instrumentFor($moneyAccountId),
                // ⓘ a bank/MFS account needs its transaction number (VoucherService's bank reference rule); cash leaves it empty
                'instrument_no' => filled($reference) ? trim((string) $reference) : null,
                'narration' => __('pos::gift.narration_reload', ['code' => $card->code]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::RECEIPT,
                fromAccountId: (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id,
                toAccountId: $moneyAccountId,
                amount: $amount,
            )));
            $card->balance = bcadd((string) $card->balance, $amount, 4);
            $card->status = GiftCard::ACTIVE;
            $card->save();
            $this->move($card, GiftCardMove::RELOAD, $amount, (int) $voucher->id, null, null);
            $card->auditAction('gift_card_reloaded', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $card;
        });
    }

    /** ⭐ আটকানো (হারানো/চুরি) — কারণসহ; ব্যালান্স থাকে, খরচ চলে না */
    public function block(GiftCard $card, string $reason): GiftCard
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('pos::gift.reason_needed')]);
        }

        return DB::transaction(function () use ($card, $reason): GiftCard {
            $card = GiftCard::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
            if (! in_array($card->status, [GiftCard::ACTIVE, GiftCard::USED], true)) {
                throw ValidationException::withMessages(['reason' => __('pos::gift.cant_block')]);
            }
            $card->forceFill(['status' => GiftCard::BLOCKED, 'blocked_at' => now()])->save();
            $card->auditAction('gift_card_blocked', __('pos::gift.blocked_audit', ['code' => $card->code, 'reason' => $reason]));

            return $card;
        });
    }

    public function unblock(GiftCard $card): GiftCard
    {
        return DB::transaction(function () use ($card): GiftCard {
            $card = GiftCard::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
            if ($card->status !== GiftCard::BLOCKED) {
                throw ValidationException::withMessages(['reason' => __('pos::gift.not_blocked')]);
            }
            $card->forceFill(['status' => bccomp((string) $card->balance, '0', 4) > 0 ? GiftCard::ACTIVE : GiftCard::USED, 'blocked_at' => null])->save();
            $card->auditAction('gift_card_unblocked', __('pos::gift.audit', ['code' => $card->code, 'amount' => (string) $card->balance]));

            return $card;
        });
    }

    /**
     * ⭐ কার্ড বন্ধ — বাকি টাকা ফেরত: গিফট কার্ডে টাকার খাত থেকে (ডেবিট ২১৫১ / ক্রেডিট নগদ/ব্যাংক), স্টোর ক্রেডিটে ক্রেতার
     *   অগ্রিমে (ডেবিট ২১৫১ / ক্রেডিট ক্রেতার পাওনা)। ⛔ বন্ধ কার্ড আর খোলে না।
     */
    public function close(GiftCard $card, ?int $moneyAccountId, string $reason, ?string $reference = null): GiftCard
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('pos::gift.reason_needed')]);
        }

        return DB::transaction(function () use ($card, $moneyAccountId, $reason, $reference): GiftCard {
            $card = GiftCard::query()->whereKey($card->id)->lockForUpdate()->firstOrFail();
            if (in_array($card->status, [GiftCard::CLOSED, GiftCard::VOID, GiftCard::PENDING], true)) {
                throw ValidationException::withMessages(['reason' => __('pos::gift.cant_close')]);
            }
            $left = (string) $card->balance;
            if (bccomp($left, '0', 4) > 0) {
                $liability = (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id;
                if ($card->kind === GiftCard::CREDIT) {
                    $voucher = $this->journal($card, __('pos::gift.narration_close', ['code' => $card->code]), (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id, $liability, $left, $card->customer_id);
                } else {
                    if ($moneyAccountId === null) {
                        throw ValidationException::withMessages(['money_account_id' => __('pos::gift.refund_from')]);
                    }
                    $voucher = $this->vouchers->post($this->vouchers->create([
                        'type' => Voucher::PAYMENT,
                        'trx_date' => now()->toDateString(),
                        'branch_id' => $card->branch_id,
                        'instrument' => $this->instrumentFor($moneyAccountId),
                        'instrument_no' => filled($reference) ? trim((string) $reference) : null,
                        'narration' => __('pos::gift.narration_close', ['code' => $card->code]),
                        'origin' => Voucher::ORIGIN_COUNTER,
                    ], $this->vouchers->twoLineEntry(
                        type: Voucher::PAYMENT,
                        fromAccountId: $moneyAccountId,
                        toAccountId: $liability,
                        amount: $left,
                    )));
                }
                $card->balance = '0';
                $card->save();
                $this->move($card, GiftCardMove::REFUND, $left, (int) $voucher->id, null, mb_substr($reason, 0, 300));
            }
            $card->forceFill(['status' => GiftCard::CLOSED, 'closed_at' => now()])->save();
            $card->auditAction('gift_card_closed', __('pos::gift.closed_audit', ['code' => $card->code, 'amount' => $left, 'reason' => $reason]));

            return $card;
        });
    }

    /**
     * ⭐ এক কার্ডের টাকা আরেক কার্ডে (হারানো কার্ডের বদলে নতুন, বা কয়েকটা এক করা) — একই ধরন; স্টোর ক্রেডিট কেবল একই ক্রেতার।
     * ⓘ দায় একই খাতে থাকে, তাই ভাউচার নেই — দুই কার্ডে দুই নড়াচড়া, একই `ref`-এ বাঁধা।
     */
    public function transfer(GiftCard $from, string $toCode, ?string $amount): GiftCard
    {
        return DB::transaction(function () use ($from, $toCode, $amount): GiftCard {
            $target = $this->find($toCode);
            if ((int) $target->id === (int) $from->id) {
                throw ValidationException::withMessages(['to_code' => __('pos::gift.same_card')]);
            }
            $ids = [(int) $from->id, (int) $target->id];
            sort($ids);
            $locked = GiftCard::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $src = $locked[(int) $from->id];
            $dst = $locked[(int) $target->id];

            $move = $amount === null || trim($amount) === '' ? (string) $src->balance : $this->amountFor('amount', $amount);
            if ($src->status !== GiftCard::ACTIVE || bccomp($move, '0', 4) <= 0 || bccomp($move, (string) $src->balance, 4) > 0) {
                throw ValidationException::withMessages(['amount' => __('pos::gift.cant_move')]);
            }
            if (! in_array($dst->status, [GiftCard::ACTIVE, GiftCard::USED], true) || $dst->isExpired() || $dst->kind !== $src->kind
                || ($src->kind === GiftCard::CREDIT && (int) $src->customer_id !== (int) $dst->customer_id)) {
                throw ValidationException::withMessages(['to_code' => __('pos::gift.cant_move_to')]);
            }

            $ref = 'mv:'.$src->id.':'.$dst->id.':'.now()->format('YmdHisv');
            $src->balance = bcsub((string) $src->balance, $move, 4);
            $src->status = bccomp((string) $src->balance, '0', 4) === 0 ? GiftCard::USED : GiftCard::ACTIVE;
            $src->save();
            $dst->balance = bcadd((string) $dst->balance, $move, 4);
            $dst->status = GiftCard::ACTIVE;
            $dst->save();
            $this->refMove($src, GiftCardMove::MOVE_OUT, $move, $dst->code, $ref);
            $this->refMove($dst, GiftCardMove::MOVE_IN, $move, $src->code, $ref);
            $src->auditAction('gift_card_moved', __('pos::gift.moved_audit', ['from' => $src->code, 'to' => $dst->code, 'amount' => $move]));

            return $dst;
        });
    }

    /**
     * ⭐ মেয়াদ শেষের না-খরচ টাকা আয়ে (breakage, IFRS 15 B44–B47) — মেয়াদ পেরোনো গিফট কার্ডের বাকি: ডেবিট ২১৫১ / ক্রেডিট ৪৩০০ অন্যান্য আয়।
     * ⓘ কেবল গিফট কার্ড; স্টোর ক্রেডিট ক্রেতার নিজের জমা থেকে, ওটা আয়ে যায় না। প্রতি কার্ডে এক ভাউচার, কার্ড বন্ধ।
     * ⛔ একবারই — বন্ধ কার্ড আর ধরা হয় না।
     *
     * @return array{count: int, amount: string}
     */
    public function breakage(): array
    {
        $out = ['count' => 0, 'amount' => '0'];
        $ids = GiftCard::query()->where('kind', GiftCard::GIFT)->whereIn('status', [GiftCard::ACTIVE, GiftCard::BLOCKED])
            ->where('balance', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<', today()->toDateString())->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$out): void {
                $card = GiftCard::query()->whereKey($id)->lockForUpdate()->first();
                if ($card === null || ! in_array($card->status, [GiftCard::ACTIVE, GiftCard::BLOCKED], true) || ! $card->isExpired()) {
                    return;
                }
                $left = (string) $card->balance;
                if (bccomp($left, '0', 4) <= 0) {
                    return;
                }
                $voucher = $this->journal($card, __('pos::gift.narration_breakage', ['code' => $card->code]),
                    (int) StandardChart::accountFor(StandardChart::OTHER_INCOME)->id,
                    (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id, $left, null);
                $card->forceFill(['balance' => 0, 'status' => GiftCard::CLOSED, 'closed_at' => now()])->save();
                $this->move($card, GiftCardMove::BREAKAGE, $left, (int) $voucher->id, null, null);
                $card->auditAction('gift_card_breakage', __('pos::gift.audit', ['code' => $card->code, 'amount' => $left]));
                $out['count']++;
                $out['amount'] = bcadd($out['amount'], $left, 4);
            });
        }

        return $out;
    }

    /**
     * ⭐ কার্ডের খবর আবার পাঠানো — SMS (কাউন্টারের ফোনের সারিতে) বা মেইল। ⓘ মানুষ বোতাম চাপলেই; নিজে নিজে কিছু যায় না।
     * ⛔ গোপন কোড পাঠানো হয় না (কেবল হ্যাশ রাখা) — হারালে "কোড বদলান"।
     */
    public function resend(GiftCard $card, string $channel): void
    {
        $text = __('pos::gift.resend_text', [
            'code' => $card->code,
            'balance' => Money::format((string) $card->balance, 2),
            'expiry' => $card->expires_on?->format('d-m-Y') ?? __('pos::gift.no_expiry'),
        ]).((string) $card->message !== '' ? ' — '.$card->message : '');

        if ($channel === 'sms') {
            $phone = trim((string) ($card->recipient_mobile ?: ($card->buyer_mobile ?: $card->customer?->phone)));
            if ($phone === '') {
                throw ValidationException::withMessages(['channel' => __('pos::gift.no_mobile')]);
            }
            app(SmsOutboxService::class)->queue($phone, $text, 'pos_gift_card', (int) $card->id);
        } else {
            $mail = trim((string) ($card->recipient_email ?: ($card->buyer_email ?: $card->customer?->email)));
            if ($mail === '' || filter_var($mail, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages(['channel' => __('pos::gift.no_email')]);
            }
            Notification::route('mail', $mail)->notify(new GiftCardMail((string) $card->code, $text));
        }
        $card->auditAction('gift_card_resent', __('pos::gift.resent_audit', ['code' => $card->code, 'channel' => $channel]));
    }

    private function refMove(GiftCard $card, string $kind, string $amount, string $note, string $ref): void
    {
        GiftCardMove::query()->create([
            'company_id' => $card->company_id, 'gift_card_id' => $card->id, 'kind' => $kind,
            'amount' => $amount, 'balance_after' => $card->balance, 'voucher_id' => null, 'invoice_id' => null,
            'note' => $note, 'ref' => $ref, 'created_by' => auth()->id(),
        ]);
    }

    private function find(string $code): GiftCard
    {
        $card = GiftCard::query()->where('code', trim($code))->first();
        if ($card === null) {
            throw ValidationException::withMessages(['gift_card.code' => __('pos::gift.not_found')]);
        }

        return $card;
    }

    private function usable(GiftCard $card, string $amount, ?Customer $customer): void
    {
        $fail = fn (string $key, array $r = []) => throw ValidationException::withMessages(['gift_card.code' => __('pos::gift.'.$key, $r)]);

        if ($card->status !== GiftCard::ACTIVE) {
            $fail('spent');
        }
        if ($card->isExpired()) {
            $fail('expired_cant');
        }
        if ($card->kind === GiftCard::CREDIT && (int) $card->customer_id !== (int) $customer?->id) {
            $fail('not_theirs');
        }
        if (bccomp($amount, (string) $card->balance, 4) > 0) {
            $fail('over_balance', ['balance' => Money::format((string) $card->balance, 2)]);
        }
    }

    private function amountFor(string $field, string $amount): string
    {
        $amount = trim($amount);
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) !== 1 || bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages([$field => __('pos::gift.amount_bad')]);
        }

        return bcadd($amount, '0', 4);
    }

    private function open(string $kind, string $amount, ?Customer $customer, ?string $expiresOn, ?string $note): GiftCard
    {
        return GiftCard::query()->create([
            'company_id' => CompanyContext::id(),
            'branch_id' => CompanyContext::branchId(),
            'kind' => $kind,
            'code' => $this->newCode(),
            'customer_id' => $customer?->id,
            'amount' => $amount,
            'balance' => $amount,
            'status' => GiftCard::ACTIVE,
            'expires_on' => $expiresOn,
            'note' => $note,
            'created_by' => auth()->id(),
        ]);
    }

    private function move(GiftCard $card, string $kind, string $amount, ?int $voucherId, ?int $invoiceId, ?string $note): void
    {
        GiftCardMove::query()->create([
            'company_id' => $card->company_id,
            'gift_card_id' => $card->id,
            'kind' => $kind,
            'amount' => $amount,
            'balance_after' => $card->balance,
            'voucher_id' => $voucherId,
            'invoice_id' => $invoiceId,
            'note' => $note,
            'created_by' => auth()->id(),
        ]);
    }

    /** ১৬ অঙ্কের নম্বর, চার চার করে — অনুমান করা যায় না, কোম্পানিতে একটাই */
    private function newCode(): string
    {
        do {
            $code = implode('-', array_map(fn () => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT), range(1, 4)));
        } while (GiftCard::query()->where('code', $code)->exists());

        return $code;
    }

    private function amount(string $amount): string
    {
        $amount = trim($amount);
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) !== 1 || bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages(['amount' => __('pos::gift.amount_bad')]);
        }

        return bcadd($amount, '0', 4);
    }

    /**
     * ⛔ মাধ্যম টাকার খাত থেকে — ফর্ম নগদ, ব্যাংক আর বিকাশ/নগদ সব খাত দেয় ([[GiftCardController::moneyAccounts()]]), অথচ আগে সবসময়
     *    "নগদ" লেখা হত, তাই ব্যাংক বা MFS-এ কার্ড বেচা/রিলোড/ফেরত ভাউচারের পাহারায় আটকাত ("নগদ বাছা হয়েছে, অথচ টাকা যাচ্ছে …";
     *    rt22b, AGiftCardPaysAnOnlineOrderThroughTheCounterBooksTest)। ⓘ নিয়ম [[FarePayment::instrumentOf()]]-এর মতো।
     */
    private function instrumentFor(int $moneyAccountId): string
    {
        $account = Account::query()->findOrFail($moneyAccountId);

        return $account->isCash() ? 'cash' : ($account->isMfs() ? 'mfs' : 'transfer');
    }
}
