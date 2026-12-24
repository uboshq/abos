<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Contracts\CounterGiftCards;
use App\Core\Contracts\SalesOffers;
use App\Core\Engines\Audit\AuditEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\MoneyAccountRule;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ProductVariants;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\MasterData\Services\MethodFitsAccount;
use App\Modules\Sales\Demo\WalkInCustomer;
use App\Modules\Sales\Metrics\SalesMetrics;
use App\Modules\Sales\Models\CounterRefund;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use App\Modules\Sales\Models\TradeIn;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * কাউন্টারের বিক্রি — এক চাপে বিল, স্টক ও টাকা।
 *
 * ── এটা সমান্তরাল কোনো পথ নয় ─────────────────────────────────────────
 * POS নিজে কোনো নিয়ম জানে না। ভেতরে সে SalesInvoiceService ও
 * VoucherService-ই ডাকে — অর্থাৎ ধারের সীমা, স্টকের অঙ্ক, খরচের
 * দাখিলা, নম্বর সিরিজ, সবই একই কোড। ⓘ ২০ নভেম্বর ২০২৬-এর আগে টাকাটা
 * আদায়ের কাগজ (CollectionService, COL-…) হত; মালিকের সিদ্ধান্তে এখন
 * রসিদ ভাউচার (RCV-…, উৎস "কাউন্টার") — [[takeMoney()]]।
 *
 * আলাদা করে লিখলে দুইটা পথ হত: কাউন্টারের বিক্রিতে বিক্রীত পণ্যের ব্যয়
 * বসত না, বা স্টক নামত না — আর অমিলটা ধরা পড়ত মাস শেষে, যখন কেউ বলত
 * "দোকানে যা বেচলাম, খাতায় তার চেয়ে কম"। POS শুধু দ্রুত একটা মুখ, নতুন
 * কোনো হিসাব নয়।
 *
 * ── কেন বিল আর আদায় দুইটাই ───────────────────────────────────────────
 * নগদ বিক্রিতেও দুইটা ঘটনা ঘটে: মাল গেল (আয় ও পাওনা), আর টাকা এল (পাওনা
 * শোধ)। একটা দাখিলায় সরাসরি Dr নগদ / Cr বিক্রয় লিখলে দ্রুত হত, কিন্তু
 * তখন "এই গ্রাহক আজ কত কিনেছেন" প্রশ্নের উত্তর প্রাপ্য খাতায় থাকত না,
 * আর আংশিক নগদ-আংশিক বাকি বিক্রি লেখাই যেত না।
 */
final class PosService
{
    public function __construct(
        private readonly SalesInvoiceService $invoices,
        private readonly SettingsService $settings,
        private readonly SalesReturnService $returns,
        private readonly VoucherService $vouchers,
        private readonly CashTillService $tills,
        private readonly CounterApproval $counter,
        private readonly AuditEngine $audit,
        private readonly CreditExposure $credit,
        private readonly CounterEmiService $emi,
    ) {}

    /**
     * কার্টটা ধরে রাখা — ক্রেতা টাকা আনতে গেছেন।
     *
     * খসড়াই থাকে: মাল নড়ে না, টাকা ওঠে না, খাতায় কিছু বসে না। কেবল
     * `parked_at` বসে, যাতে টিলের পর্দা জানে এটা কাউন্টারে ঝুলে আছে,
     * কোনো ভুলে ফেলে রাখা খসড়া নয়।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function park(array $data, array $lines): SalesInvoice
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.no_lines')]);
        }

        $customer = $this->resolveCustomer($data['customer_id'] ?? null);

        /*
         * ⭐ বাছা পিস বিলের সাথে রাখা (নমুনা v2 অমিল ৩৬) — পিসের তালিকায় "অন্য বিলে রাখা (#বিল)" হলুদ, বেচা যায় না।
         * ⛔ একই পিস দুই রাখা বিলে নয় — আরেকটা রাখা বিলে থাকলে থামে।
         */
        $serials = array_values(array_unique(array_filter(array_map(
            fn ($n) => mb_strtoupper(trim((string) $n)),
            array_merge(...array_map(fn (array $l) => array_values((array) ($l['serials'] ?? [])), $lines)),
        ), fn (string $n) => $n !== '')));

