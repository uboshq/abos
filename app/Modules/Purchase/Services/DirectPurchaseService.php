<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Cheque;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\ChequeService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherApproval;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ReadsPackedQuantities;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseBillGiftLine;
use App\Modules\Supplier\Services\LabourCost;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * সরাসরি ক্রয় চালান — গাড়ি আসে, মাল নামে, কাগজ হাতে।
 *
 * ── কেন আলাদা একটা সার্ভিস, শুধু বিলের পর্দা নয় ─────────────────────
 * বিলের পর্দা দিয়েই সরাসরি কেনা যেত — যে লাইনের সাথে GRN জোড়া নেই তার
 * মাল বিল নিশ্চিত করলেই গুদামে ঢোকে। কিন্তু ডিপোর মানুষটা এক ঘটনায়
 * তিনটা কাজ করেন: মাল বুঝে নেওয়া, দাম ঠিক করা, আর অনেক সময় হাতে হাতে
 * টাকা দেওয়া। তিন পর্দায় ভাগ করলে প্রতিবার তিনবার একই সরবরাহকারী আর
 * একই তারিখ লিখতে হত, আর মাঝপথে একটা ধাপ বাদ পড়লে খাতা আধা থেকে যেত।
 *
 * এখানে তিনটাই এক লেনদেনে: হয় পুরোটা বসে, নয় কিছুই বসে না।
 *
 * ── বিক্রয়মূল্যটা এখানেই কেন ────────────────────────────────────────
 * মাল ঢোকার মুহূর্তেই মানুষটা জানেন কত দামে বেচবেন — ক্রয়দর তখন চোখের
 * সামনে। পরে আলাদা পর্দায় গিয়ে বসাতে হলে বেশিরভাগ পণ্যের দাম কখনোই
 * বসানো হত না, আর বিক্রয়ের পর্দা প্রতিবার পুরনো দাম দেখাত।
 */
final class DirectPurchaseService
{
    /*
     * প্যাক থেকে মূল এককে নামানোর নিয়মটা এখান থেকে আসে।
     *
     * ⚠️ নিজে লিখতে গিয়ে থেমেছি — ট্রেইটটা আগে থেকেই আছে, আর
     * ক্রয়ের বাকি চারটা সার্ভিসও ওটাই ব্যবহার করে। দ্বিতীয় একটা
     * কপি মানে একদিন বিলের লাইনে বাক্স ২০০ পিস আর উপহারে ২ পিস।
     */
    use ReadsPackedQuantities;

    public function __construct(
        private readonly PurchaseBillService $bills,
        private readonly StockService $stock,
        private readonly VoucherService $vouchers,
        private readonly VoucherApproval $voucherApproval,
        private readonly ChequeService $cheques,
        private readonly CashTillService $tills,
    ) {}

    /**
     * ⛔ দর ০ বা বিক্রয়দর ছাড়া কোনো সারি নয় — মালিক, ৩ অক্টোবর ২০২৬: *"0 price e add hobe na"*।
     *
     * ⓘ পর্দা আগেই থামায় ([[direct-purchase.js]]-এর `addToCart()`/`guard()`); এটা সেই দেয়াল যা পর্দা এড়িয়ে
     * পাঠালেও থাকে। ⓘ উপহারের সারি (`$gifts`) আলাদা পথে আসে — ওগুলো দর ০-ই, আগের মতো।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function assertPriced(array $lines): void
    {
        $errors = [];

        // ⚠️ খালি ঘর '' — bccomp('') PHP 8-এ ব্যতিক্রম ছোঁড়ে, তাই আগে সংখ্যা কি না
        $positive = fn (mixed $v): bool => is_numeric($v = trim((string) $v)) && bccomp($v, '0', 4) > 0;

        foreach ($lines as $i => $line) {
            if (! $positive($line['rate'] ?? '')) {
                $errors["lines.{$i}.rate"] = __('purchase::message.need_rate');
            }

            if (! $positive($line['sales_price'] ?? '')) {
                $errors["lines.{$i}.sales_price"] = __('purchase::message.need_sales_price');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * একটা সরাসরি ক্রয় — বিল, মাল, দাম, আর চাইলে পরিশোধ।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $gifts  মিল যা সাথে দিয়ে দিল
     * @return array{bill: PurchaseBill, payments: list<Voucher>}
     */
    public function complete(array $data, array $lines, array $gifts = []): array
    {
        $lines = array_values(array_filter(
            $lines,
            fn (array $line) => filled($line['product_id'] ?? null) && is_numeric($line['qty'] ?? null) && bccomp((string) $line['qty'], '0', 4) > 0,
        ));

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.no_lines')]);
        }

        $this->assertPriced($lines);

        $lines = $this->spreadBillDiscount($lines, $data);

        /*
         * ── ⛔ তিনটা ধাপ, একটা নয় — ১৮ সেপ্টেম্বর ২০২৬ ──────────────────
         * মালিকের অভিযোগ: *"বিল create করার পর খুঁজে পাওয়া যায় না কেন?"*
         * পর্দা বলত *"This has gone for approval"*, অথচ তালিকায় কিছু নেই,
         * অনুমোদনের ইনবক্সেও কিছু নেই।
         *
         * ⓘ [[PurchaseBillService::confirm()]]-এ `assertClear()` ইচ্ছে
         * করেই লেনদেনের **বাইরে** — সেখানকার মন্তব্যেই লেখা *"অপেক্ষা
         * করা মানে কিছুই না বসা, আধা-বসা নয়"*। ⭐ ওটা ঠিক ছিল।
         *
         * ⚠️ কিন্তু আগে এই পুরো মেথডটা একটাই `DB::transaction`-এ মোড়া
         * ছিল, আর তাতে ভেতরের সাবধানতাটা অর্থহীন হয়ে যেত: ব্যতিক্রম
         * ছোঁড়ার সাথে সাথে বাইরের লেনদেন রোলব্যাক করত, আর **ইঞ্জিন
         * এইমাত্র যে অনুমোদনের অনুরোধটা লিখেছিল সেটাও মুছে যেত**।
         *
         * ⛔ ফল: কাগজ নেই, অনুরোধ নেই, কেবল একটা বাক্য যা মিথ্যা বলে —
         * আর প্রতিবার চেষ্টায় হুবহু একই, বেরোনোর পথ ছাড়া।
         *
         * ── ⓘ এখন সীমানা তিনটা, আর প্রতিটার নিজের কারণ ──────────────
         *   ১. কাগজ ও তার সারি — নিজের লেনদেনে। আটকালে **খসড়া হয়ে
         *      থেকে যায়**, তাই খুঁজে পাওয়া যায় আর সই হলে নিশ্চিত করা যায়।
         *   ২. সই — কোনো লেনদেনে নয়। `confirm()` নিজের ভেতরে মজুদ আর
         *      খতিয়ান একসাথেই বসায়, তাই ওখানে আণবিকতা অক্ষত।
         *   ৩. মাল নড়া ও টাকা — নিজের লেনদেনে।
         *
         * ⚠️ যা হারাল: আগে ধাপ ৩ ভাঙলে বিলটাও উবে যেত। ⓘ এখন বিলটা
         * নিশ্চিত থেকে যায় আর উপহার বা টাকা বসে না। ⛔ কিন্তু বিনিময়ে
         * যা পাওয়া গেল সেটা বড়: **কাগজ আর কখনো নিঃশব্দে হারায় না**, আর
         * অর্ধেক-বসা অবস্থা পর্দায় দেখা যায় — উবে যাওয়াটা যেত না।
         */
        /*
         * ⭐ একটা লেনদেন — ২৭ সেপ্টেম্বর ২০২৬, লাইভ QA (hp2, TCL), PBL-0002।
         *
         * ⛔ উপরের তিন-সীমানার নকশা সইয়ে আটকানো খসড়াটা বাঁচিয়েছিল, কিন্তু
         * দাম ছিল: **অন্য যেকোনো** ভুলেও আগের ধাপ থেকে যেত — অনাথ খসড়া বিল,
         * বা পরিশোধের ধাপে ভুলে নিশ্চিত বিল, গুদামে মাল, খাতায় দেনা, অথচ
         * পর্দায় "হয়নি"। আবার জমা দিলে দ্বিগুণ।
         *
         * ⓘ এখন সব একসাথে, আর কেবল "সইয়ের অপেক্ষা" ভিতরে ধরা হয়: তখন
         * লেনদেন কমিট হয়, তাই খসড়া **আর** ইঞ্জিনের লেখা অনুমোদনের অনুরোধ
         * দুইটাই থাকে; তারপর ব্যতিক্রমটা বাইরে আবার ছোঁড়া হয়। ⛔ বাকি সব
         * ভুলে পুরো লেনদেন ফেরে — কিছুই থাকে না।
         *
         * পাহারা: AFailedDirectPurchaseLeftABillBehindTest, TheBillWentForApprovalAndVanishedTest।
         */
        $held = null;