        foreach ($this->heldOn($serials) as $no => $bill) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.piece_held_elsewhere', ['no' => $no, 'bill' => $bill])]);
        }

        return DB::transaction(function () use ($data, $lines, $customer, $serials) {
            // ⛔ দুই কাউন্টার একই মুহূর্তে একই পিস রাখতে না পারে — পিসে তালা, তারপর তালা-পড়া খোঁজ (লাইভ-পূর্ব রিভিউ)
            $this->lockPieces($serials);
            foreach ($this->heldOn($serials) as $no => $bill) {
                throw ValidationException::withMessages(['lines' => __('sales::validation.piece_held_elsewhere', ['no' => $no, 'bill' => $bill])]);
            }

            $invoice = $this->invoices->create(
                [
                    'customer_id' => $customer->id,
                    'warehouse_id' => $data['warehouse_id'] ?? null,
                    'trx_date' => $data['trx_date'] ?? now()->toDateString(),
                    'narration' => $data['narration'] ?? null,
                ] + (isset($data['freight_charge']) ? ['freight_charge' => (string) $data['freight_charge']] : []),
                $lines,
            );

            $invoice->forceFill(['parked_at' => now(), 'parked_serials' => $serials === [] ? null : $serials])->save();

            /*
             * ⚠️ মাল আটকানো — মালিকের শর্ত, ৩ সেপ্টেম্বর ২০২৬।
             *
             * এটা না থাকলে দুইটা কাউন্টার একই শেষ কার্টনটা একই সাথে
             * বিক্রি করতে পারত: একজনের বিল ঝুলে আছে, অন্যজন বেচে
             * দিলেন, আর প্রথমজন ফিরে এসে দেখেন মাল নেই।
             *
             * ⓘ `Reserved`, `Hold` নয় — কারণ [[ParkedStockReservation]]-এ
             * লেখা। দুইটাই `available` থেকে বাদ যায়, কিন্তু `Hold`
             * একটা কারণ-কোড দাবি করে আর ধরে রাখা বিল কোনো "কারণ" নয়।
             */
            app(ParkedStockReservation::class)->reserve($invoice->fresh(['lines.product']));

            return $invoice->fresh(['lines']);
        });
    }

    /**
     * কাউন্টারে যা যা ঝুলে আছে — পুরনোটা আগে।
     *
     * পুরনো আগে, কারণ যেটা সবচেয়ে বেশিক্ষণ ঝুলে আছে সেটাই সবচেয়ে
     * সম্ভাব্য পরিত্যক্ত — আর দিন শেষে ওটাই আগে সিদ্ধান্ত চায়।
     *
     * @return Collection<int, SalesInvoice>
     */
    public function parked()
    {
        return SalesInvoice::query()
            ->whereNotNull('parked_at')
            ->where('status', DocumentStatus::DRAFT)
            ->with('lines')
            ->orderBy('parked_at')
            ->get();
    }

    /**
     * ধরে রাখা বিলটা আবার কাউন্টারে তোলা।
     *
     * ── কেন `parked_at` মুছে দেওয়া হয় ───────────────────────────────
     * তোলার পর ওটা আর অপেক্ষা করছে না — ক্যাশিয়ারের সামনে আছে। মুছে না
     * দিলে একই বিল দুই কাউন্টারে একসাথে তোলা যেত, আর একজন নিশ্চিত করার
     * পর অন্যজন খালি পর্দা নিয়ে বসে থাকতেন।
     */
    /**
     * কোন পিস কোন রাখা বিলে — নম্বর → বিলের নম্বর। কেবল এখনো ঝুলে থাকা খসড়া; তোলা, পাকা বা বাতিল হলে পিস ছাড়া পায়।
     *
     * @param  list<string>  $numbers  পিসের খাতার নম্বর (serial_no)
     * @param  int|null  $except  এই বিলটা বাদ — নিজের রাখা পিস নিজে বেচতে বাধা নেই
     * @return array<string, string>
     */
    public function heldOn(array $numbers, ?int $except = null): array
    {
        if ($numbers === []) {
            return [];
        }

        $want = array_flip(array_map(fn (string $n) => mb_strtoupper($n), $numbers));
        $held = [];

        SalesInvoice::query()->whereNotNull('parked_at')->where('status', DocumentStatus::DRAFT)->whereNotNull('parked_serials')
            ->when($except !== null && $except > 0, fn ($q) => $q->whereKeyNot($except))
            // ⓘ লেনদেনের ভেতরে তালা-পড়া পড়া — অন্য কাউন্টারের এইমাত্র রাখা বিলও দেখা যায় (snapshot-এর পুরনো ছবি নয়)
            ->when(DB::transactionLevel() > 0, fn ($q) => $q->lockForUpdate())
            ->orderBy('parked_at')->get(['id', 'document_no', 'parked_serials'])
            ->each(function (SalesInvoice $bill) use ($want, &$held): void {
                foreach ((array) $bill->parked_serials as $no) {
                    if (isset($want[$no]) && ! isset($held[$no])) {
                        $held[$no] = (string) $bill->document_no;
                    }
                }
            });

        return $held;
    }

    /**
     * বিলের সারিগুলোর পিসের নম্বর — বড় হাতের, একবার করে।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<string>
     */
    private function serialsOf(array $lines): array
    {
        $all = [];
        foreach ($lines as $line) {
            foreach ((array) ($line['serials'] ?? []) as $no) {
                $no = mb_strtoupper(trim((string) $no));
                if ($no !== '') {
                    $all[$no] = true;
                }
            }
        }

        return array_keys($all);
    }

    /**
     * ⛔ একই পিস দুই বিলে নয় — আরেকটা রাখা বিলে থাকলে থামে ([[heldOn()]])।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    /**
     * ⭐ পিসের সারিতে তালা — নম্বরের ক্রমে, যাতে দুই লেনদেন উল্টো ক্রমে আটকে না যায়। ⓘ লেনদেনের বাইরে কিছু করে না।
     *
     * @param  list<string>  $numbers
     */
    private function lockPieces(array $numbers): void
    {
        if ($numbers === [] || DB::transactionLevel() === 0) {
            return;
        }
        sort($numbers);
        foreach ($numbers as $no) {
            SerialNumber::query()->numbered($no)->lockForUpdate()->get(['id']);
        }
    }

    private function assertNotHeldElsewhere(array $lines, int $except): void
    {
        $this->lockPieces($this->serialsOf($lines));
        foreach ($this->heldOn($this->serialsOf($lines), $except) as $no => $bill) {
            throw ValidationException::withMessages(['serials' => __('sales::validation.piece_held_elsewhere', ['no' => $no, 'bill' => $bill])]);
        }
    }

    public function resume(SalesInvoice $invoice): SalesInvoice
    {
        if ($invoice->parked_at === null) {
            throw ValidationException::withMessages([
                'invoice' => __('sales::validation.not_parked'),
            ]);
        }

        if ($invoice->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'invoice' => __('sales::validation.already_done', ['no' => $invoice->document_no]),
            ]);
        }

        /*
         * ⓘ আটকানো **বহাল থাকে** — মালিকের সিদ্ধান্ত: মাল ছাড়া পায়
         * কেবল বিলটা বাতিল বা নিশ্চিত হলে ("যতক্ষণ না cancel করছি")।
         *
         * ফিরিয়ে আনা মানে কেবল বিলটা আবার সম্পাদনাযোগ্য হওয়া; ক্রেতা
         * তখনো কাউন্টারে দাঁড়িয়ে, আর মালটা তাঁরই জন্য রাখা।
         */
        $invoice->forceFill(['parked_at' => null])->save();

        return $invoice->fresh(['lines']);
    }

    /**
     * একটা কাউন্টার বিক্রি সম্পূর্ণ করা।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     * @return array{invoice: SalesInvoice, change: string, replayed?: bool}
     */
    public function checkout(array $data, array $lines): array
    {
        // ⓘ ভিতরের দেয়াল-সিদ্ধান্ত সাক্ষ্যে "কাউন্টার" ([[CreditExposure::atCounter()]], বাকি নিয়ন্ত্রণ ধাপ ১.৫)
        return CreditExposure::atCounter(fn () => $this->checkoutAtCounter($data, $lines));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     * @return array{invoice: SalesInvoice, change: string, replayed?: bool}
     */
    private function checkoutAtCounter(array $data, array $lines): array
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.no_lines')]);
        }

        $customer = $this->resolveCustomer($data['customer_id'] ?? null);

        // ⛔ অন্য পর্দায় দাম-ঠিক-হওয়া রাখা বিল (বিউটি) — কাউন্টার আবার কষে না, অফার দুইবার নয় ([[pricedElsewhere()]])
        $priced = $this->pricedElsewhere($data, $lines);

        // ⛔ রঙ-আছে মূল মডেল বিলে নয় — রঙটা বাছতে হয় (১২ ডিসেম্বর ২০২৬); IMEI-র প্রশ্নের আগে, কারণ মডেলের পিসই নেই
        app(ProductVariants::class)->refuseModels($lines);

        // ⛔ গিফট-কার্ড সারি (Pos-এর, CO ২০ ডিসেম্বর ২০২৬) — ছাড় নয়, পরিমাণ পূর্ণ সংখ্যা; খসড়া বসার আগেই ([[CounterGiftCards::assertCardLines()]])
        app(CounterGiftCards::class)->assertCardLines($lines);

        // ⛔ নম্বর-রাখা পণ্যে প্রতিটা পিসের নম্বর — খসড়া বসার আগেই (১১ ডিসেম্বর ২০২৬)
        $this->assertSerialsCover($lines);

        // ⛔ আরেকটা রাখা বিলের পিস এই বিলে নয় — খসড়া বসার আগেই; তোলা নিজের রাখা বিল বাদ (নমুনা v2 অমিল ৩৬)
        $this->assertNotHeldElsewhere($lines, (int) ($data['resume_invoice_id'] ?? 0));

        // ⛔ বদলের ঘর — পরিচয়, ঘোষণা, মোছা, NEIR, দাম, গ্রেড — খসড়া বসার আগেই (১২ ডিসেম্বর ২০২৬; [[TradeInService]])
        if (filled($data['trade_in'] ?? null)) {
            app(TradeInService::class)->assertCanTakeIn((array) $data['trade_in'], $customer, (int) $this->settings->get('sales.walkin_customer_id', 0));

            // ⛔ গাইডের বেশি দাম বা গাইড নেই — আরেকজনের PIN, লেনদেনের বাইরে; ⓘ সবসময় এখানেই বসে, পর্দার পাঠানো approved_by মুছে
            $data['trade_in']['approved_by'] = app(TradeInService::class)->approverFor((array) $data['trade_in']);
        }

        // ⛔ গিফট কার্ড / স্টোর ক্রেডিট — নম্বর, মেয়াদ, ব্যালান্স, কার মালিকানা — খসড়া বসার আগেই (১৮ ডিসেম্বর ২০২৬; [[GiftCardService]])
        if (filled($data['gift_card']['code'] ?? null)) {
            app(CounterGiftCards::class)->assertCanRedeem((string) $data['gift_card']['code'], (string) ($data['gift_card']['amount'] ?? ''), $customer, isset($data['gift_card']['pin']) ? (string) $data['gift_card']['pin'] : null);
        }

        /*
         * ভাগ করে দিলে "যা দিলেন" ভাগগুলোর যোগফলই।
         *
         * ── কেন এখানে গোনা হয়, পর্দার পাঠানো সংখ্যা নয় ──────────────
         * পর্দা যোগফলটা পাঠাতে পারত, কিন্তু তখন দুইটা সংখ্যা থাকত যারা
         * আলাদা হতে পারে — আর ওই তফাতটা মানে হয় গ্রাহকের নামে না-দেওয়া
         * জমা, নয় ক্যাশিয়ারের হাতে বেহিসাবি টাকা।
         *
         * `paid` তবু মিলিয়ে দেখা হয় (`split()`), কারণ পর্দাটা যদি
         * অন্য যোগফল দেখিয়ে থাকে তবে ক্রেতাকেও ওই সংখ্যাটাই বলা
         * হয়েছে, আর সেটা নীরবে বদলে দেওয়া চলে না।
         */
        $paid = $this->paidTotal($data);

        // ⛔ কার্ডে কিস্তির (EMI) ভাগ — প্ল্যান, পদ্ধতি, ব্যাংক, ন্যূনতম — খসড়া বসার আগেই; থামলে কিছুই লেখা হয় না (১২ ডিসেম্বর ২০২৬)
        $this->assertEmiParts($data);

        /*
         * টিলের পাঠানো চাবি — এক কার্টে একটা।
         *
         * একই চাবি আবার এলে সেটা একই বিক্রয়: ধীর সংযোগ আর দ্বিতীয়বার
         * Enter, দ্বিতীয় ক্রেতা নয়। আগেরটা খুঁজে দিয়ে দেওয়া হয়, নতুন
         * করে কিছু বসে না।
         *
         * চাবি না এলে কিছুই বদলায় না — পুরনো টিল, ইমপোর্ট বা পরীক্ষার
         * কোড যেভাবে চলত সেভাবেই চলে।
         */
        $key = trim((string) ($data['idempotency_key'] ?? '')) ?: null;

        if ($key !== null && ($already = $this->soldUnder($key)) !== null) {
            // ⓘ `replayed` — বিলটা আগেই বসেছে; কন্ট্রোলার বিলের পরের অংশ (কোম্পানির বিল, প্রেসক্রিপশন, রিফিল, ছবি) আবার লেখে না (অডিট, ২৪ ডিসেম্বর ২০২৬)
            return $this->result($already, $paid) + ['replayed' => true];
        }

        /*
         * খসড়াটা নিজের লেনদেনে বসে, আর সেখানেই থেমে যায় — ইচ্ছাকৃত।
         *
         * ── কী ভেঙেছিল ─────────────────────────────────────────────
         * আগে তৈরি ও নিশ্চিত করা একই লেনদেনে ছিল। `SalesInvoiceService`
         * ছাড়ের পাহারাটা **ইচ্ছাকৃতভাবে লেনদেনের বাইরে** ডাকে, যাতে
         * ব্যতিক্রম ছুঁড়লেও অনুমোদনের অনুরোধটা থেকে যায় — কোডে মন্তব্য
         * করে কারণটাও লেখা। কিন্তু কাউন্টার ওই দুইটাকে **নিজের** আরেকটা
         * লেনদেনে মুড়ে রাখত, তাই সাবধানতাটা এক স্তর উপরে এসে অকেজো হয়ে
         * যেত: অনুরোধের সারি রোল-ব্যাক, খসড়া বিলও রোল-ব্যাক।
         *
         * ফল ছিল একটা বন্ধ দরজা — ক্যাশিয়ার "ছাড় অনুমোদনের অপেক্ষায়"
         * বার্তা পেতেন, মালিকের তালিকা ফাঁকাই থাকত, আর সীমা ছাড়ানো
         * ছাড়ের বিক্রয়টা কোনোদিন হত না।
         */
        /*
         * ⭐ পয়েন্টে দেওয়া (নমুনার "1,240 পয়েন্ট = ৳124") — টাকাটা সারিগুলোতে ভাগ হয়ে বিলের ছাড়ে যায় ([[CounterOffers::spreadPoints()]]),
         * আর খরচটা খাতায় বসে বিল বসার একই লেনদেনে, নিচে।
         * ⛔ নাম ছাড়া (খুচরা) ক্রেতার পয়েন্ট নেই — কার খাতা থেকে কাটব?
         */
        $points = trim((string) ($data['points'] ?? ''));
        $pointsWorth = '0';

        if ($points !== '' && bccomp($points, '0', 4) > 0) {
            if ((int) $customer->id === (int) $this->settings->get('sales.walkin_customer_id', 0)) {
                throw ValidationException::withMessages(['points' => __('sales::offers.points_need_customer')]);
            }

            $pointsWorth = app(SalesOffers::class)->pointsWorth($points);

            // ⛔ খরচের সীমা — কমপক্ষে কত পয়েন্ট, বিলের সর্বোচ্চ কত % (মালিক, ১৫ ডিসেম্বর ২০২৬)
            $billBeforePoints = '0';
            foreach ($lines as $l) {
                $billBeforePoints = bcadd($billBeforePoints, bcsub(bcmul(Money::of($l['qty'] ?? '0'), Money::of($l['rate'] ?? '0'), 4), Money::of($l['discount'] ?? '0'), 4), 4);
            }
            app(SalesOffers::class)->checkPointsSpend($points, $pointsWorth, $billBeforePoints);
            // ⛔ গ্রাহকের সম্মতি — মোবাইল/ইমেইলের কোড মিলেছে কি না ([[PointsOtp]], মালিক, ১৯ ডিসেম্বর ২০২৬)
            app(PointsOtp::class)->assertAgreed($customer, (int) auth()->id());

            $lines = app(CounterOffers::class)->spreadPoints($pointsWorth, $lines);
        }

        /*
         * ⭐ বান্ডল/কম্বো (Retail, ১৮ ডিসেম্বর ২০২৬) — বাছা বান্ডলের টাকা সারিগুলোতে ভাগ হয়ে সারির ছাড়ে যায় ([[CounterOffers::bundleQuote()]]),
         *   আর অফারের খাতায় বসে বিল বসার একই লেনদেনে, নিচে। ⛔ `bundle_share` কেবল এখান থেকে — পর্দা থেকে আসা কিছু মানা হয় না।
         */
        foreach ($lines as $k => $l) {
            unset($lines[$k]['bundle_share']);
        }
        $bundleQuote = app(CounterOffers::class)->bundleQuote($customer, CompanyContext::branchId(),
            filled($data['warehouse_id'] ?? null) ? (int) $data['warehouse_id'] : null, $lines, $data['bundles'] ?? []);
        if ($bundleQuote['offers'] !== []) {
            $lines = app(CounterOffers::class)->withBundleShares($lines, $bundleQuote);
        }

        $fresh = false;
        $invoice = DB::transaction(function () use ($data, $lines, $customer, $key, &$fresh, $points, $pointsWorth, $bundleQuote, $priced) {
            $head = [
                'customer_id' => $customer->id,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'trx_date' => $data['trx_date'] ?? now()->toDateString(),
                // ⓘ খরচের কারণ (ডেলিভারি, সার্ভিস চার্জ …) — বিলে অন্য কথা না থাকলে সেটাই বিলের কথা
                'narration' => $data['narration'] ?? (filled($data['charge_amount'] ?? null) && filled($data['charge_note'] ?? null) ? (string) $data['charge_note'] : null),
                // ⭐ হাতের বিল পরে তোলা — হাতের নম্বর ([[PosController::manualBill()]])
                'manual_no' => $data['manual_no'] ?? null,
                /*
                 * ⛔ রাউন্ডিং আগে এখানে বসত না — পর্দা গোল মোট দেখাত, খাতায় পয়সাসহ মোট (১৯ ডিসেম্বর ২০২৬ ধরা পড়ল)।
                 * ⓘ সুইচ বন্ধ থাকলে নিয়ন্ত্রক আগেই ০ করে দেয়; সীমা নিয়ন্ত্রকের নিয়মে।
                 */
                // ⛔ ব্রাউজারের অঙ্ক নয় — চালু থাকলে খাতা নিজে কষে ([[SalesInvoiceService::wholeTaka()]]), নিচে মেলানো
                'rounding_amount' => '0',
                // ⭐ খরচ — গ্রাহকের বিলে যোগ, নিজের আয়ের খাতে (সরাসরি বিক্রয়ের "বিলে যোগ ভাড়া"-র একই ঘর)
                'freight_charge' => filled($data['charge_amount'] ?? null) ? (string) $data['charge_amount'] : '0',
            ];

            /*
             * তোলা বিলটা থাকলে সেটাই সম্পূর্ণ হয় — নতুন একটা নয়।
             *
             * ── কী ভেঙেছিল ─────────────────────────────────────────
             * `resume()` কেবল কার্টটা পর্দায় ফিরিয়ে দিত, আর "সম্পূর্ণ"
             * চাপলে কাউন্টার **আরেকটা নতুন খসড়া** বানাত। ফলে প্রতিটা
             * ধরে-রাখা-তারপর-বেচা চক্রে খাতায় একটা মরা খসড়া থেকে যেত,
             * আর তার নম্বরটাও খরচ হয়ে যেত — বিলের তালিকায় ফাঁক।
             *
             * ছাড়ের অনুমোদনেও এটাই লাগে: অনুরোধটা বসে একটা নির্দিষ্ট
             * কাগজের গায়ে। নতুন খসড়া বানালে ম্যানেজারের দেওয়া সম্মতি
             * পুরনো কাগজে পড়ে থাকত, আর নতুনটা আবার অনুমোদন চাইত।
             */
            $resumed = $this->draftToFinish($data['resumed_invoice_id'] ?? null);
            $fresh = $resumed === null;

            $write = fn () => $resumed !== null
                ? ($priced ? $this->invoices->keepPricedLines($resumed, $head) : $this->invoices->update($resumed, $head, $lines))
                : $this->invoices->create($head, $lines);
            $rounds = app(SettingsService::class)->enabled('sales.pos_rounding');
            $invoice = $rounds ? $this->invoices->wholeTaka($write) : $write();

            /*
             * ⛔ পর্দার রাউন্ডিং খাতার হিসাবের ±০.০১-এর বাইরে — পর্দা আর খাতা আলাদা মোট দেখছে (বা কেউ হাতে পাঠিয়েছে):
             *   বিল ফেরে, পুরো লেনদেনসহ (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬)।
             */
            if ($rounds) {
                $asked = trim((string) ($data['rounding_amount'] ?? '0'));
                $asked = $asked === '' ? '0' : $asked;
                $own = (string) $invoice->rounding_amount;
                // ⓘ "1e2"-র মতো লেখা bcmath নেয় না — সাধারণ দশমিক না হলে অমিল
                if (preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', $asked) !== 1 || bccomp(ltrim(bcsub($asked, $own, 4), '-'), '0.01', 4) > 0) {
                    throw ValidationException::withMessages(['rounding_amount' => __('sales::validation.rounding_not_ours', ['ours' => bcadd($own, '0', 2)])]);
                }
            }

            /*
             * চাবিটা বিলের গায়ে বসে, আর ইনডেক্সই আসল পাহারা।
             *
             * উপরে খুঁজে দেখা সাধারণ দুইবার-চাপা সামলায়। কিন্তু দুইটা
             * অনুরোধ কাছাকাছি এলে দুইজনেই খুঁজে কিছু পায় না, আর দুইজনেই
             * বসায় — ওখানে ইউনিক ইনডেক্স দ্বিতীয়টাকে ফিরিয়ে দেয়।
             */
            if ($key !== null) {
                $invoice->forceFill(['idempotency_key' => $key])->save();
            }

            // ⭐ বাসায় পৌঁছানো — চিহ্ন, ঠিকানা, ফোন বিলের গায়ে (রসিদে ছাপা হয়, [[SalesPrintController]] deliver_to)
            if (($data['fulfilment'] ?? 'pickup') === 'delivery') {
                $invoice->forceFill([
                    'fulfilment' => 'delivery',
                    'delivery_address' => trim((string) ($data['delivery_address'] ?? '')),
                    'delivery_phone' => trim((string) ($data['delivery_phone'] ?? '')) ?: null,
                ])->save();
            }

            // ⭐ কাউন্টারে বাছা বিক্রয়কর্মী — পোস্ট করার সময় দায়িত্বের নিয়ম কেবল খালি ঘরই ভরে ([[SalesInvoiceService]] ⓘ sales_person_id === null)
            if (filled($data['sales_person_id'] ?? null)) {
                $invoice->forceFill(['sales_person_id' => (int) $data['sales_person_id']])->save();
            }

            // ⭐ পয়েন্ট খরচ খাতায় — ব্যালান্সের বেশি হলে পুরো বিল ফেরে; সারির ভাগের যোগফল আর খরচের টাকা এক তো?
            if (bccomp($pointsWorth, '0', 4) > 0) {
                $spent = app(SalesOffers::class)->redeemPoints((int) $customer->id, $points, SalesInvoice::drillSourceType(), (int) $invoice->id);

                if (bccomp($spent, $pointsWorth, 4) !== 0) {
                    throw ValidationException::withMessages(['points' => __('sales::offers.changed_while_billing')]);
                }
            }

            // ⭐ বান্ডল অফারের খাতায় — সারির ক্রমে বিলের সারি (কাউন্টারের প্রতিটা সারি একটা বিলের সারি)
            if ($bundleQuote['offers'] !== []) {
                $lineIds = $invoice->lines()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                if (count($lineIds) !== count($lines)) {
                    throw ValidationException::withMessages(['bundles' => __('sales::offers.changed_while_billing')]);
                }
                app(CounterOffers::class)->seatBundles($invoice, $bundleQuote, $lineIds);
            }

            return $invoice;
        });

        /*
         * ছাড়ের পাহারা — কোনো লেনদেনের ভেতরে নয়।
         *
         * এখানে আটকালে খসড়াটা খাতায় থেকে যায় আর অনুরোধটা ম্যানেজারের
         * তালিকায় ওঠে। অনুমোদনের পর ক্যাশিয়ার বিলটা তুলে (`resume`)
         * আবার বেচতে পারেন — কার্ট নতুন করে টাইপ করতে হয় না।
         */
        try {
            $this->invoices->assertDiscountApproved($invoice);
        } catch (ValidationException $blocked) {
            /*
             * ম্যানেজার পাশে দাঁড়িয়ে থাকলে এখানেই মিটে যায়।
             *
             * প্রথম ডাকটাই অনুরোধের সারিটা তৈরি করে — তাই অনুমোদনের
             * আগে ওটা ডাকা লাগেই। ম্যানেজার সম্মতি দিলে দ্বিতীয় ডাকটা
             * নিঃশব্দে পার হয়ে যায়, আর ক্রেতাকে অপেক্ষা করতে হয় না।
             *
             * পরিচয় না দিলে আগের আচরণই — বিলটা খসড়া হয়ে অপেক্ষা করে।
             */
            if (! $this->approveAtCounter($data, $invoice)) {
                /*
                 * ম্যানেজার পাশে নেই — বিলটা কাউন্টারে ঝুলিয়ে রাখা হয়।
                 *
                 * না ঝুলালে খসড়াটা থাকত ঠিকই, কিন্তু কাউন্টারের পর্দায়
                 * তার কোনো চিহ্ন থাকত না — ক্যাশিয়ার ভাবতেন সব হারিয়ে
                 * গেছে আর পুরো কার্ট আবার টাইপ করতেন। ঝুলানো তালিকায়
                 * উঠলে অনুমোদনের পর "তুলুন" চেপেই শেষ করা যায়।
                 */
                // ⭐ পিসগুলোও বিলের সাথে রাখা — অনুমোদনের অপেক্ষায় অন্য কাউন্টার এগুলো বেচতে পারে না (নমুনা v2 অমিল ৩৬)
                $held = $this->serialsOf($lines);
                $this->assertNotHeldElsewhere($lines, (int) $invoice->id);
                $invoice->forceFill(['parked_at' => now(), 'parked_serials' => $held === [] ? null : $held])->save();

                throw $blocked;
            }

            $this->invoices->assertDiscountApproved($invoice);
        }

        try {
            return $this->confirmAndTakeMoney($data, $customer, $paid, $invoice, $lines);
        } catch (ValidationException $refused) {
            /*
             * ⛔ নিশ্চিত আটকালে এই ডাকের নতুন খসড়া থাকে না — Sales অডিট, ১১ অক্টোবর ২০২৬।
             *
             * ⚠️ খসড়া বিল ধারের সীমায় গোনা হয় ([[CreditExposure]])। নগদ গ্রাহককে (সীমা ০) বাকিতে বেচতে গিয়ে
             * আটকালে খসড়াটা থেকে যেত, আর তারপর **পুরো টাকার নগদ বিক্রিও** আটকাত — কাউন্টার বন্ধ, যতক্ষণ না
             * কেউ খুঁজে খসড়াটা মোছে। কার্ট পর্দাতেই থাকে; ক্যাশিয়ার টাকা ঠিক করে আবার চাপেন।
             * ⓘ তুলে আনা (ধরে রাখা) বিল থাকে — ওটা ক্যাশিয়ারের নিজের রাখা কাগজ। চাবিটা মোছা হয়, নাহলে একই
             * চাবিতে আবার চাপলে মোছা সারির সাথে ইউনিক ইনডেক্সে ধাক্কা লাগত।
             */
            if ($fresh) {
                // ⛔ বসানো অফার, কুপন আর পয়েন্ট আগে ফেরে — নাহলে মোছা বিলের নামে বাজেট, কুপনের ব্যবহার আর পয়েন্ট আটকে থাকত
                app(SalesOffers::class)->reverseAll(SalesInvoice::drillSourceType(), (int) $invoice->id);
                // ⓘ হাতের নম্বরও — নাহলে ক্যাশিয়ার একই হাতের বিল আবার তুলতে গেলে "আগেই তোলা" বলত (Apollo রিভিউ, ১৮ ডিসেম্বর ২০২৬)
                $invoice->forceFill(['idempotency_key' => null, 'manual_no' => null])->save();
                $invoice->delete();
            }

            throw $refused;
        }
    }

    /**
     * ⭐ নম্বর-রাখা পণ্যের সারিতে প্রতিটা পিসের নম্বর আছে কি — গোটা সংখ্যা, আর পরিমাণের সমান (মালিক, ১১ ডিসেম্বর ২০২৬;
     *   গ্যাজেট কাউন্টার)।
     *
     * ⛔ আগে কাউন্টারে ফোন বেচলে পিসের খাতা নড়ত না: মজুদ কমত, কিন্তু কোন IMEI গেল কেউ জানত না — ওয়ারেন্টির দাবিতে "এই
     *   নম্বর গুদামে" দেখাত, আর ঐ নম্বরটাই আবার বেচা যেত। ⓘ খসড়া বসার আগে দেখা, যাতে ভুল কার্টে কোনো খসড়া বা নম্বর
     *   খরচ না হয়। কোন পিস — বেচা, QC বাকি, অন্য শাখার — তার পাহারা [[SerialNumberService::issue()]]-এ, তালাসহ।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function assertSerialsCover(array $lines): void
    {
        $tracked = Product::query()
            ->whereIn('id', array_map(fn (array $l) => (int) ($l['product_id'] ?? 0), $lines))
            ->where('track_serial', true)
            ->get()->keyBy('id');

        foreach ($lines as $i => $line) {
            $serials = array_values(array_filter(array_map(fn ($s) => trim((string) $s), (array) ($line['serials'] ?? [])), fn ($s) => $s !== ''));
            $product = $tracked->get((int) ($line['product_id'] ?? 0));

            if ($product === null) {
                if ($serials !== []) {
                    throw ValidationException::withMessages(["lines.{$i}.serials" => __('sales::validation.serials_not_tracked', ['product' => Product::query()->find((int) ($line['product_id'] ?? 0))?->name() ?? ''])]);
                }

                continue;
            }

            $qty = (string) ($line['qty'] ?? '0');

            if (bccomp($qty, (string) (int) $qty, 4) !== 0 || count($serials) !== (int) $qty) {
                throw ValidationException::withMessages(["lines.{$i}.serials" => __('sales::validation.serials_must_match', [
                    'product' => $product->name(), 'qty' => str_contains($qty, '.') ? rtrim(rtrim($qty, '0'), '.') : $qty, 'given' => count($serials),
                ])]);
            }
        }
    }

    /**
     * ⭐ বিল পাকা হওয়ার একই লেনদেনে পিসগুলো বেরোয় — কার কাছে, কোন বিলে, ওয়ারেন্টি কবে থেকে।
     *
     * ⛔ একটা পিস না মিললে (বেচা, QC বাকি, অন্য শাখার) পুরো বিল ফেরে — টাকা নেওয়া হয়নি, খাতায় কিছু বসেনি। ⓘ পিস বিলের
     *   গুদামেরই হতে হয়: অন্য গুদামের তাক থেকে ফোন দিলে মজুদ এক গুদামে কমত, পিস আরেক গুদামের খাতা থেকে বেরোত।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function issueSerials(SalesInvoice $invoice, array $lines, ?Customer $customer): void
    {
        // ⛔ শেষ পাহারা, একই লেনদেনে — পিস আরেকটা রাখা বিলে থাকলে এই বিল পাকা হয় না (নমুনা v2 অমিল ৩৬)
        $this->assertNotHeldElsewhere($lines, (int) $invoice->id);

        $serials = app(SerialNumberService::class);

        foreach ($lines as $line) {
            $numbers = array_values(array_filter(array_map(fn ($s) => trim((string) $s), (array) ($line['serials'] ?? [])), fn ($s) => $s !== ''));

            if ($numbers === []) {
                continue;
            }

            $this->assertUsedPiecePrice($numbers, $line);

            $serials->issue($numbers, [
                'source_type' => SalesInvoice::drillSourceType(),
                'source_id' => $invoice->id,
                'issued_on' => $invoice->trx_date?->toDateString() ?? now()->toDateString(),
                'sold_to' => $customer !== null ? mb_substr($customer->name(), 0, 200) : null,
                'warranty_months' => (int) ($line['warranty_months'] ?? 0),
                'warehouse_id' => $invoice->warehouse_id,
                'product_id' => (int) ($line['product_id'] ?? 0),
            ]);
        }
    }

    /**
     * ⭐ পুরনো যন্ত্র তার নিজের দামে — QC-তে বসানো দাম ([[SerialNumberService::passQc()]]; কোঅর্ডিনেটর, POS তালিকার ৬, ১১ ডিসেম্বর ২০২৬)।
     *
     * ⛔ সারির দাম পিসের দাম না হলে বিল ফেরে — কম দামে দিতে চাইলে ছাড়ের ঘরে, যেখানে ছাড়ের সই খাটে; দাম বদলে দিলে ছাড়টা
     *   কারো চোখে পড়ত না। ⛔ আলাদা দামের পুরনো পিস এক সারিতে নয় — সারির একটাই দাম, তাই কোনটা কত টাকায় গেল বোঝা যেত না।
     *
     * @param  list<string>  $numbers
     * @param  array<string, mixed>  $line
     */
    private function assertUsedPiecePrice(array $numbers, array $line): void
    {
        $prices = [];

        foreach ($numbers as $no) {
            $piece = SerialNumber::query()->numbered($no)->first();

            if ($piece !== null && $piece->item_condition === SerialNumber::USED && $piece->sale_price !== null) {
                $prices[(string) $piece->sale_price] = $no;
            }
        }

        if ($prices === []) {
            return;
        }

        if (count($prices) > 1) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.used_pieces_two_prices')]);
        }

        $price = (string) array_key_first($prices);
        $rate = (string) ($line['rate'] ?? '0');

        if (! is_numeric($rate) || bccomp($rate, $price, 2) !== 0) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.used_piece_price', [
                'no' => $prices[$price], 'price' => Money::format($price),
            ])]);
        }
    }

    /**
     * ⭐ কার্টে বদলানো পিস বিলের অডিটে (মালিক, ১১ ডিসেম্বর ২০২৬; ⋮ → সম্পাদনা → অন্য পিস → আপডেট)।
     *
     * ⓘ বিল পাকা হওয়ার আগে কোনো পিস বেরোয় না, তাই বদলটা কার্টেই — কিন্তু "ভুল বাক্স স্ক্যান করে বদলালাম" খাতায় না থাকলে
     *   কে কোন ফোন সরাল বোঝা যেত না। প্রতিটা বদল (আগের নম্বর → নতুন নম্বর, কারণ) `pos_piece_swapped` হয়ে বিলের গায়ে বসে।
     * ⛔ "নতুন" নম্বর এই বিলের কোনো সারির নম্বরে না থাকলে পুরো বিল ফেরে — খাতার লেখা আর আসলে বেরোনো পিস আলাদা হত।
     * ⓘ বাতিল সারি আলাদা পথে, আগের মতো ([[PosController::logVoided()]])।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function recordCounterEdits(SalesInvoice $invoice, array $data, array $lines): void
    {
        $swaps = array_values((array) ($data['piece_swaps'] ?? []));

        if ($swaps === []) {
            return;
        }

        $audit = app(AuditEngine::class);
        $names = Product::query()
            ->whereIn('id', array_map(fn ($r) => (int) ($r['product_id'] ?? 0), $swaps))
            ->get()->keyBy('id');
        $numbers = fn ($list) => implode(', ', array_values(array_filter(array_map(fn ($s) => trim((string) $s), (array) $list), fn ($s) => $s !== '')));

        $onBill = $invoice->lines()->get()->groupBy('product_id');
        $sold = [];
        foreach ($lines as $line) {
            foreach ((array) ($line['serials'] ?? []) as $s) {
                $sold[] = SerialIdentifier::normalise((string) $s);
            }
        }

        foreach ($swaps as $i => $row) {
            $product = $names->get((int) ($row['product_id'] ?? 0));
            $to = array_map(fn ($s) => SerialIdentifier::normalise((string) $s), (array) ($row['to'] ?? []));

            if ($product === null || ! $onBill->has($product->id) || array_diff($to, $sold) !== []) {
                throw ValidationException::withMessages(["piece_swaps.{$i}.to" => __('sales::validation.swap_not_on_bill')]);
            }

            $audit->recordAction($invoice, 'pos_piece_swapped', mb_substr(__('sales::validation.swap_note', [
                'product' => $product->name(),
                'from' => $numbers($row['from'] ?? []),
                'to' => $numbers($row['to'] ?? []),
                'reason' => trim((string) ($row['reason'] ?? '')) ?: '—',
            ]), 0, 1000));
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     * @return array{invoice: SalesInvoice, change: string}
     */
    private function confirmAndTakeMoney(array $data, ?Customer $customer, string $paid, SalesInvoice $invoice, array $lines = []): array
    {
        return DB::transaction(function () use ($data, $customer, $paid, $invoice, $lines) {
            /*
             * ⛔ গ্রাহকের সারিতে তালা — লেনদেনের **প্রথম** কাজ, ২৭ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ ভিতরের `confirm()` আবার সীমা দেখে তালা দিয়ে
             * ([[CreditExposure::assertRoomLocked()]]), কিন্তু InnoDB লেনদেনের
             * প্রথম সাধারণ পড়ায় ছবি তোলে — তার আগে এখানে কিছু পড়া হলে বকেয়া
             * পুরনো ছবি থেকে আসত। ⭐ তাই তালাটা সবার আগে।
             */
            if ($customer !== null) {
                $this->credit->lockCustomer($customer);
            }

            /*
             * ⚠️ গোনা টাকাটা ধারের সীমার যাচাইয়ে যায় — ৭ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ `$paid` এখানে অনেক আগেই জানা (`paidTotal()`, উপরে), তবু
             * `confirm()`-কে বলা হত না। ⛔ ফলে সীমার যাচাই দেখত বিলের পুরো
             * অঙ্ক, আর **নগদ POS বিক্রিও** সীমার নিচে পড়ত — যদিও সেখানে
             * কারও এক পয়সা ধারও বাড়ে না।
             */
            /*
             * ⭐ বদলের টাকা — বিলের একটা অংশ শোধ করে (১২ ডিসেম্বর ২০২৬; [[TradeInService]])।
             * ⓘ ধারের সীমা তাই দেখে নগদ + বদল: পুরনো ফোন দিয়ে শোধ করা অংশে কারও ধার বাড়ে না।
             */
            $tradeIn = filled($data['trade_in'] ?? null) ? (array) $data['trade_in'] : [];
            $credit = $tradeIn !== [] ? bcadd((string) $tradeIn['price'], '0', 4) : '0.0000';
            // ⭐ গিফট কার্ড — বদলের টাকার মতোই বিলের একটা অংশ শোধ করে (ডেবিট ২১৫১ / ক্রেডিট পাওনা)
            $gift = filled($data['gift_card']['code'] ?? null) ? (array) $data['gift_card'] : [];
            if ($gift !== []) {
                $credit = bcadd($credit, bcadd(trim((string) $gift['amount']), '0', 4), 4);
            }

            $invoice = $this->invoices->confirm($invoice, bcadd($paid, $credit, 4));

            // ⭐ পিসগুলো বেরোল — একই লেনদেনে; একটা না মিললে পুরো বিল ফেরে (১১ ডিসেম্বর ২০২৬)
            $this->issueSerials($invoice, $lines, $customer);

            // ⭐ কার্টে বদলানো পিস — একই লেনদেনে খাতায় (১১ ডিসেম্বর ২০২৬)
            $this->recordCounterEdits($invoice, $data, $lines);

            // ⭐ পুরনো ফোনটা ঢুকল (EX-…), খাতায় বসল — একই লেনদেনে; বিলের বেশি হলে পুরো বিল ফেরে
            if ($tradeIn !== []) {
                app(TradeInService::class)->takeIn($tradeIn, $customer, $invoice);
            }

            // ⭐ কার্ড থেকে কাটা — একই লেনদেনে; ব্যালান্স না থাকলে পুরো বিল ফেরে
            if ($gift !== []) {
                if (bccomp($credit, (string) $invoice->total, 4) > 0) {
                    throw ValidationException::withMessages(['gift_card.amount' => __('pos::gift.over_bill')]);
                }
                app(CounterGiftCards::class)->redeem((string) $gift['code'], (string) $gift['amount'], $customer, $invoice);
            }

            /*
             * ⭐ এই বিলে পয়েন্ট জমা — নামের ক্রেতার, খাটা পয়েন্টের অফার থেকে (নমুনার "এই বিলে পয়েন্ট জমবে")।
             * ⛔ কেবল নিশ্চিত হওয়া বিলে, একই লেনদেনে: আগে খসড়া বসার সময়েই জমত — ছাড়ের সইয়ের অপেক্ষায় ঝুলে থাকা
             *   খসড়াও পয়েন্ট দিত, আর বিল কোনোদিন না হলেও পয়েন্টটা খরচ করা যেত।
             */
            app(CounterOffers::class)->earnOn($invoice);

            // ⓘ টাকায় নেওয়ার অঙ্ক — বিল থেকে বদলের অংশ বাদ
            $total = bcsub((string) $invoice->total, $credit, 4);

            /*
             * ফেরত টাকা — যা দিয়েছেন তার চেয়ে বিল কম হলে।
             *
             * আদায়ে বসে কেবল বিলের সমান বা তার কম, ফেরতটা নয়। ফেরতটা
             * খাতায় বসালে গ্রাহকের নামে এমন জমা দেখাত যা তিনি রাখেননি,
             * আর ক্যাশ টিলে টাকাটা দুইবার গোনা হত।
             */
            $applied = bccomp($paid, $total, 4) > 0 ? $total : $paid;
            $change = bccomp($paid, $total, 4) > 0 ? bcsub($paid, $total, 4) : '0.0000';

            if (bccomp($applied, '0', 4) > 0) {
                $this->takeMoney($data, $invoice, $customer, $applied);
            }

            return [
                'invoice' => $invoice->fresh(['lines']),
                'change' => $change,
            ];
        });
    }

    /**
     * টাকাটা নেওয়া — এক উপায়ে, বা কয়েকটায় ভাগ করে।
     *
     * ── কেন ভাগ করে নেওয়া লাগে ──────────────────────────────────────
     * ২,৩০০ টাকার বিলে ক্রেতা ২,০০০ বিকাশে পাঠিয়ে বাকি ৩০০ নগদে দেন —
     * বাংলাদেশে রোজকার ঘটনা, কারণ বিকাশের ব্যালেন্স গোল অঙ্কে থাকে।
     * এক উপায়ে বাধ্য করলে ক্যাশিয়ার পুরোটা "নগদ" লিখে দিতেন, আর
     * দিনশেষে ড্রয়ারে ২,০০০ কম পড়ত — ঠিক সেই মিথ্যা ঘাটতি, যেটা
     * সারাতেই উপায়ের তালিকাটা বানানো হয়েছিল।
     *
     * ── কেন প্রতিটা ভাগ আলাদা আদায় ──────────────────────────────────
     * একটা আদায়ের একটাই খাত, আর সেটাই ঠিক: ২,০০০ বিকাশের খাতে আর ৩০০
     * নগদের খাতে যাওয়ার কথা। এক সারিতে দুই খাতের টাকা লিখলে খাত ধরে
     * ব্যালেন্স মেলানোর উপায়ই থাকত না।
     *
     * ── পুরনো পথটা ভাঙে না ──────────────────────────────────────────
     * `payments` না এলে আগের মতোই একটা উপায় (বা নগদ)। টিল, ইমপোর্ট,
     * পুরনো পরীক্ষা — সবাই যেভাবে ডাকত সেভাবেই ডাকে।
     *
     * @param  array<string, mixed>  $data
     */
    private function takeMoney(array $data, SalesInvoice $invoice, Customer $customer, string $applied): void
    {
        foreach ($this->split($data, $applied) as $part) {
            if (bccomp($part['amount'], '0', 4) <= 0) {
                continue;
            }

            $method = $part['method'];

            /*
             * ⛔ পদ্ধতির ধরন আর টাকার খাতের ধরন এক — ২৭ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ কাউন্টারের ভাউচারে `instrument`-এ পদ্ধতির **কোড** বসে, তাই
             * ভাউচারের মাধ্যম-পাহারা এই পথে কখনো চলে না। "নগদ" পদ্ধতি বিকাশের
             * খাতে বাঁধা থাকলে ড্রয়ারে কম, বিকাশে বেশি। ⓘ নিয়মটা এক জায়গায়
             * ([[MethodFitsAccount]]); খাত না পেলে আদায়ের সেবাই থামায়।
             */
            $accountId = $method->account_id ?? ($data['account_id'] ?? null);

            if ($method !== null && filled($accountId)) {
                $account = Account::query()->find((int) $accountId);

                if ($account !== null) {
                    app(MethodFitsAccount::class)->assert($account, $method, 'payment_method_id');
                }
            }

            /*
             * ⭐ কাউন্টারের টাকাও রসিদ ভাউচার (RCV-…), আদায় (COL-…) নয় — মালিক, ২০ নভেম্বর ২০২৬ ("ok"): টাকা ঢোকার কাগজ একটাই।
             * ⓘ প্রতিটা ভাগ একটা রসিদ, নিজের খাতে (বিকাশ বিকাশে, নগদ টিলে) — আগের এক-ভাগ-এক-আদায়ের নিয়মই।
             * ⓘ সই বা দ্বিতীয় হাত নেই: কাউন্টারের বিক্রিটাই অনুমোদন — সেবার নিজের পোস্ট (`byHand` নয়)। খাতের নিয়ম, টিলের
             * নিয়ম, রেফারেন্সের পাহারা আগের মতোই খাটে ([[VoucherService::post()]])।
             */
            /*
             * ⭐ কার্ড মেশিন (ECR, মালিক ১২ ডিসেম্বর ২০২৬: "সবভাবেই") — যে হিসাবে মেশিন বাঁধা, সেখানে "কার্ড মেশিনে এল" টাকা কেবল
             *   মেশিনের অনুমোদিত চার্জে, ঠিক এই ভাগের অঙ্কে; রেফারেন্স = মেশিনের অনুমোদন নম্বর ([[CardChargeService::claim()]])।
             * ⛔ চার্জ ছাড়া নয় — "কার্ড না গেলে বিল পাকা হয় না" (নমুনা পর্দা ১০)।
             */
            $cards = app(CardChargeService::class);
            $charge = null;

            $card = $cards->cardModeId();

            if (filled($part['charge']) || ($part['mode'] !== null && $part['mode'] === $card && $cards->requiresCharge($method))) {
                if (! filled($part['charge'])) {
                    throw ValidationException::withMessages(['payments' => __('sales::card_machine.charge_required', [
                        'method' => $method?->name() ?? '',
                    ])]);
                }

                $charge = $cards->claim($part['charge'], $method, $part['amount']);
                $part['reference'] = $charge->approval_code;
                // ⓘ মেশিনের চার্জ মানেই কার্ডে এল — পর্দা অন্য পথ বললেও
                $part['mode'] = $card;
            }

            // ⓘ নম্বরের প্রশ্ন আগে, খাতের পরে — আগের আদায়ের পথের একই ক্রম (কোন ঘরে ত্রুটি আগে দেখায়)
            $reference = $this->reference($method, $part['reference']);

            // ⭐ কার্ড বা MFS — পদ্ধতির clearing খাতে, settlement-এর সইয়ে তবেই ব্যাংকে (মালিকের বিকল্প খ, 13 Dec 2026); কিস্তির চার্জও সেই খাত থেকে
            $moneyAccount = app(CardClearing::class)->accountFor($method) ?? $this->moneyAccountOf($method, $data);
            $trxDate = (string) ($data['trx_date'] ?? $invoice->trx_date?->toDateString() ?? now()->toDateString());
            $plan = $part['emi'];

            $receipt = $this->vouchers->post($this->counterReceipt(
                $invoice,
                $customer,
                $moneyAccount,
                $part['amount'],
                $method,
                $reference,
                $trxDate,
                $part['mode'],
                $plan !== null ? $this->emi->narrationOf($plan) : null,
            ));

            if ($charge !== null) {
                $cards->spend($charge, (int) $receipt->id);
            }

            /*
             * ⭐ কার্ডে কিস্তি — রসিদ পুরো অঙ্কে (উপরে), চার্জ আলাদা খরচ ভাউচারে, একই লেনদেনে ([[CounterEmiService::record()]]):
             *   ব্যাংকের খাতে অঙ্ক − চার্জ, বিলের বাকি ০।
             */
            if ($plan !== null && $method !== null) {
                $this->emi->record($invoice, $receipt, $plan, $method, $moneyAccount, $part['amount'], $trxDate);
            }
        }
    }

    /**
     * ⛔ EMI-ভাগগুলোর যাচাই — বিলের খসড়া বসার আগে, যাতে থামলে কিছুই না বসে ([[CounterEmiService::planFor()]])।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertEmiParts(array $data): void
    {
        $payments = $data['payments'] ?? null;

        if (! is_array($payments)) {
            return;
        }

        foreach ($payments as $payment) {
            if (! is_array($payment) || blank($payment['emi_plan_id'] ?? null)) {
                continue;
            }

            $amount = $this->money($payment['amount'] ?? '0');

            if (bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            $this->emi->planFor($this->paymentMethod($payment['payment_method_id'] ?? null), $payment['emi_plan_id'], $amount);
        }
    }

    /**
     * কাউন্টারের এক ভাগের রসিদ ভাউচার — খসড়া; পোস্ট ডাকনেওয়ালার ([[takeMoney()]])।
     *
     * ⓘ সরাসরি বিক্রয়ের কাউন্টারের রসিদের হুবহু ঘর ([[DirectSaleService::counterVoucher()]]): পক্ষ গ্রাহক, বিলের বিপরীতে
     * (`against_type` = বিক্রয় বিল), উৎস "কাউন্টার" ([[Voucher::ORIGIN_COUNTER]]), শাখা বিলের — ⛔ দুই কাউন্টারের রসিদ দুই
     * রকম হলে রসিদের তালিকা, বিলের বাকি আর দিনের হিসাব একদিন দুই কথা বলত।
     */
    private function counterReceipt(
        SalesInvoice $invoice,
        Customer $customer,
        int $moneyAccount,
        string $amount,
        ?PaymentMethod $method,
        ?string $reference,
        string $trxDate,
        ?int $transferModeId = null,
        ?string $more = null,
    ): Voucher {
        // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা ([[StandardChart::accountFor()]])
        $receivable = StandardChart::accountFor(StandardChart::RECEIVABLE);

        // ⓘ EMI হলে প্ল্যান আর মেয়াদ রসিদেই লেখা ("… · EMI: City Bank কার্ড · ১২ মাস")
        $narration = __('sales::message.pos_narration', ['no' => $invoice->document_no]).($more !== null ? ' · '.$more : '');

        return $this->vouchers->create(
            [
                'type' => Voucher::RECEIPT,
                'trx_date' => $trxDate,
                'branch_id' => $invoice->branch_id,
                'party_type' => 'customer',
                'party_id' => $customer->id,
                'instrument' => $this->instrumentOf($method, $moneyAccount),
                'instrument_no' => $reference,
                // ⭐ কীভাবে এল — পে-বিল, বাংলা QR, ব্যাংক ট্রান্সফার (মালিক, ১২ ডিসেম্বর ২০২৬; [[transferMode()]])
                'transfer_mode_id' => $transferModeId,
                'narration' => $narration,
                'against_type' => SalesInvoice::drillSourceType(),
                'against_id' => $invoice->id,
                'origin' => Voucher::ORIGIN_COUNTER,
            ],
            $this->vouchers->twoLineEntry(Voucher::RECEIPT, (int) $receivable->id, $moneyAccount, $amount, $narration),
        );
    }

    /**
     * টাকা কোন খাতে নামে — পদ্ধতির খাত, নাহলে পাঠানো খাত, নাহলে ক্যাশিয়ারের নিজের টিল (না থাকলে প্রধান টিল)।
     *
     * ⓘ আগের আদায় খাত না পেলে প্রধান টিল ধরত। ⛔ রসিদের পোস্টে নিয়ম আছে — নগদ কেবল নিজের বাক্সে (মালিক, ২১ সেপ্টেম্বর
     * ২০২৬; [[CashTill::mayUse()]]); বাক্স কারও নামে বসলে প্রধান টিল ক্যাশিয়ারের না-ও হতে পারে, তাই আগে তাঁর নিজের টিল।
     * কারও নামে কিছু না বসলে আগের মতোই প্রধান টিল।
     *
     * @param  array<string, mixed>  $data
     */
    private function moneyAccountOf(?PaymentMethod $method, array $data): int
    {
        $accountId = $method->account_id ?? ($data['account_id'] ?? null);

        $accountId = filled($accountId) ? (int) $accountId : $this->tillAccount();

        // ⛔ টাকার খাত ছাড়া রসিদ নয় — মাথা, নিষ্ক্রিয় বা টাকার নয় এমন খাত এখানেই থামে (আগের আদায়ের একই পাহারা)
        app(MoneyAccountRule::class)->assert($accountId, false, $method !== null ? 'payment_method_id' : 'account_id');

        return $accountId;
    }

    /** ক্যাশিয়ারের নিজের সক্রিয় টিলের খাত — না থাকলে প্রধান টিলের */
    private function tillAccount(): int
    {
        $userId = (int) (auth()->id() ?? 0);

        $own = $userId > 0
            ? CashTill::query()->active()->heldBy($userId)->orderByDesc('is_primary')->orderBy('id')->value('account_id')
            : null;

        return (int) ($own ?? $this->tills->ensurePrimaryTill()->account_id);
    }

    /**
     * রসিদের "কোন পথে" — পদ্ধতির কোড (সরাসরি বিক্রয়ের কাউন্টারের মতো); পদ্ধতি না বললে নগদ খাতে "cash"।
     */
    private function instrumentOf(?PaymentMethod $method, int $moneyAccount): ?string
    {
        if ($method !== null) {
            return $method->code;
        }

        return Account::query()->find($moneyAccount)?->isCash() ? 'cash' : null;
    }

    /**
     * কাউন্টারে বিল ধরে ফেরত নেওয়া।
     *
     * ── কেন কাউন্টার থেকেই ─────────────────────────────────────────
     * ক্রেতা দোকানে দাঁড়িয়ে আছেন, হাতে বিল আর মাল। ফেরতের জন্য অফিসের
     * পর্দায় যেতে বললে ক্যাশিয়ার হয় লাইন থামিয়ে রাখেন, নয় "পরে করব"
     * বলে কাগজে টুকে রাখেন — আর ওই কাগজটা রাতে হারায়। মালটা তখন
     * গুদামে ফেরে না, খাতায় বিক্রয়ই থেকে যায়।
     *
     * ── নতুন কোনো নিয়ম এখানে নেই ────────────────────────────────────
     * ভেতরে `SalesReturnService`-ই ডাকা হয়, তাই বিক্রীত পরিমাণের সীমা,
     * স্টকের অঙ্ক, ব্যয়-স্তরে ফেরত, খতিয়ানের দাখিলা — সবই একই কোড।
     * আলাদা করে লিখলে কাউন্টারের ফেরতে ব্যয়-স্তর ফিরত না, আর মাস শেষে
     * মুনাফা বেশি দেখাত।
     *
     * ── টাকা ফেরত ঐচ্ছিক, আর সেটাই বাস্তব ───────────────────────────
     * বাকিতে কেনা মাল ফেরত এলে টাকা যায় না, কেবল পাওনা কমে। নগদে
     * কেনা হলে ড্রয়ার থেকে টাকা ফেরত যায়, আর সেটা একটা পরিশোধ ভাউচার —
     * ছাপা যায়, অডিটে থাকে, আর টিলের গণনায় ধরা পড়ে।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     *                                             ⭐ টাকার পথ তিনটা (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; `refund_mode`): `way` — যে পথে দিয়েছিল সে পথে, অনুমোদনসহ
     *                                             ([[CounterRefunds]]); `credit` — গ্রাহকের জমায় থাকে (ফেরতে পাওনা কমেছে, টাকা যায় না; নামের গ্রাহকই কেবল);
     *                                             `none` — কিছু না। ⓘ পুরনো ফর্মের `refund` = `way`।
     * @return array{return: SalesReturn, refund: ?Voucher, counter_refund: ?CounterRefund}
     */
    public function takeBack(array $data, array $lines): array
    {
        $invoice = $this->soldOn($data['document_no'] ?? '');
        $mode = self::refundMode($data);
        $refunds = app(CounterRefunds::class);
        $me = auth()->user();

        if ($mode === 'credit' && (int) $invoice->customer_id === (int) $this->settings->get('sales.walkin_customer_id', 0)) {
            throw ValidationException::withMessages(['refund_mode' => __('sales::refund.credit_needs_a_name')]);
        }

        // ⛔ পিন লেনদেনের বাইরে দেখা — ভুলের গোনা থেকে যায় ([[CounterPins::verify()]])
        $pinApprover = $mode === 'way' && $me instanceof User
            ? $refunds->checkedApprover($me, $data['approver_id'] ?? null, $data['approver_pin'] ?? null)
            : null;

        return DB::transaction(function () use ($data, $lines, $invoice, $mode, $refunds, $pinApprover) {
            $return = $this->returns->create([
                'customer_id' => $invoice->customer_id,
                'warehouse_id' => $data['warehouse_id'] ?? $invoice->warehouse_id,
                'sales_invoice_id' => $invoice->id,
                'reason_code_id' => $data['reason_code_id'] ?? null,
                'trx_date' => $data['trx_date'] ?? now()->toDateString(),
                'narration' => __('sales::message.pos_return_narration', ['no' => $invoice->document_no]),
            ], $lines);

            $return = $this->returns->confirm($return);

            $refund = null;
            $counterRefund = null;

            if ($mode === 'way' && bccomp((string) $return->total, '0', 4) > 0) {
                // ⛔ কেবল যতটা শোধ বাকির বেশি হয়ে গেছে — বাকির বিলের ফেরতে ড্রয়ার থেকে নগদ নয় ([[refundable()]])
                $amount = $this->refundable($invoice->fresh(), (string) $return->total);
                // ⭐ ক্যাশব্যাক আগেই খরচ হয়ে থাকলে ঘাটতিটা ফেরতের নগদ থেকে — পাওনায় লেখা ডেবিট এতে মেলে ([[GiftCardService::clawback()]])
                $amount = bcsub($amount, app(CounterGiftCards::class)->shortfall('return:'.$return->id), 4);

                if (bccomp($amount, '0', 4) > 0) {
                    // ⭐ পথে পথে, অনুমোদনসহ — ছাড়া না পেলে মালিকের কাছে অনুরোধ, টাকা যায় পরে ([[CounterRefunds::forReturn()]])
                    $counterRefund = $refunds->forReturn($return, $invoice->fresh(), $amount, array_values((array) ($data['refund_parts'] ?? [])), $pinApprover);
                    $first = ((array) $counterRefund->voucher_ids)[0] ?? null;
                    $refund = $first !== null ? Voucher::query()->find((int) $first) : null;
                }
            }

            return ['return' => $return, 'refund' => $refund, 'counter_refund' => $counterRefund];
        });
    }

    /**
     * নম্বর ধরে বিলটা খুঁজে বের করা।
     *
     * খসড়া বা বাতিল বিলের বিপরীতে ফেরত হয় না: খসড়ায় মাল বেরোয়ইনি, আর
     * বাতিলে সেটা ইতিমধ্যে ফেরত ধরা হয়েছে। দুইটার যেকোনোটায় ফেরত নিলে
     * গুদামে এমন মাল ঢুকত যা কোনোদিন বেরোয়নি।
     */
    /**
     * ফেরতের টাকার পথ — `refund_mode` (way · credit · none); না এলে পুরনো `refund` চেক = way।
     *
     * @param  array<string, mixed>  $data
     */
    public static function refundMode(array $data): string
    {
        $mode = (string) ($data['refund_mode'] ?? '');
        if (in_array($mode, ['way', 'credit', 'none'], true)) {
            return $mode;
        }

        return filter_var($data['refund'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'way' : 'none';
    }

    public function soldOn(string $documentNo): SalesInvoice
    {
        $documentNo = trim($documentNo);

        $invoice = $documentNo === '' ? null : SalesInvoice::query()
            ->where('document_no', $documentNo)
            ->posted()
            ->with(['lines.product', 'customer'])
            ->first();

        if ($invoice === null) {
            throw ValidationException::withMessages([
                'document_no' => __('sales::validation.no_such_bill', ['no' => $documentNo]),
            ]);
        }

        return $invoice;
    }

    /**
     * এই লাইন থেকে আগে কত ফেরত গেছে।
     *
     * ক্যাশিয়ারকে জানাতে হয় আর কতটুকু বাকি — না জানালে তিনি পুরোটা
     * টাইপ করতেন আর সেবাটা আটকে দিত, ক্রেতার সামনে দাঁড়িয়ে।
     */
    public function alreadyReturned(SalesInvoiceLine $line): string
    {
        $sum = SalesReturnLine::query()
            ->where('sales_invoice_line_id', $line->id)
            ->whereHas('return', fn ($q) => $q->posted())
            ->sum('qty');

        return Money::quantity((string) ($sum ?: '0'));
    }

    /**
     * ⭐ পুরনো কেনা (BB-…) কাউন্টার থেকে — টাকা ক্যাশিয়ারের নিজের টিল থেকে, ফেরতের টাকার একই টিল ([[tillAccount()]])।
     * ⓘ নিয়ম আর খাতা [[TradeInService::buyBack()]]-এ।
     *
     * ⭐ কাউন্টার থেকে ডাকলে ($photos দেওয়া) নমুনা s4-এর প্রমাণও লাগে — ১২টা যাচাই, NID-র ছবি, টাকার পথ
     *   ([[TradeInService::assertBuyBackEvidence()]]); অন্য ডাকে আগের মতো।
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $photos
     */
    public function buyBack(array $data, ?array $photos = null): TradeIn
    {
        $seller = $this->resolveCustomer($data['customer_id'] ?? null);
        $warehouseId = (int) ($data['warehouse_id'] ?? 0) ?: (int) Warehouse::query()->where('is_default', true)->value('id');

        return app(TradeInService::class)->buyBack(
            (array) ($data['trade_in'] ?? []),
            $seller,
            (int) $this->settings->get('sales.walkin_customer_id', 0),
            $warehouseId,
            $this->tillAccount(),
            $photos,
        );
    }

    /**
     * ড্রয়ার থেকে টাকা ফেরত — একটা পরিশোধ ভাউচার।
     *
     * ── কেন ভাউচার, ঋণাত্মক আদায় নয় ────────────────────────────────
     * ঋণাত্মক একটা আদায় লিখলে "আজ কত আদায় হয়েছে" সংখ্যাটা নীরবে কমে
     * যেত, অথচ ওই টাকাটা কেউ কোনোদিন দেয়ইনি। ভাউচার হলে দুইটা ঘটনা
     * দুইটা কাগজে থাকে — আর ফেরতের কাগজটা ছাপা যায়, যেটা ক্রেতা
     * চাইবেনই।
     */
    /**
     * ফেরতে কতটা নগদ ফেরত যায় — গভীর অডিট, ২৯ সেপ্টেম্বর ২০২৬।
     *
     * ⛔ আগে ফেরতের পুরো অঙ্ক ড্রয়ার থেকে বেরোত, বিলে কত শোধ হয়েছিল না দেখেই — বাকির বিলের মাল
     * ফেরতেও নগদ যেত, আর গ্রাহকের পাওনা আবার বাড়ত। ⭐ এখন কেবল শোধের বাড়তিটুকু: আদায় − (মোট − ফেরত),
     * এই ফেরত সহ ([[SalesInvoice::returnedAmount()]]); শূন্যের নিচে নয়, আর ফেরতের নিজের অঙ্কের বেশি নয়।
     * তাতে খাতার পাওনা আর বিলের বাকি সবসময় মেলে।
     */
    private function refundable(SalesInvoice $invoice, string $returned): string
    {
        $over = bcsub(
            bcadd($invoice->collectedAmount(), $invoice->returnedAmount(), 4),
            (string) $invoice->total,
            4,
        );

        if (bccomp($over, '0', 4) <= 0) {
            return '0.0000';
        }

        return bccomp($over, $returned, 4) < 0 ? $over : $returned;
    }

    /**
     * ক্রেতা মোট কত দিলেন।
     *
     * ভাগ করে দিলে ভাগগুলোর যোগফল; নাহলে `paid` ঘরটাই।
     *
     * @param  array<string, mixed>  $data
     */
    private function paidTotal(array $data): string
    {
        $payments = $data['payments'] ?? null;

        if (! is_array($payments) || $payments === []) {
            return $this->money($data['paid'] ?? '0');
        }

        $sum = '0';

        foreach ($payments as $payment) {
            $sum = bcadd($sum, $this->money($payment['amount'] ?? '0'), 4);
        }

        return $sum;
    }

    /**
     * টাকাটা কীভাবে ভাগ হলো — আর ফেরতটা কোন ভাগ থেকে যায়।
     *
     * ── কেন ভাগগুলোর যোগফল "যা দিলেন"-এর সমান হতে হয় ───────────────
     * বেশি হলে গ্রাহকের নামে এমন জমা বসত যা তিনি দেননি; কম হলে বিলটা
     * আংশিক শোধ দেখাত অথচ ক্যাশিয়ার পুরোটা নিয়েছেন। দুইটাই দিনশেষে
     * ধরা পড়ত, আর তখন কোন বিলে ভুল তা খুঁজে বের করা যেত না।
     *
     * ── ফেরত সবসময় নগদের ভাগ থেকে ──────────────────────────────────
     * ২,৩০০ টাকার বিলে ২,০০০ বিকাশে আর ৫০০ নগদে — ফেরত ২০০। ওই ২০০
     * ড্রয়ার থেকেই যায়, বিকাশ থেকে নয়: বিকাশে পাঠানো টাকা ফেরত দেওয়া
     * যায় না। সমান ভাগে কাটলে বিকাশের খাতে ১,৯১৩ বসত, অথচ ব্যাংকের
     * বিবরণীতে ২,০০০ — আর মাসের শেষে ওই তফাতটা কেউ মেলাতে পারত না।
     *
     * নগদের কোনো ভাগ না থাকলে বেশি টাকা নেওয়াই যায় না, কারণ ফেরত
     * দেওয়ার কিছু নেই।
     *
     * @param  array<string, mixed>  $data
     * @return list<array{method: ?PaymentMethod, amount: string, reference: ?string, mode: ?int, charge: mixed, emi: ?EmiPlan}>
     */
    private function split(array $data, string $applied): array
    {
        $payments = $data['payments'] ?? null;

        if (! is_array($payments) || $payments === []) {
            $method = $this->paymentMethod($data['payment_method_id'] ?? null);

            return [[
                'method' => $method,
                'amount' => $applied,
                'reference' => $data['reference'] ?? null,
                'mode' => $this->transferMode($data['transfer_mode_id'] ?? null, $method, 'transfer_mode_id'),
                'charge' => $data['card_charge_id'] ?? null,
                'emi' => null,
            ]];
        }

        $parts = [];
        $paid = '0';

        foreach ($payments as $payment) {
            $amount = $this->money($payment['amount'] ?? '0');

            // শূন্যের সারি বাদ — পর্দায় একটা খালি ঘর থেকে গেলে সেটা
            // ইচ্ছা নয়, আর শূন্য টাকার আদায় খাতায় একটা অর্থহীন সারি
            if (bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            $method = $this->paymentMethod($payment['payment_method_id'] ?? null);

            $parts[] = [
                'method' => $method,
                'amount' => $amount,
                'reference' => $payment['reference'] ?? null,
                'mode' => $this->transferMode($payment['transfer_mode_id'] ?? null, $method, 'payments'),
                'charge' => $payment['card_charge_id'] ?? null,
                // ⓘ কার্ডে কিস্তি — যাচাই আগেই হয়েছে ([[assertEmiParts()]]); এখানে আবার, কারণ এখান থেকেই খাতায় যায়
                'emi' => $this->emi->planFor($method, $payment['emi_plan_id'] ?? null, $amount),
            ];

            $paid = bcadd($paid, $amount, 4);
        }

        if ($parts === []) {
            throw ValidationException::withMessages(['payments' => __('sales::validation.no_payment_parts')]);
        }

        /*
         * পর্দা যদি নিজে একটা যোগফলও পাঠায়, সেটা মিলতে হবে।
         *
         * ঘরটা না এলে মিলিয়ে দেখার কিছু নেই — যোগফলটা ভাগগুলো থেকেই
         * গোনা হয়েছে। কিন্তু এলে সেটা ক্রেতাকে দেখানো সংখ্যা, আর সেটা
         * নীরবে বদলে দেওয়া চলে না।
         */
        $handed = trim((string) ($data['paid'] ?? ''));

        if ($handed !== '' && bccomp($paid, $this->money($handed), 4) !== 0) {
            throw ValidationException::withMessages([
                'payments' => __('sales::validation.split_does_not_add_up', [
                    'sum' => $paid,
                    'paid' => $this->money($handed),
                ]),
            ]);
        }

        $change = bcsub($paid, $applied, 4);

        if (bccomp($change, '0', 4) <= 0) {
            return $parts;
        }

        return $this->takeChangeFromCash($parts, $change);
    }

    /**
     * ফেরতটা নগদের ভাগ থেকে কেটে নেওয়া।
     *
     * @param  list<array{method: ?PaymentMethod, amount: string, reference: ?string, mode: ?int, charge: mixed, emi: ?EmiPlan}>  $parts
     * @return list<array{method: ?PaymentMethod, amount: string, reference: ?string, mode: ?int, charge: mixed, emi: ?EmiPlan}>
     */
    private function takeChangeFromCash(array $parts, string $change): array
    {
        foreach ($parts as $i => $part) {
            /*
             * উপায় না বলা মানে নগদ — `paymentMethod()` তাই null ফেরায়
             * আর আদায়ের সেবা প্রধান নগদ কাউন্টার বেছে নেয়। সেই
             * ভাগটাও এখানে নগদ হিসেবেই গোনা হয়।
             */
            /*
             * ⭐ নগদ-ধরনের উপায়ও নগদ — খাতহীন `cash` ধরন ([[PaymentMethod::isCashKind()]]; CO, ২০ ডিসেম্বর ২০২৬: নতুন কোম্পানির CASH
             *   খাতহীন বসে, তাই `isCash()` false আর তার ভাগ থেকে ফেরত দেওয়া যেত না — "ফেরত দিতে হলে নগদের ভাগ লাগবে")। ⓘ এমন ভাগের
             *   টাকা ক্যাশিয়ারের টিলে যায় ([[moneyAccountOf()]]), তাই ফেরতও ড্রয়ার থেকে। ⛔ ব্যাংক/MFS/কার্ড আগের মতোই নয়।
             */
            $isCash = $part['method'] === null || $part['method']->isCashKind();

            if (! $isCash || bccomp($part['amount'], $change, 4) < 0) {
                continue;
            }

            $parts[$i]['amount'] = bcsub($part['amount'], $change, 4);

            return $parts;
        }

        throw ValidationException::withMessages([
            'payments' => __('sales::validation.change_needs_cash'),
        ]);
    }

    /**
     * এই চাবিতে আগেই কিছু বিক্রি হয়েছে কি না।
     *
     * খালি চাবিতে খোঁজা হয় না, ইচ্ছাকৃতভাবে: NULL খুঁজলে চাবিহীন
     * প্রথম বিলটাই উঠে আসত, আর টিলের হাতে অন্য কারও রসিদ চলে যেত।
     */
    private function soldUnder(string $key): ?SalesInvoice
    {
        return SalesInvoice::query()->where('idempotency_key', $key)->first();
    }

    /**
     * আগেই বসে যাওয়া বিক্রয়ের উত্তরটা আবার বানানো।
     *
     * ── ফেরত টাকা নতুন করে হিসাব হয়, সংরক্ষিত নয় ────────────────────
     * ক্রেতা যা দিয়েছিলেন সেটা এই অনুরোধেই এসেছে, আর বিলের মোট বিলেই
     * আছে — দুইটা থেকেই ফেরতটা বের হয়। আলাদা করে জমা রাখলে সেটা
     * তৃতীয় একটা সংখ্যা হত যা কোনোদিন যাচাই করা যেত না।
     *
     * @return array{invoice: SalesInvoice, change: string}
     */
    /**
     * পর্দা যে খসড়াটার কথা বলছে — যদি সেটা সত্যিই শেষ করার মতো হয়।
     *
     * নিশ্চিত হওয়া বা বাতিল বিল এখানে ফেরে না; ফিরলে ক্যাশিয়ার একই
     * বিলের টাকা দ্বিতীয়বার নিতেন। কোম্পানির স্কোপ মডেলেই বসানো, তাই
     * অন্য কোম্পানির নম্বর দিলে কিছুই পাওয়া যায় না।
     */
    /**
     * ⭐ তোলা রাখা বিলটার দাম কি অন্য পর্দার ([[\App\Core\Contracts\BillPricedElsewhere]], যেমন বিউটি) — হলে কাউন্টারের কার্ট হুবহু
     *   রাখা সারিগুলোই হতে হবে, আর অফার/কুপন/পয়েন্ট/বান্ডল/খরচ কিছুই নয়; তখন সারি নতুন করে লেখা হয় না
     *   ([[SalesInvoiceService::keepPricedLines()]])।
     * ⚠️ না হলে সারি মুছে নতুন লেখা আগের অফার (বিউটির স্বাগত কুপন) উল্টে দিত, আর ক্যাশিয়ার "অফারে" চিপ চাপলে রেফারেলের %
     *   বা সদস্যের ছাড় দ্বিতীয়বার বসত — পরিকল্পনা ৪৫/৭৯, Abos CO ২০ ডিসেম্বর ২০২৬।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function pricedElsewhere(array $data, array $lines): bool
    {
        $draft = $this->draftToFinish($data['resumed_invoice_id'] ?? null);
        if ($draft === null || app(BillPricedElsewhere::class)->owner((int) $draft->id) === null) {
            return false;
        }

        $refuse = fn () => throw ValidationException::withMessages(['lines' => __('sales::offers.priced_elsewhere', ['no' => $draft->document_no])]);
        $positive = fn (mixed $v): bool => is_numeric($v) && bccomp((string) $v, '0', 4) > 0;

        if ($positive($data['points'] ?? null) || ! empty($data['bundles']) || $positive($data['charge_amount'] ?? null)) {
            $refuse();
        }

        $kept = $draft->lines()->orderBy('line_no')->orderBy('id')->get(['product_id', 'qty', 'rate', 'discount'])->values();
        $lines = array_values($lines);
        if (count($lines) !== $kept->count()) {
            $refuse();
        }
        foreach ($lines as $i => $l) {
            $row = $kept[$i];
            if (! empty($l['offers']) || filled($l['coupon'] ?? null)
                || (int) ($l['product_id'] ?? 0) !== (int) $row->product_id
                || bccomp(Money::of($l['qty'] ?? '0'), (string) $row->qty, 4) !== 0
                || bccomp(Money::of($l['rate'] ?? '0'), (string) $row->rate, 4) !== 0
                || bccomp(Money::of($l['discount'] ?? '0'), (string) ($row->discount ?? '0'), 4) !== 0) {
                $refuse();
            }
        }

        return true;
    }

    private function draftToFinish(mixed $id): ?SalesInvoice
    {
        $id = (int) ($id ?: 0);

        if ($id <= 0) {
            return null;
        }

        /*
         * ⛔ কেবল কাউন্টারে রাখা (`parked_at`) বা এই ক্যাশিয়ারের নিজের বানানো খসড়া — গভীর অডিট, ২৯
         * সেপ্টেম্বর ২০২৬। আগে যেকোনো খসড়া চলত: অফিসের খসড়া বিলও ক্যাশিয়ার তুলে নিয়ে সারি বদলে পাকা করতে
         * পারতেন, বিল বানানোর চাবি ছাড়াই।
         */
        return SalesInvoice::query()
            ->where('status', DocumentStatus::DRAFT)
            ->where(fn ($q) => $q->whereNotNull('parked_at')->orWhere('created_by', auth()->id()))
            ->find($id);
    }

    /**
     * ম্যানেজারের নিজের লগইন এলে ছাড়টা এখানেই অনুমোদন হয়।
     *
     * ফেরত `false` মানে কেউ পরিচয় দেননি — তখন কিছুই বদলায় না আর
     * বিলটা আগের মতোই খসড়া হয়ে অনুমোদনের অপেক্ষা করে। পরিচয় ভুল হলে
     * `CounterApproval` নিজেই বার্তা ছুঁড়ে দেয়, কারণ ভুল পাসওয়ার্ড আর
     * "কেউ দেননি" এক জিনিস নয় — প্রথমটা ক্যাশিয়ারকে জানানো দরকার।
     *
     * @param  array<string, mixed>  $data
     */
    private function approveAtCounter(array $data, SalesInvoice $invoice): bool
    {
        $email = trim((string) ($data['approver_email'] ?? ''));
        $password = (string) ($data['approver_password'] ?? '');

        if ($email === '' || $password === '') {
            return false;
        }

        $approval = $this->counter->pending($invoice, 'discount');

        if ($approval === null) {
            return false;
        }

        $approver = $this->counter->decide(
            $approval,
            $email,
            $password,
            __('sales::validation.approved_at_counter', ['name' => auth()->user()->name ?? '']),
        );

        /*
         * অডিটে বসে বিলের গায়ে, অনুমোদনের সারির পাশাপাশি।
         *
         * সারিটা বলে কে সম্মতি দিলেন। বিলের অডিট বলে **এই কাগজটার সাথে
         * কী ঘটেছিল** — আর বিল ধরে ইতিহাস দেখার সময় মানুষ ওটাই খোলেন।
         */
        $this->audit->recordAction(
            $invoice,
            'discount_approved',
            $approver->name,
        );

        return true;
    }

    private function result(SalesInvoice $invoice, string $paid): array
    {
        $total = (string) $invoice->total;

        return [
            'invoice' => $invoice->load('lines'),
            'change' => bccomp($paid, $total, 4) > 0 ? bcsub($paid, $total, 4) : '0.0000',
        ];
    }

    /**
     * কাউন্টারে যার নামে বিক্রি বসবে।
     *
     * কেউ না বাছলে সেটিংসে বসানো "নগদ গ্রাহক"। সেটাও না থাকলে থেমে যাওয়া
     * হয় — চুপচাপ প্রথম গ্রাহককে ধরে নিলে দিনের সব নগদ বিক্রি কোনো
     * একজন অচেনা মানুষের খাতায় জমা হত।
     */
    private function resolveCustomer(mixed $customerId): Customer
    {
        $id = (int) ($customerId ?: $this->settings->get('sales.walkin_customer_id', 0));

        $customer = $id > 0 ? Customer::query()->find($id) : null;

        /*
         * ⭐ কেউ না বাছলে আর নগদ গ্রাহক বসানো না থাকলে — দোকানের নিজের "Walk-in customer" খুঁজে/বানিয়ে বসানো (মালিক, ২১ ডিসেম্বর ২০২৬ রাত:
         *   MGC-র কাউন্টারে প্রথম বিলই "Control Panel-এ বাছুন" বলে থামল)। ⓘ অচেনা কোনো গ্রাহক নয় — আলাদা নামের নিজের গ্রাহক
         *   ([[WalkInCustomer::ensure()]]); নাম বলে বাছা গ্রাহক না পেলে আগের মতোই থামে।
         */
        if ($customer === null && ! $customerId) {
            $customer = app(WalkInCustomer::class)->ensure();
        }

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => __('sales::validation.no_walkin_customer'),
            ]);
        }

        return $customer;
    }

    /**
     * বাছা উপায়টা — না বাছলে null, আর তখন নগদ ধরা হয়।
     *
     * নিষ্ক্রিয় উপায় বাছা যায় না: কেউ "কার্ড" বন্ধ করে দিলে সেটা আর
     * নতুন বিক্রয়ে আসা উচিত নয়, অথচ পুরনো বিক্রয়গুলোয় থেকে যায়।
     */
    /**
     * ⭐ টাকা কীভাবে এল — পে-বিল/সরাসরি, বাংলা QR, না ব্যাংক ট্রান্সফার (মালিক, ১২ ডিসেম্বর ২০২৬: "প্রত্যেকটা অ্যাকাউন্টে এই
     *   দুইটা জিনিস দিলেই তো হয়ে যায়")। হিসাব একবারই (পদ্ধতি), পথটা কেবল টাকার সাথে লেখা।
     *
     * ⛔ নগদে কোনো পথ নেই — ড্রয়ারের টাকা "বাংলা QR-এ এল" লেখা থাকলে দিনশেষের মেলানো ভুল বলত।
     * ⛔ পথের ধরন বাঁধা থাকলে (`applies_to`) হিসাবের ধরনের সাথে মিলতে হবে — ব্যাংকের হিসাবে "পে-বিল" নেই, বিকাশে "RTGS" নেই।
     * ⓘ না বলা = জানা নেই (null), আগের মতো।
     */
    private function transferMode(mixed $id, ?PaymentMethod $method, string $field): ?int
    {
        if (! filled($id)) {
            return null;
        }

        $mode = TransferMode::query()->active()->find((int) $id);

        if ($mode === null) {
            throw ValidationException::withMessages([$field => __('sales::validation.unknown_transfer_mode')]);
        }

        if ($method === null || $method->isCashKind()) {
            throw ValidationException::withMessages([$field => __('sales::validation.transfer_mode_not_for_cash')]);
        }

        if (filled($mode->applies_to) && $mode->applies_to !== $method->kind) {
            throw ValidationException::withMessages([$field => __('sales::validation.transfer_mode_not_for_kind', [
                'mode' => $mode->name(),
                'method' => $method->name(),
            ])]);
        }

        return (int) $mode->id;
    }

    private function paymentMethod(mixed $id): ?PaymentMethod
    {
        if (blank($id)) {
            return null;
        }

        $method = PaymentMethod::query()->active()->with('account')->find($id);

        if ($method === null) {
            throw ValidationException::withMessages([
                'payment_method_id' => __('sales::validation.unknown_payment_method'),
            ]);
        }

        return $method;
    }

    /**
     * লেনদেনের নম্বর — যে উপায়ে লাগে, কেবল সেখানে।
     *
     * ── কেন প্রতিটাতে নয় ────────────────────────────────────────────
     * নগদের কোনো TrxID নেই। প্রতিটা বিক্রয়ে জোর করে চাইলে ক্যাশিয়ার
     * `0` বসিয়ে এগিয়ে যেতেন, আর বানানো নম্বর কোনো নম্বর না থাকার
     * চেয়ে খারাপ: বিকাশের বিবরণীর সাথে মেলানোর সময় ওটা দেখে সবাই
     * ভাবে মিলে গেছে।
     *
     * ── কেন লাগলে ছাড় নেই ───────────────────────────────────────────
     * বিকাশে নেওয়া টাকা TrxID ছাড়া পরে মেলানোই যায় না। কাউন্টারে
     * ওটা লিখতে দুই সেকেন্ড; মাস শেষে খুঁজতে দুই দিন।
     */
    private function reference(?PaymentMethod $method, mixed $reference): ?string
    {
        $reference = trim((string) ($reference ?? ''));

        if ($method === null || ! $method->needs_reference) {
            return $reference === '' ? null : $reference;
        }

        if ($reference === '') {
            throw ValidationException::withMessages([
                'reference' => __('sales::validation.reference_required', ['method' => $method->name()]),
            ]);
        }

        return $reference;
    }

    private function money(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return '0.0000';
        }

        if (! is_numeric($value) || bccomp($value, '0', 4) < 0) {
            throw ValidationException::withMessages(['paid' => __('sales::validation.negative_amount')]);
        }

        return bcadd($value, '0', 4);
    }

    /**
     * আজ এই কাউন্টারে কত বিক্রি হয়েছে — পর্দার উপরে দেখানোর জন্য।
     *
     * ── কেন এখানে আর গোনা হয় না ─────────────────────────────────────
     * আগে এই পদ্ধতিটা নিজের কোয়েরি চালাত, আর সেটাই একবার হোম পর্দার
     * থেকে আলাদা উত্তর দিয়েছিল: এখানে খসড়াও গোনা হত। ক্রেতা টাকা
     * আনতে গেছেন, বিলটা কাউন্টারে ঝুলছে, অথচ ক্যাশিয়ারের ঘরে ওই
     * টাকাটা যোগ হয়ে বসে আছে — শিফট মেলানোর সময় হাতের নগদ কম পড়ত,
     * আর কেউ বুঝত না কেন।
     *
     * সংজ্ঞাটা এখন `SalesMetrics`-এ, একবার। সংখ্যাটা এখানে কেবল
     * চাওয়া হয়।
     */
    public function todaysTotal(): string
    {
        return SalesMetrics::salesTodayAtMyCounter()->value();
    }
}