        $result = DB::transaction(function () use ($data, $lines, $gifts, &$held) {
            $bill = $this->bills->create($data, $this->billLines($lines));
            // ⭐ দুই কাউন্টার, দুই তালিকা (মালিক, ১৬ ডিসেম্বর ২০২৬) — দোকানের কাউন্টার না বললে সরাসরি মাল গ্রহণ
            $bill->forceFill(['entry_channel' => ($data['entry_channel'] ?? null) === 'store_counter' ? 'store_counter' : 'direct'])->save();

            /*
             * ⭐ উপহারের **সারিগুলো** কাগজের সাথেই — ওরা নথি, ঘটনা নয়।
             *
             * ⓘ আগে এটা `confirm()`-এর পরে ছিল, আর কারণটা ছিল মালের
             * চলাচল। ⚠️ কিন্তু `writeGifts()` এক গ্রাম মালও নাড়ে না,
             * সে কেবল সারি লেখে — নাড়ে [[bringInGifts]], আর সেটা
             * নিচেই, নিশ্চিত হওয়ার পরে।
             *
             * ⛔ সারিগুলো পরে লিখলে সই আটকানো খসড়াটা **উপহার ছাড়া**
             * পড়ে থাকত, আর সই হওয়ার পর কেউ মনে করতে পারতেন না লরিতে
             * আর কী এসেছিল।
             */
            $this->writeGifts($bill, $gifts);

            /*
             * ⭐ আনলোডিং — বাধ্যতামূলক, সইয়ের আগে (মালিক, ১৮ নভেম্বর ২০২৬: "ওকে"; [[ChargesUnloading]])। ⓘ বাছাই, অঙ্ক (খালি হলে
             * কার্টন × দর), আর সারির হাতের দর (`lines.*.unload_rate`, খালি হলে পণ্যের নিজের দর) — বিলে লেখা থাকে, তাই সইয়ে আটকানো
             * খসড়াও আনলোডিং মনে রাখে। ⛔ বাছা না হলে পুরো লেনদেন ফেরে — কাগজ, মাল, টাকা কিছুই বসে না।
             */
            $bill = $this->bills->setUnloading($bill, $data);

            if ((bool) config('abos.unloading_required', true) || filled($bill->unload_mode)) {
                app(LabourCost::class)->assertComplete($bill, 'unload_', 'unloading');
            }

            /*
             * সই — এখন লেনদেনের **ভিতরে**, আর সেটাই ২৭ সেপ্টেম্বরের সংশোধন।
             *
             * ⓘ আটকালে ব্যতিক্রমটা এখানেই ধরা হয়, তাই লেনদেন কমিট হয় — খসড়া আর
             * অনুমোদনের অনুরোধ দুইটাই থাকে (১৮ সেপ্টেম্বরের সংশোধন অক্ষত)। বাকি
             * সব ভুলে পুরো লেনদেন ফেরে। ছক না থাকলে আগের মতোই সোজা নিশ্চিত।
             */
            try {
                // ⛔ বাকির দেয়াল এখনই-দেওয়া টাকা বাদ দিয়ে মাপে — নগদে কেনা সীমা পেরোনো সরবরাহকারীর কাছেও চলে (১৮ নভেম্বর ২০২৬)
                $bill = $this->bills->confirm($bill, self::payingNowOf($data));
            } catch (HeldForApproval $e) {
                $held = $e;

                return null;
            }

            /*
             * উপহারের মাল — বিল নিশ্চিত হওয়ার **পরে**, আর সেটা ইচ্ছাকৃত।
             *
             * নিশ্চিত হওয়ার মুহূর্তেই মালটা গুদামে ঢোকে। উপহারটা তার
             * সাথেই ঢুকতে হয়, নাহলে একই গাড়ির মাল অর্ধেক আজকের খাতায়
             * আর অর্ধেক অন্য কোথাও পড়ত।
             *
             * ⓘ বিক্রয়ের দিকেও ক্রমটা একই ([[DirectSaleService::complete]])।
             */
            $this->bringInGifts($bill->fresh(['giftLines.product']));

            /*
             * ⚠️ `lines.product` সাথেই আনা — `preventLazyLoading` চালু,
             * আর না চাইলে এখানেই থেমে যেত।
             */
            $this->stampSalesPrices($bill->fresh(['lines.product']));

            // ⓘ ২০ সেপ্টেম্বর ২০২৬ থেকে টাকাটা পরিশোধ ভাউচার, ক্রয়ের নিজের কাগজ নয়
            $payments = $this->payNow($data, $bill);

            return ['bill' => $bill->fresh(['lines', 'giftLines']), 'payments' => $payments];
        });

        if ($held !== null) {
            $this->rememberWhatTheScreenAsked($held, $data);

            throw $held;
        }

        return $result;
    }

    /**
     * ⭐ পর্দায় এখনই দেওয়া টাকার যোগ — [[payNow()]]-এর একই সারি-নিয়ম (`deposits` জেতে, নইলে পুরনো একক ঘর); বাকির দেয়ালের জন্য
     * ([[SupplierCreditWall]], ১৮ নভেম্বর ২০২৬)।
     *
     * @param  array<string, mixed>  $data
     */
    public static function payingNowOf(array $data): string
    {
        $rows = filled($data['deposits'] ?? null)
            ? (array) $data['deposits']
            : [['amount' => $data['paid_now'] ?? '0']];

        $sum = '0';

        foreach ($rows as $row) {
            $amount = (string) ($row['amount'] ?? '0');

            if (is_numeric($amount) && bccomp($amount, '0', 4) > 0) {
                $sum = bcadd($sum, $amount, 4);
            }
        }

        return $sum;
    }

    /**
     * ⭐ সইয়ের জন্য থামা সরাসরি ক্রয়ের পর্দায় দেওয়া টাকা — শেষ সইয়ের পরে বিল পাকা হওয়ার দিন দেয়াল এটা বাদ দিয়ে মাপে।
     * ⓘ সারিতে না থাকলে (সাধারণ বিল) `'0'`।
     */
    public function paidOnTheScreen(PurchaseBill $bill): string
    {
        if ($bill->id === null) {
            return '0';
        }

        $asked = Approval::query()
            ->where('approvable_type', $bill::class)
            ->where('approvable_id', $bill->id)
            ->where('action', 'bill')
            ->whereNotNull('payload')
            ->orderBy('id')
            ->get()
            ->first(fn (Approval $a) => isset(((array) $a->payload)[self::HELD_DIRECT]) && ! isset(((array) $a->payload)[self::HELD_DIRECT]['done_at']));

        if ($asked === null) {
            return '0';
        }

        return self::payingNowOf(['deposits' => self::heldPayNow($asked)]);
    }

    /**
     * সইয়ের সারিতে রাখা "এখনই দিলাম"-এর সারিগুলো ([[rememberWhatTheScreenAsked()]]); না থাকলে খালি।
     *
     * @return array<int|string, mixed>
     */
    private static function heldPayNow(Approval $asked): array
    {
        // ⓘ payload JSON-cast array; ঘোষণা ছাড়া phpstan (array)-কে string-এর কাস্ট ভাবে
        /** @var array<string, mixed> $payload */
        $payload = (array) $asked->payload;
        $held = $payload[self::HELD_DIRECT] ?? null;

        return is_array($held) && is_array($held['pay_now'] ?? null) ? $held['pay_now'] : [];
    }

    /** সইয়ের সারিতে চিহ্ন — এটা সরাসরি ক্রয়, শেষ সইয়ে বাকিটা ([[finishAfterTheSignature()]]) */
    public const HELD_DIRECT = 'direct_purchase';

    /**
     * ⭐ সইয়ের জন্য থামা সরাসরি ক্রয় পর্দায় যা চেয়েছিল — টাকা — সইয়ের সারিতে রাখা (হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
     * [[AHeldDirectPurchaseFinishesWhatTheScreenAskedTest]])।
     *
     * ⛔ আগে বিল থামলে পর্দার "এখনই দিলাম" কোথাও লেখা থাকত না; শেষ সইয়ে কেবল বিল পাকা হত, টাকাটা আর উপহারের মাল চুপচাপ হারাত।
     * ⓘ বিলের সারিতে জায়গা নেই (নতুন কলাম মানে মাইগ্রেশন), তাই সইয়ের অনুরোধের `payload`-এ — যেখানে "এই সইয়ের সাথে কী কী" থাকে।
     * উপহারের সারি বিলেই লেখা ([[writeGifts()]]), তাই সেটা আলাদা রাখার দরকার নেই।
     *
     * @param  array<string, mixed>  $data
     */
    private function rememberWhatTheScreenAsked(HeldForApproval $held, array $data): void
    {
        $bill = $held->document;

        if (! $bill instanceof PurchaseBill) {
            return;
        }

        $asked = app(ApprovalEngine::class)->latestFor($bill, 'bill');

        if ($asked === null || $asked->status !== Approval::PENDING) {
            return;
        }

        $rows = filled($data['deposits'] ?? null)
            ? array_values((array) $data['deposits'])
            : [['amount' => $data['paid_now'] ?? '0', 'account_id' => $data['paid_from_account_id'] ?? null]];

        $asked->forceFill(['payload' => [...(array) ($asked->payload ?? []), self::HELD_DIRECT => ['pay_now' => $rows]]])->save();
    }

    /**
     * ⭐ শেষ সইয়ের পরে বিল পাকা হলে সরাসরি ক্রয়ের বাকিটা — উপহারের মাল, ক্রয়দরের ছাপ আর পর্দায় দেওয়া টাকা; ঠিক একবার।
     *
     * ⓘ বিল যেই পাকা করুক (শেষ সইয়ের শ্রোতা বা বিলের পাতায় হাতে), [[PurchaseBillService::confirm()]] একই লেনদেনে এটা ডাকে।
     * ⓘ কাজ শেষে সারিতে `done_at` — আবার পাকা করার কোনো পথে (বাতিল-সম্পাদনা) দ্বিতীয়বার টাকা বেরোয় না।
     */
    public function finishAfterTheSignature(PurchaseBill $bill): void
    {
        $asked = Approval::query()
            ->where('approvable_type', $bill::class)
            ->where('approvable_id', $bill->id)
            ->where('action', 'bill')
            ->whereNotNull('payload')
            ->orderBy('id')
            ->get()
            ->first(fn (Approval $a) => isset(((array) $a->payload)[self::HELD_DIRECT]) && ! isset(((array) $a->payload)[self::HELD_DIRECT]['done_at']));

        if ($asked === null) {
            return;
        }

        $this->bringInGifts($bill->fresh(['giftLines.product']));
        $this->stampSalesPrices($bill->fresh(['lines.product']));
        $this->payNow(['deposits' => self::heldPayNow($asked)], $bill->fresh());

        $payload = (array) $asked->payload;
        $payload[self::HELD_DIRECT]['done_at'] = now()->toDateTimeString();
        $asked->forceFill(['payload' => $payload])->save();
    }

    /**
     * পর্দার সারিগুলো বিলের সারিতে।
     *
     * purchase_receipt_line_id কখনো বসে না — সেটাই একে "সরাসরি" করে, আর
     * ওই ফাঁকা ঘরটা দেখেই PurchaseBillService মালটা গুদামে ঢোকায়।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    /**
     * গোটা বিলের ছাড় সারিগুলোর খরচে ভাগ হয় — মালিকের সিদ্ধান্ত (ক), ২৭ সেপ্টেম্বর ২০২৬।
     *
     * ── কেন সারিতে, আলাদা আয়ের খাতে নয় ────────────────────────────────
     * ছাড়টা মাল কেনারই দাম কমায়, তাই মজুদের দামও কমে (IAS 2 — নেট দরে
     * মজুদ)। আলাদা খাতে গেলে গুদামের মাল বেশি দামে বসত, আর লাভটা আসত
     * কেনার দিনে, বেচার দিনে নয়।
     *
     * ── কীভাবে ভাগ ─────────────────────────────────────────────────────
     * প্রতিটা সারির নিজের নেট (দর × পরিমাণ − সারির ছাড়) অনুপাতে, পয়সা
     * পর্যন্ত গোল; ⭐ শেষ সারি বাকিটা নেয়, তাই যোগফল হুবহু লেখা ছাড়টাই।
     * ভাগটা সারির `discount`-এ যোগ হয় — সেখান থেকে খরচের স্তর, খতিয়ান
     * আর ভ্যাট আগের মতোই চলে ([[DirectPurchaseCostsLandRightTest]])।
     *
     * ⓘ ভ্যাট: "পণ্য অনুযায়ী" সারিতে ভ্যাট কষা হয় ছাড়ের পরের নেটে — বিলে
     * দেখানো ছাড় করযোগ্য মূল্যও কমায়। পর্দাও ঠিক এভাবেই কষে
     * (`direct-purchase.js` · `billShare()`), তাই দুই জায়গায় একই অঙ্ক।
     *
     * ⓘ শতাংশে লিখলে অঙ্কটা **এখানেই** কষা হয় — পর্দার কষা সংখ্যা বিশ্বাস
     * করা হয় না।
     *
     * ⓘ `public` — "নিশ্চিত করুন"-এর আগের সারাংশও ঠিক এই ভাগটাই দেখায় ([[DirectPurchaseOverview]], ৪ অক্টোবর ২০২৬);
     * দ্বিতীয় একটা অঙ্ক লিখলে সারাংশ আর বিল একদিন আলাদা কথা বলত।
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public function spreadBillDiscount(array $lines, array $data): array
    {
        $given = (string) ($data['bill_discount'] ?? '');

        if (! is_numeric($given) || bccomp($given, '0', 4) <= 0) {
            return $lines;
        }

        $nets = array_map(
            fn (array $l) => bcsub(bcmul((string) $l['qty'], (string) $l['rate'], 4), (string) ($l['discount'] ?? '0'), 4),
            $lines,
        );
        $total = array_reduce($nets, fn (string $s, string $n) => bcadd($s, $n, 4), '0');

        $amount = ($data['bill_discount_mode'] ?? 'amount') === 'percent'
            ? Money::round(bcdiv(bcmul($total, $given, 6), '100', 6))
            : Money::round($given);

        if (bccomp($amount, '0', 4) <= 0) {
            return $lines;
        }

        if (bccomp($amount, $total, 4) > 0) {
            throw ValidationException::withMessages([
                'bill_discount' => __('purchase::validation.bill_discount_over_total', ['total' => Money::round($total)]),
            ]);
        }

        // ⓘ শেষ যে সারির নেট শূন্যের বেশি — সে বাকিটা নেয়
        $last = null;

        foreach ($nets as $i => $net) {
            if (bccomp($net, '0', 4) > 0) {
                $last = $i;
            }
        }

        $left = $amount;

        foreach ($nets as $i => $net) {
            if (bccomp($net, '0', 4) <= 0) {
                continue;
            }

            $share = $i === $last ? $left : Money::round(bcdiv(bcmul($amount, $net, 8), $total, 8));
            $left = bcsub($left, $share, 4);
            $lines[$i]['discount'] = bcadd((string) ($lines[$i]['discount'] ?? '0'), $share, 4);
        }

        return $lines;
    }

    private function billLines(array $lines): array
    {
        return array_map(fn (array $line) => [
            'product_id' => (int) $line['product_id'],
            'qty' => (string) $line['qty'],
            'free_qty' => (string) ($line['free_qty'] ?? '0'),
            'rate' => (string) $line['rate'],

            /*
             * লটের তিনটা ঘর — এখান দিয়ে না গেলে পর্দার ঘরগুলো নীরবে
             * হারাত।
             *
             * ⚠️ এই তালিকাটা একটা **ছাঁকনি**: যা এখানে লেখা নেই তা
             * বিলের সারিতে পৌঁছায় না, আর কোথাও কোনো ত্রুটি হয় না।
             * ⓘ পর্দায় ঘর, request-এ নিয়ম, কলাম টেবিলে — তিনটাই থাকা
             * সত্ত্বেও এই এক লাইনের অভাবে লট নম্বরটা হারিয়ে যেত, আর
             * তারপর `BatchService` বলত "লট নম্বর লাগবে"।
             *
             * ⓘ প্যাকের ঘরটাও একই কারণে — `unit_id` না গেলে
             * [[ReadsPackedQuantities]] জানত না কোন প্যাকে লেখা হয়েছিল।
             */
            'batch_no' => $line['batch_no'] ?? null,
            'expiry_date' => $line['expiry_date'] ?? null,
            'mrp' => filled($line['mrp'] ?? null) ? (string) $line['mrp'] : null,
            'unit_id' => $line['unit_id'] ?? null,

            /*
             * ⓘ ফ্রি পরিমাণের নিজের একক — মালিকের নকশার চতুর্থ ঘর।
             * ⚠️ এই লাইনটা ছাড়া উপরের ছাঁকনি ওটা গিলে ফেলত, আর পর্দায়
             * "১ কার্টন ফ্রি" বেছেও খাতায় পিস বসত — নীরবে।
             */
            'free_unit_id' => $line['free_unit_id'] ?? null,

            'discount' => (string) ($line['discount'] ?? '0'),

            /*
             * ⛔ ভ্যাটের ঘরটা **null থাকলে null-ই যায়** — আগে এখানে
             * `?? '0'` লেখা ছিল, আর ওটাই একটা নীরব বাগ ছিল।
             *
             * ── কী ভাঙা ছিল ─────────────────────────────────────────
             * [[CalculatesLineTotals::lineFigures()]] তিনটা পথ চেনে:
             *
             *   null / ''  → পণ্যের নিজের হার থেকে গোনা
             *   অঙ্ক        → সেটাই, আর পার্থক্যটা `tax_variance`-এ
             *   '0'        → ভ্যাট নেই
             *
             * ⚠️ `?? '0'` তৃতীয় পথটাকে প্রথমটার জায়গায় বসিয়ে দিত, তাই
             * **সরাসরি ক্রয়ে পণ্যের নিজের ভ্যাটের হার কখনো বসতই না** —
             * অথচ ক্রয় বিলের পর্দায় বসত ([[PurchaseBillService]] সেখানে
             * `?? null` পড়ে)। ⛔ একই পণ্য, দুই পর্দা, দুই রকম ভ্যাট।
             *
             * ⓘ মালিকের নকশার ভ্যাট-ড্রপডাউনটা ঠিক এই তিনটা পথেরই মুখ,
             * আর "পণ্য অনুযায়ী" বাছলে পর্দা ঘরটা **পাঠায় না** — তাই
             * এই লাইনটা ছাড়া ওই ধরনটা কোনোদিন কাজ করত না।
             */
            'tax' => ($line['tax'] ?? null) === null ? null : (string) $line['tax'],
            'sales_price' => filled($line['sales_price'] ?? null) ? (string) $line['sales_price'] : null,
            // ⭐ wholesale price beside it (owner, 20 Dec 2026) - blank = leave the product's own
            'wholesale_price' => filled($line['wholesale_price'] ?? null) ? (string) $line['wholesale_price'] : null,

            /*
             * দামের নীতি — কোন ঘরটা মানুষ নিজে লিখেছিলেন।
             *
             * ⓘ `rate` আর `sales_price` থেকে markup ও margin দুইটাই বের
             * করা যায়, কিন্তু **কোনটা তিনি বেছেছিলেন তা যায় না** — আর
             * ঠিক ওটাই নীতি। ⚠️ ৫০% markup আর ৫০% margin দুইটা আলাদা
             * দাম (১৫০ বনাম ২০০)।
             *
             * ⛔ খালি থাকলে `null`-ই থাকে: *"এই লাইনে কোনো নীতি বলা
             * হয়নি"* আর *"নীতিটা শূন্য শতাংশ"* এক কথা নয়।
             */
            'pricing_anchor' => filled($line['pricing_anchor'] ?? null)
                ? (string) $line['pricing_anchor']
                : null,
            'pricing_pct' => filled($line['pricing_pct'] ?? null)
                ? (string) $line['pricing_pct']
                : null,
            'narration' => $line['narration'] ?? null,

            // ⭐ হাতের আনলোড দর — ছাঁকনিতে না লিখলে পর্দার ঘর নীরবে হারাত (উপরের লটের একই শিক্ষা); খালি = পণ্যের নিজের দর
            'unload_rate' => filled($line['unload_rate'] ?? null) ? (string) $line['unload_rate'] : null,

            // ⭐ প্রতিটা পিসের নম্বর আর তার ধরন — ছাঁকনিতে না লিখলে পর্দার নম্বর নীরবে হারাত (উপরের লটের শিক্ষা; [[PurchaseSerials]], 12 Dec 2026)
            'serials' => $line['serials'] ?? null,
            'serial_kind' => $line['serial_kind'] ?? null,
        ], $lines);
    }

    /**
     * উপহারের সারিগুলো লেখা — দর ছাড়া, জোড়া ধরে।
     *
     * ── কেন প্রতিটা উপহার "কার বিপরীতে" জানে ────────────────────────
     * মালিকের নির্দেশ: *"উপহার কোন পণ্যের সাথে আসল তাও manage করতে
     * হবে।"* আর হিসাবেও ওটাই লাগে — দশ কার্টন সাবানের সাথে একটা বালতি
     * পেলে **সাবানের আসল ক্রয়দর** বের করতে জোড়াটা ছাড়া উপায় নেই।
     *
     * ⚠️ জোড়াটা ঐচ্ছিক, আর সেটা ইচ্ছাকৃত। মিল একটা ক্যালেন্ডার বা
     * ছাতা পাঠাতে পারে যা কোনো নির্দিষ্ট পণ্যের সাথে নয়। বাধ্যতামূলক
     * করলে ক্যাশিয়ার একটা যেকোনো পণ্য বেছে নিতেন — **খালি থাকার চেয়ে
     * ভুল ভরা খারাপ**।
     *
     * @param  list<array<string, mixed>>  $gifts
     */
    private function writeGifts(PurchaseBill $bill, array $gifts): void
    {
        $lineNo = 0;

        foreach ($gifts as $gift) {
            $productId = (int) ($gift['product_id'] ?? 0);
            $qty = (string) ($gift['qty'] ?? '0');

            if ($productId <= 0 || bccomp($qty, '0', 4) <= 0) {
                continue;
            }

            $product = Product::query()->find($productId);

            if ($product === null) {
                throw ValidationException::withMessages([
                    'gifts' => __('purchase::validation.unknown_product'),
                ]);
            }

            /*
             * ⛔ লট ধরা পণ্য উপহার হিসেবে নেওয়া যায় না — এখনো।
             *
             * ── কেন থামানো, আর কেন নীরবে ঢুকিয়ে দেওয়া নয় ───────────
             * লট ধরা পণ্যে লট নম্বরটা বাধ্যতামূলক ([[BringsInLots]]), আর
             * এই পর্দাটা লট নম্বর নেয়ই না — লাইনের জন্যও নয়, উপহারের
             * জন্যও নয়। নম্বর ছাড়া ঢুকিয়ে দিলে মালটা বসত "কোন লট জানা
             * নেই" অবস্থায়, আর তার দুইটা ফল, দুইটাই খারাপ:
             *
             *   ১. মেয়াদোত্তীর্ণ ওষুধ উপহারের পথে বেরিয়ে যেত
             *   ২. রিকলে ওই ক্রেতারা তালিকায় উঠতেন না
             *
             * তাই কারণসহ থামা — চুপচাপ একটা মিথ্যা লট বানানোর চেয়ে
             * ভালো।
             *
             * ⛔ আর "GRN-এর পথে নিন" বলাও যায় না — মেপে দেখা গেছে
             * **কোনো ক্রয়-পর্দাই** লট নম্বর নেয় না (সরাসরি ক্রয় · বিল ·
             * GRN — তিনটাই একই লাইন-এডিটর ব্যবহার করে, আর তাতে ঘরটা
             * নেই)। বার্তাটা তাই কোনো পথ দেখায় না, কারণ আজ পথটা নেই;
             * ⓘ পথ না দেখিয়ে সৎ থাকা ভালো, ভুল পথ দেখানোর চেয়ে।
             *
             * ⓘ নকশা লেখা আছে: `A3 — লট ধরা পণ্য ক্রয়ের পথ (মাপা ও নকশা)`।
             * ঘর তিনটা বসলে এই বাধাটা এক লাইনেই উঠবে।
             */
            if ($product->track_batch) {
                throw ValidationException::withMessages([
                    'gifts' => __('purchase::validation.gift_needs_a_lot', [
                        'product' => $product->name(),
                    ]),
                ]);
            }

            $pack = $this->packed($product, $qty, $gift['unit_id'] ?? null);

            PurchaseBillGiftLine::create([
                'purchase_bill_id' => $bill->id,
                'product_id' => $productId,
                'against_product_id' => ($gift['against_product_id'] ?? null) ?: null,
                'qty' => $pack['qty'],
                'entered_qty' => $pack['entered_qty'],
                'entered_unit_id' => $pack['entered_unit_id'],
                'remarks' => $gift['remarks'] ?? null,
                'line_no' => ++$lineNo,
            ]);
        }
    }

    /**
     * উপহারগুলো গুদামে — **ফ্রি ভাণ্ডারে**, কেনা মজুদে নয়।
     *
     * মালিকের নির্দেশ: *"stock-এ free আলাদা manage হবে।"* আর কারণটা
     * হিসাবের: এই মালের কোনো ক্রয়দর নেই। কেনা মজুদে মেশালে গড় ক্রয়দর
     * নিচে নেমে যেত, আর মুনাফা বেশি দেখাত — **প্রতিটা উপহারে একটু করে**।
     *
     * ⓘ উৎসের নাম `:gift`, `:free` নয় — দুইটা আলাদা প্রশ্ন: "একই পণ্যের
     * কত ফ্রি এল" আর "অন্য পণ্য কত উপহার এল"। বিক্রয়ের দিকেও এই
     * দুইটা নাম আলাদা।
     */
    private function bringInGifts(PurchaseBill $bill): void
    {
        if ($bill->giftLines->isEmpty()) {
            return;
        }

        $warehouse = $this->bills->warehouseFor($bill);

        foreach ($bill->giftLines as $gift) {
            $this->stock->move(
                product: $gift->product,
                warehouse: $warehouse,
                sourceType: PurchaseBill::STOCK_SOURCE.':gift',
                sourceId: $bill->id,
                date: $bill->trx_date,
                documentNo: $bill->document_no,
                narration: $gift->remarks,

                /*
                 * ⚠️ `free` নয়, `unplacedFree` — ৫ সেপ্টেম্বর ২০২৬।
                 *
                 * ── কী ভাঙা ছিল ─────────────────────────────────────
                 * উপহারের কার্টনটা সরাসরি **তাকে** বসত, অথচ একই
                 * গাড়ির কেনা মাল আর ফ্রি পরিমাণ দুইটাই অপেক্ষার ঘরে
                 * যায় ([[PurchaseBillService:460]])।
                 *
                 * ⛔ **একই লরির মাল, দুই নিয়ম।** ফল দুইটা, দুইটাই খারাপ:
                 *
                 *   বসানোর পর্দায় উপহারটা কোনোদিন আসত না — গুদামের
                 *   লোক জানতেনই না ওটা এসেছে
                 *
                 *   আর সে সাথে সাথেই বিক্রয়যোগ্য — অর্থাৎ মালিকের নিয়ম
                 *   ("বসানোর আগে বিক্রি নয়") উপহারের বেলায় খাটত না
                 *
                 * ⓘ ধরা পড়েছে সহকর্মীর মাপায়, কোড পড়ে — কোনো টেস্ট
                 * এটা ধরেনি, কারণ প্রতিটা পরীক্ষা নিজের দিকটাই মাপে
                 * আর দুইটার **তুলনা** কেউ করেনি।
                 */
                unplacedFree: (string) $gift->qty,
            );
        }
    }

    /**
     * নতুন বিক্রয়মূল্য পণ্যের গায়ে বসানো।
     *
     * ── কেন বিলের সারিতে রাখাই যথেষ্ট নয় ───────────────────────────
     * বিলের সারিতে দামটা থাকে ইতিহাস হিসেবে — "ওই চালানে এই দাম ঠিক
     * হয়েছিল"। কিন্তু বিক্রয়ের পর্দা পণ্যের গায়ের দামটা পড়ে। দুইটা
     * আলাদা জিনিস, আর দ্বিতীয়টা না বসালে দাম ঠিক করার পুরো কাজটাই
     * কোথাও গিয়ে পৌঁছাত না।
     *
     * ── ⛔ পর্দার সংখ্যা নয়, **বিলের সারির** সংখ্যা (৫ সেপ্টেম্বর ২০২৬) ──
     * আগে এখানে পর্দা থেকে আসা কাঁচা `$lines` পড়া হত, আর সেটাই ছিল
     * বাগ: *"১ বাক্স @ ১২০০"* লিখলে পর্দার `rate` মানে **বাক্সের দাম**,
     * অথচ পণ্যের গায়ের দাম **পিসের**।
     *
     * ⚠️ ফল দুইটা, দুইটাই নীরব:
     * ```
     * purchase_price   ১২০০ বসত, ১০০-র বদলে   → পরের বার দরাদরি ভুল সংখ্যায়
     * sale_price       ১৫০ বসত, ১২.৫০-র বদলে  → পরদিন কাউন্টারে প্রতিটা
     *                                            পিস বাক্সের দামে বিক্রি
     * ```
     *
     * ⭐ [[PurchaseBillService::replaceLines()]] দুইটাকেই মূল এককে নামায়,
     * আর সেখানকার মন্তব্যে ঠিক এই বিপদটাই লেখা আছে। ⛔ কিন্তু তার পরেই
     * এই পদ্ধতিটা মাস্টারে **কাঁচা সংখ্যাটাই** বসিয়ে দিত — অর্থাৎ
     * রূপান্তরটা হত, আর পরের লাইনেই মুছে যেত।
     *
     * ⓘ কেন এতদিন ধরা পড়েনি: এই পর্দাটা `unit_id` **পাঠাতই না** (একক
     * ঘর দুইটা আজ বসেছে), তাই প্যাকে কেনা কোনোদিন হয়নি। ⚠️ আজকের
     * ভ্যাটের বাগটার হুবহু আকৃতি — **ঘরটা না থাকায় ফাঁকটা ঘুমিয়ে ছিল**।
     *
     * ⭐ এখন উৎস একটাই: বিলের সারি, যা ইতিমধ্যে নামানো।
     */
    private function stampSalesPrices(PurchaseBill $bill): void
    {
        foreach ($bill->lines as $line) {
            if ($line->product === null) {
                continue;
            }

            /*
             * ⭐ ক্রয়দরটা সবসময় বসে — মালিকের অভিযোগ, ২১ সেপ্টেম্বর ২০২৬।
             *
             * *"ekbar purchase er por egulo auto suggest korar kotha —
             * last price"* — অথচ একবার কিনেও পরের বার ঘরগুলো খালিই আসত।
             *
             * ⛔ কারণ: পুরো স্ট্যাম্পিংটা **বিক্রয়দর লেখা হয়েছে কি না** তার
             * উপর দাঁড়াত। ⚠️ কিন্তু "এই বিলে বিক্রয়দর ঠিক করিনি" আর "কত
             * দামে কিনলাম ভুলে যাও" — এক কথা নয়। ⓘ কত দামে কিনলাম সেটা
             * সিদ্ধান্ত নয়, **ঘটনা** — কাগজে লেখাই আছে।
             *
             * ⭐ তাই তিনটা আলাদা সিদ্ধান্ত, একটা দরজা নয়:
             *   ক্রয়দর  → সবসময় (ঘটনা)
             *   বিক্রয়দর → লেখা থাকলে (`null` = "দাম বদলাব না")
             *   নীতি     → নোঙর লেখা থাকলে
             *
             * ⓘ `$line->rate` ইতিমধ্যেই মূল এককে নামানো ([[ReadsPackedQuantities::packed()]]),
             * তাই কার্টনের দাম পিসের ঘরে বসার ভয় নেই।
             */
            $line->product->forceFill(['purchase_price' => (string) $line->rate])->save();

            // ⭐ wholesale price beside the sale price (owner, 20 Dec 2026): set when the line names one - blank never clears it
            if ($line->wholesale_price !== null) {
                app(\App\Modules\Inventory\Services\SalesPriceSetter::class)->applyWholesale($line->product, (string) $line->wholesale_price, (string) $bill->document_no);
            }

            if ($line->sales_price === null) {
                continue;
            }

            /*
             * ক্রয়দরটাও বসে।
             *
             * পণ্যের গায়ের ক্রয়দর হলো "শেষ কত দামে কিনেছি" — পরের বার
             * দর ঠিক করার সময় ওটাই মাপকাঠি। FIFO স্তরের খরচের সাথে
             * গুলিয়ে ফেলার জিনিস নয়: মজুদের মূল্য স্তর থেকেই আসে,
             * এটা শুধু চোখের সামনে রাখার একটা সংখ্যা।
             */
            /*
             * ⭐ দামের সাথে **নীতিটাও** — ৬ সেপ্টেম্বর ২০২৬।
             *
             * ⛔ এটা এই ফাইলের **তৃতীয়** স্ট্যাম্পিং জায়গা
             * ([[PurchaseBillService::applySalesPrices]] আর
             * [[PurchaseReceiptService::applySalesPrices]]-এর পাশে)। ⚠️ আমি
             * প্রথম দুইটায় নীতি বসিয়ে ভেবেছিলাম কাজ শেষ — আর টেস্ট বলল
             * *"null is not identical to 'margin'"*, কারণ সরাসরি ক্রয় এই
             * তৃতীয় পথে যায়।
             *
             * ⓘ **তিন জায়গায় এক নিয়ম** — নাহলে কোন দরজা দিয়ে মাল ঢুকল
             * তার উপর নির্ভর করে পণ্যের নীতি থাকত বা থাকত না, আর সেটা
             * ব্যবহারকারীর কাছে খামখেয়ালি মনে হত।
             *
             * ⚠️ লাইনে নীতি না থাকলে পণ্যের পুরনো নীতি ছোঁয়া হয় না: এই
             * কাগজটা কোনো নতুন সিদ্ধান্ত জানায়নি।
             */
            $policy = filled($line->pricing_anchor)
                ? ['pricing_anchor' => $line->pricing_anchor, 'pricing_pct' => $line->pricing_pct]
                : [];

            // ⓘ ক্রয়দর উপরে বসে গেছে — এখানে কেবল বিক্রয়দর আর নীতি
            app(\App\Modules\Inventory\Services\SalesPriceSetter::class)->apply($line->product, (string) $line->sales_price, $policy, (string) $bill->document_no, $line);
        }
    }

    /**
     * হাতে হাতে দেওয়া টাকা — প্রতিটা সারি একটা পরিশোধ ভাউচার।
     *
     * ── ⭐ মালিকের সিদ্ধান্ত, ২০ সেপ্টেম্বর ২০২৬ ──────────────────────────
     * *"বিক্রয় counter-এর নিয়মেই করো।"* ⓘ বিক্রয়ের কাউন্টারে প্রতিটা জমা
     * এখন রসিদ ভাউচার ([[DirectSaleService::counterVoucher()]]); ক্রয়ের
     * কাউন্টারে প্রতিটা পরিশোধ তেমনি একটা **পরিশোধ ভাউচার**, সরবরাহকারীর
     * নামে আর বিলের সাথে বাঁধা। ⛔ আগে এটা ক্রয়ের নিজের "পরিশোধ" কাগজ হত,
     * আর ঐ কাগজ ভাউচার তালিকায় কোনোদিন উঠত না।
     *
     * ── ⚠️ একটা জায়গায় বিক্রয়ের থেকে আলাদা, আর কারণটা ঘটনার ─────────────
     * বিক্রয়ে সই না হলে **সবকিছু** অপেক্ষা করে — মাল বেরোয় না। ⛔ ক্রয়ে মাল
     * ইতিমধ্যে গুদামে ঢুকে গেছে; ওটা খাতায় না বসালে গুদাম আর খাতা আলাদা কথা
     * বলত। ⓘ তাই বিল ও মাল এগোয়, আর কেবল **টাকাটা** খসড়া ভাউচার হয়ে সইয়ের
     * অপেক্ষায় থাকে — ছক বসানো থাকলে (`counter_payment`)।
     *
     * ⓘ শূন্য বা ফাঁকা হলে কিছুই হয় না — বাকিতে কেনাটাই স্বাভাবিক।
     *
     * @param  array<string, mixed>  $data
     * @return list<Voucher>
     */
    private function payNow(array $data, PurchaseBill $bill): array
    {
        /*
         * পর্দা `deposits[]` পাঠায়, কিন্তু পুরনো একক ঘরটাও চলে — API,
         * ইমপোর্ট আর সিডার ওটাই পাঠায়। ⚠️ দুইটা একসাথে এলে `deposits`
         * জেতে: ওটাই বিস্তারিত, আর ব্যবহারকারী শেষ যেটা লিখেছেন।
         */
        $rows = filled($data['deposits'] ?? null)
            ? $data['deposits']
            : [[
                'amount' => $data['paid_now'] ?? '0',
                'account_id' => $data['paid_from_account_id'] ?? null,
            ]];

        $methods = PaymentMethod::query()
            ->whereIn('id', array_filter(array_column($rows, 'payment_method_id')))
            ->get()
            ->keyBy('id');

        $made = [];

        foreach ($rows as $row) {
            $amount = (string) ($row['amount'] ?? '0');

            if (! is_numeric($amount) || bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            $method = $methods->get((int) ($row['payment_method_id'] ?? 0));

            $made[] = $this->payOneWay($row, $method?->kind, $method?->code, $bill);
        }

        return $made;
    }

    /**
     * এক সারির টাকা — ভাউচার, আর চেক হলে রেজিস্টারেও।
     *
     * ⓘ দিকটা নিয়ে ভাবতে হয় না: পরিশোধে "to" ডেবিট (সরবরাহকারীর দেনা কমে),
     * "from" ক্রেডিট (টাকা কমে) — [[VoucherService::twoLineEntry()]]।
     *
     * @param  array<string, mixed>  $row
     */
    private function payOneWay(array $row, ?string $kind, ?string $instrument, PurchaseBill $bill): Voucher
    {
        $isCheque = $kind === 'cheque';

        /*
         * ⚠️ চেকে টাকা আজ যায় না — দেনাটা ২১১৫ "ইস্যু করা চেকে" বসে, আর
         * ব্যাংক থেকে কাটে চেক পাশ হওয়ার দিন ([[ChequeService::clear()]])।
         * ⛔ সরাসরি ব্যাংক খাত থেকে কাটলে ব্যাংকের জের আগেই কমে যেত।
         */
        $moneyAccount = $isCheque
            ? $this->account(StandardChart::CHEQUES_ISSUED)->id
            : (int) (($row['account_id'] ?? null) ?: $this->tills->ensurePrimaryTill()->account_id);

        $narration = $row['narration'] ?? __('purchase::message.paid_against', ['no' => $bill->document_no]);

        /*
         * ⭐ ব্যাংক/বিকাশের চার্জ — ২৭ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ আগে চার্জটা এখানে পৌঁছাতই না, আর পৌঁছালেও ভাউচারে যেত না: বিকাশে
         * ৯০০ দিলে অ্যাপে কাটত ৯০৫, খাতায় কমত ৯০০ — মাস শেষে অমিল, নীরবে।
         *
         * ⓘ মালিকের সিদ্ধান্ত: পরিশোধের চার্জ **কোম্পানির খরচ** (৫২১০/৫২১১),
         * সরবরাহকারীর দেনায় নয়। দেনা মোছে পুরো অঙ্কে, টাকার খাত কমে অঙ্ক + চার্জ
         * ([[VoucherService::withCharge()]])। `them` মানে সরবরাহকারী বহন করেছেন —
         * তখন আমাদের খাত থেকে ঠিক অঙ্কটাই গেছে, খরচের সারি নেই।
         */
        $charge = is_numeric($row['charge_amount'] ?? null)
            && bccomp((string) $row['charge_amount'], '0', 4) > 0
                ? (string) $row['charge_amount']
                : null;
        $bearer = $row['charge_borne_by'] ?? 'us';

        $voucher = $this->vouchers->create(
            [
                'type' => Voucher::PAYMENT,
                'trx_date' => $bill->trx_date,
                /*
                 * ⛔ পরিশোধ বিলের শাখায় — উপরের শাখা-বাছাই নয়। RCV-0143 / মালিক: *"কোনোভাবেই অন্য শাখায় নয়"* (ec, ১৯ অক্টোবর
                 * ২০২৬)। ⓘ বিল গুদামের শাখায় বসে ([[PurchaseBillService::branchForBill()]]); আগে তার টাকা উপরের শাখায় যেত — দেনা
                 * A-তে, পরিশোধ B-তে, দুই শাখার খাতাই ভুল।
                 */
                'branch_id' => $bill->branch_id,
                'party_type' => 'supplier',
                'party_id' => $bill->supplier_id,
                'instrument' => $instrument,
                'instrument_no' => $row['reference'] ?? null,
                'instrument_date' => $row['ref_date'] ?? null,
                'from_bank' => $row['bank_name'] ?? null,
                'narration' => $narration,
                'against_type' => PurchaseBill::drillSourceType(),
                'against_id' => $bill->id,
                'origin' => Voucher::ORIGIN_COUNTER,
                'charge_amount' => $charge ?? '0',
                'charge_borne_by' => $bearer,
            ],
            $this->vouchers->twoLineEntry(
                Voucher::PAYMENT,
                $moneyAccount,
                (int) $this->account(StandardChart::PAYABLE)->id,
                (string) $row['amount'],
                $narration,
                $bearer === 'us' ? $charge : null,
            ),
        );

        /*
         * ⓘ ছক বসানো থাকলে অনুরোধটা এখানেই লেখা হয়, আর ভাউচার খসড়া থেকে
         * যায় — টাকাটা খাতায় বসে না। ⚠️ বিল ও মাল তবু এগোয় (উপরের ব্যাখ্যা)।
         */
        if ($this->voucherApproval->stopping($voucher) !== null) {
            return $voucher;
        }

        $voucher = $this->vouchers->post($voucher);

        if ($isCheque) {
            /*
             * চেকের জীবন রেজিস্টারে — পাশ · ফেরত · PDC · একই চেক দুইবার নয়।
             * ⓘ `voucher_id` দিয়ে বাঁধা, তাই ফেরত এলে ঠিক এই ভাউচারটাই বাতিল
             * হয় ([[ChequeService::bounce()]]), আর টাকা দেনায় ফিরে আসে।
             */
            $this->cheques->record([
                'direction' => Cheque::ISSUED,
                'voucher_id' => $voucher->id,
                'party_type' => 'supplier',
                'party_id' => $bill->supplier_id,
                'cheque_no' => $row['reference'] ?? null,
                'cheque_date' => $row['ref_date'] ?? $bill->trx_date,
                'bank_name' => $row['bank_name'] ?? null,
                'bank_account_id' => $row['account_id'] ?? null,
                'amount' => (string) $row['amount'],
                'received_on' => $bill->trx_date,
                'narration' => $narration,
            ]);
        }

        return $voucher;
    }

    /** খাতটা — না থাকলে বোধগম্য বার্তা, নীরব ব্যর্থতা নয়। */
    private function account(string $code): Account
    {
        // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা, ভুল খাতে বা অর্ধেক জাবেদায় নয় ([[StandardChart::accountFor()]])
        return StandardChart::accountFor($code);
    }

    /**
     * একটা পণ্যের এখনকার অবস্থা — পর্দার উপরের স্ট্রিপের জন্য।
     *
     * @return array<string, mixed>
     */
    public function stockPanel(Product $product, ?Warehouse $warehouse = null): array
    {
        $warehouse ??= Warehouse::query()->where('is_default', true)->first();

        $onHand = $warehouse === null
            ? '0'
            : $this->stock->availableQty($product, $warehouse);

        return [
            'id' => $product->id,
            'name' => $product->name(),

            /*
             * ⛔ খোঁজার জন্য দুইটা নামই — ৭ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ `name()` কেবল চলতি ভাষার নামটা দেয়, তাই বাংলা লোকেলে
             * ইংরেজি নামটা পর্দায় পৌঁছাতই না — আর যা পৌঁছায়নি তা খোঁজা
             * যায় না। ⚠️ একই ভুল একই দিনে চার জায়গায় পাওয়া গেছে
             * (সরবরাহকারী · গ্রাহক · দুই পর্দার পণ্য), কারণ `name()`
             * লেখাটাই স্বাভাবিক মনে হয়।
             */
            'name_en' => (string) $product->name_en,
            'name_bn' => (string) $product->name_bn,

            'code' => $product->code,
            'on_hand' => Money::jsonNumber((string) $onHand, 4),

            // শেষ যে দামে কেনা হয়েছিল — নতুন দর বসানোর সময় এটাই মাপকাঠি
            'last_rate' => Money::jsonNumber((string) ($product->purchase_price ?? '0'), 4),
            'sales_price' => Money::jsonNumber((string) ($product->sale_price ?? '0'), 4),
            // ⭐ the product's wholesale price - the purchase screens start from it (owner, 20 Dec 2026); '' = none yet
            'wholesale_price' => $product->wholesale_price !== null ? (string) $product->wholesale_price : '',

            /*
             * পণ্যের **নীতি** — কেবল দাম নয়।
             *
             * ⓘ এটাই পর্দাকে বলে দেয় ক্রয়দর বদলালে নতুন বিক্রয়দর কত হওয়া
             * উচিত। ⚠️ ছাড়া হলে পর্দা কেবল দুইটা সংখ্যা পেত আর চুপ করে
             * থাকত — ঠিক যেটা ৬ সেপ্টেম্বর ধরা পড়েছে।
             */
            'pricing_anchor' => (string) ($product->pricing_anchor ?? ''),
            'pricing_pct' => $product->pricing_pct !== null ? (string) $product->pricing_pct : '',

            // পণ্যের নিজের একক — একক না বাছলে পর্দা এই নামটাই লেখে
            'unit_id' => (string) ($product->unit_id ?? ''),
            'unit' => $product->unit?->name() ?? '',

            /*
             * ⭐ পণ্যের নিজের ভ্যাটের হার — পর্দার "Per product" ধরনটার জন্য।
             *
             * ── কেন হার, অঙ্ক নয় ────────────────────────────────────
             * অঙ্কটা লাইনের নেট মূল্যের উপর বসে, আর নেট মূল্য প্রতিটা
             * কি-স্ট্রোকে বদলায়। হার পাঠালে পর্দা নিজেই কষতে পারে, আর
             * প্রতিটা অক্ষরে সার্ভারে যেতে হয় না।
             *
             * ⚠️ নিয়মটা [[CalculatesLineTotals::lineFigures()]]-এর হুবহু
             * — ভিতরের ভ্যাটে মোট বাড়ে না, তাই `is_inclusive`-টাও যায়।
             * ⓘ দুই জায়গায় দুই নিয়ম হলে পর্দা এক সংখ্যা দেখাত আর খাতায়
             * আরেকটা বসত, আর কেউ বলতে পারত না কোনটা সত্যি।
             */
            'tax_rate' => Money::jsonNumber((string) ($product->tax->rate ?? '0'), 4),
            'tax_inclusive' => (bool) ($product->tax->is_inclusive ?? false),
        ];
    }

    public function companyId(): int
    {
        return CompanyContext::id();
    }
}
