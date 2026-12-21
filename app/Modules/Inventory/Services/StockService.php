<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Services\OpenPeriod;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StorageLocation;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\ReasonCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * মজুদে লেখার একমাত্র পথ।
 *
 * Posting engine যেমন হিসাবের খাতার একমাত্র দরজা, এটাও তেমনি গুদামের।
 * প্রতিটা মডিউল — ক্রয়, বিক্রয়, সমন্বয় — এখান দিয়েই ঢোকে, আর সেই এক
 * দরজার কারণেই স্টকের যোগফল সবসময় চলাচলের সাথে মেলে।
 *
 * চারটা অবস্থার অঙ্ক:
 *
 *     Floor      = যা সত্যিই তাকে আছে
 *       − Reserved   = অনুমোদিত অর্ডারে ধরা
 *       − Hold       = আটকানো, কারণ সহ
 *       = Available  = যা বেচা যাবে
 *
 * Floor থেকে বিয়োগ, কারণ Reserved ও Hold-এর মাল তাকেই আছে — শুধু
 * বেচা যাবে না। আলাদা করে সরিয়ে রাখলে গণনার সময় তাকের সংখ্যা আর
 * খাতার সংখ্যা মিলত না, অথচ কোনো ভুল হয়নি।
 */
final class StockService
{
    public function __construct(private readonly OpenPeriod $period) {}

    /**
     * ⛔ দেখার দেয়াল — শাখা, গুদাম আর হেডারের শাখার গুদাম। মজুদের যাচাই আর লেখার পথে এগুলো নেই, কেবল কোম্পানির দেয়াল
     * (পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬, মজুদ ⚠️৩; [[TheStockChecksSeeTheWholeWarehouseTest]])।
     *
     * ⓘ দেয়াল মানুষের দেখার জন্য, তাকের সত্যির জন্য নয়। আগে প্রতিটা যোগফল দেয়ালসহ: এক গুদামে সীমিত গ্রহণকারী উৎসের
     * আটকানো "০" পেতেন আর বদলি ফিরত; `reverse()` দেখার বাইরের সারি চুপচাপ বাদ দিত — কাগজ বাতিল, মাল নড়েনি।
     * কে কোন গুদামে কাজ করতে পারেন, সেটা দরজার (নীতি আর ফর্মের গুদাম-তালিকা) প্রশ্ন; সেবা গোনে পুরো গুদাম।
     */
    public const VIEW_WALLS = ['user-branch', 'user-warehouse', StockMovement::VIEWED_BRANCH];

    /**
     * চলাচলের সারি — দেয়াল ছাড়া ([[VIEW_WALLS]])। ⓘ `$walled` কেবল "সব গুদাম" দেখানোর প্রশ্নে: গুদাম না বললে
     * মানুষ যা দেখতে পান তার যোগফল — নইলে এক গুদামের কেরানি পুরো কোম্পানির মজুদ দেখতেন।
     */
    private function movements(bool $walled = false): Builder
    {
        return $walled ? StockMovement::query() : StockMovement::query()->withoutGlobalScopes(self::VIEW_WALLS);
    }

    /** সমন্বয়ের উৎস — ড্রিল-ডাউনে চেনা যায়। */
    public const ADJUSTMENT = 'stock_adjustment';

    /** মাল বুঝে নেওয়ার উৎস — Stock Placement। */
    public const PLACEMENT = 'stock_placement';

    /** মাল আটকানো ও ছাড়ার উৎস। */
    public const HOLD = 'stock_hold';

    /** ⭐ কারও জন্য ধরে রাখা মাল — উৎসের নাম (মালিক, MRG, ২০ ডিসেম্বর ২০২৬); লেখে বিক্রয়ের "মজুদ ধরে রাখা", তালিকা কেবল গোনে */
    public const CUSTOMER_HOLD = 'customer_hold';

    /**
     * একটা চলাচল লেখা।
     *
     * সরাসরি StockMovement::create() ডাকা হয় না কোথাও — এখানেই একমাত্র
     * জায়গা, কারণ এখানেই নিয়মগুলো: শূন্য চলাচল নয়, আটকাতে কারণ লাগে,
     * আর তাকে যা নেই তা বের করা যায় না।
     */
    public function move(
        Product $product,
        Warehouse $warehouse,
        string $sourceType,
        int $sourceId,
        string $floor = '0',
        string $reserved = '0',
        string $hold = '0',
        ?ReasonCode $reason = null,
        Carbon|string|null $date = null,
        ?string $documentNo = null,
        ?string $narration = null,
        string $free = '0',
        string $freeReserved = '0',

        /*
         * কোন লট থেকে — ব্যাচ ধরা পণ্যে বাধ্যতামূলক, বাকিতে খালি।
         *
         * চলাচলের সারিতেই বসে, আলাদা কোনো লট-খতিয়ানে নয়। দুইটা রাখলে
         * একদিন দুইটা আলাদা হত, আর তখন রিকলের সময় কোনটা সত্যি তা বলার
         * উপায় থাকত না (Inventory-র ভুল নং ২)।
         */
        ?Batch $batch = null,

        /*
         * এসেছে, কিন্তু কেউ বুঝে নেয়নি — Stock Placement (৪ সেপ্টেম্বর ২০২৬)।
         *
         * ⭐ প্যারামিটারটা **সবার শেষে, ডিফল্ট শূন্য** — তাই বিদ্যমান
         * একটা ডাকও বদলাতে হয়নি। বাইরে থেকে মাল আনে মাত্র দুইটা সেবা
         * ([[PurchaseBillService]], [[PurchaseReceiptService]]); বাকি
         * দশটা ভেতরের মাল নাড়ে, আর তাদের কাছে এই ঘরটার কোনো অর্থ নেই।
         *
         * ⚠️ মালটা এখানে `floor`-এ ঢোকে **না**। তাই
         * `available = floor − reserved − hold` অপরিবর্তিত, আর বসানোর
         * আগে কেউ ওটা বেচতে গেলে `assertEnoughOnFloor()` নিজেই থামায় —
         * নতুন কোনো নিয়ম লেখা লাগেনি।
         */
        string $unplaced = '0',

        /*
         * ফ্রি মালের অপেক্ষা — একই গাড়ি, একই দায়িত্ব।
         *
         * ⓘ আলাদা ঘর, কারণ ফ্রি মালের ভাণ্ডারও আলাদা: বসানোর সময় বলা
         * যেতে হবে কতটা বিক্রির আর কতটা ফ্রি।
         */
        string $unplacedFree = '0',

        /*
         * গুদামের ভিতরে কোথায় — ৫ সেপ্টেম্বর ২০২৬।
         *
         * ⭐ আবারও **সবার শেষে, ডিফল্ট null**, ঠিক `unplaced`-এর মতোই —
         * তাই বিদ্যমান কোনো ডাক বদলাতে হয়নি, আর আজকের প্রতিটা সারির
         * অর্থ অবিকল একই।
         *
         * ⚠️ এই ঘরটা কোনো যোগফলে অংশ নেয় না, ইচ্ছাকৃতভাবে। বিক্রি ও
         * ইস্যুর পথগুলো তাক জিজ্ঞেস করে না, তাই তাক ধরে যোগ করলে
         * সংখ্যাটা **কেবল বাড়ত, কখনো কমত না**। এটা একটা ঘটনার
         * স্মৃতি — "কার্টনটা ঐ তাকে রাখা হয়েছিল" — আর ওটুকুই সৎ।
         */
        ?StorageLocation $location = null,

        /*
         * ⭐ বিক্রি "পাওয়া যায়" থেকে, কেবল তাক থেকে নয় — অডিট গ১১, ৪ অক্টোবর ২০২৬।
         *
         * ── ⛔ কী ভাঙা ছিল ─────────────────────────────────────────────
         * চালান নিশ্চিত হওয়ার সময় নিচের পাহারা দেখত কেবল `floor`। অন্য ডিলারের DO-র জন্য সংরক্ষিত মাল,
         * পরিদর্শনে বাতিল হয়ে আটকানো মাল, স্থানান্তরের ট্রাকে ওঠা মাল — সবই তাকে আছে, তাই কাউন্টার সবই বেচে
         * দিত। ⚠️ ট্রাক পৌঁছালে উৎসের মজুদ ঋণাত্মক, আর বাতিল ওষুধ ডিলারের হাতে।
         *
         * ── ⭐ এখন ─────────────────────────────────────────────────────
         * `true` হলে এই সারি `available = floor − reserved − hold` যতটা কমায়, ততটা সত্যিই পাওয়া যেতে হবে —
         * তালাসহ গুনে, একই লেনদেনে। ⓘ সারিটা নিজে যতটা সংরক্ষণ ছাড়ে (আদেশের ধরা মাল), সেটুকু নিজেই ফেরত দেয়,
         * তাই কেবল তার **বাইরের** পরিমাণটাই মাপা হয়।
         *
         * ⓘ ডিফল্ট `false` — গণনার ঘাটতি, ফেরত, স্থানান্তর আগের মতোই: তাকে যা নেই সেটা ঘাটতি, বিক্রি নয়।
         */
        bool $fromAvailable = false,

        /*
         * ⓘ এই বিক্রিরই নিজের অন্য সংরক্ষণ — `[[source_type, source_id], …]`, যেমন DO-র কড়া আটকানো
         * ([[DeliveryOrderStock]]), যা চালানের পরে একই লেনদেনে ফেরে। ⛔ না গুনলে DO-র নিজের মালই
         * নিজের চালানকে "পাওয়া যায় না" বলত।
         *
         * @var list<array{0: string, 1: int}>
         */
        array $ownReservations = [],
    ): StockMovement {
        /*
         * ⛔ সেবা পণ্যের মাল নেই — তাই চলাচলও নেই (CO সিদ্ধান্ত ক, ১৬ ডিসেম্বর ২০২৬)।
         * ⓘ বিক্রয়ের পথগুলো সেবা লাইন আগেই বাদ দেয়; এই দরজা শেষ পাহারা, যাতে কোনো পথ ভুলে গেলেও খাতায় ভূতুড়ে মজুদ না বসে।
         */
        if ($product->isService()) {
            throw ValidationException::withMessages([
                'product_id' => __('inventory::message.service_has_no_stock', ['name' => $product->code]),
            ]);
        }

        $this->assertSomethingMoves(
            $floor, $reserved, $hold, $free, $freeReserved, $unplaced, $unplacedFree,
        );

        /*
         * বন্ধ মাসে মালও নড়বে না — ১ সেপ্টেম্বর ২০২৬।
         *
         * ── কী ভাঙা ছিল ─────────────────────────────────────────────
         * [[OpenPeriod::assertOpen()]] ডাকা হত কেবল টাকার পথে
         * ([[PostingEngine]], আর তার উপরে দাঁড়ানো সার্ভিসগুলো)। মালের
         * এই দরজাটা তিনটা নিয়ম দেখত — শূন্য চলাচল নয় · তাকে যা নেই তা
         * যাবে না · ফ্রি ভাণ্ডারে যা নেই তা যাবে না — **মাসের তালা
         * দেখত না**, অথচ নিচেই `trx_date` বসিয়ে দিত।
         *
         * বেশিরভাগ পথে ধরা পড়ত না, কারণ বিল-ক্রয়-ফেরত একই
         * `DB::transaction`-এ খতিয়ানেও যায়, আর তালাটা সেখানেই ছুঁড়ত।
         * **যে পথগুলো খতিয়ানে যায় না, সেগুলোই খোলা ছিল:** গুদাম বদল,
         * উৎপাদন, আর মাল আটকানো/ছাড়া।
         *
         * ফল: অগাস্ট বন্ধ করে রিপোর্ট পাঠানোর পরেও অগাস্টের তারিখে
         * একটা গুদাম-বদল ঢোকানো যেত। খাতা স্থির থাকত, মাল নড়ত — আর
         * অগাস্টের স্টক রিপোর্ট পরদিন অন্য সংখ্যা দেখাত।
         *
         * ── কেন কোনো ছাড়ের তালিকা নেই ───────────────────────────────
         * প্রথমে ভেবেছিলাম সংরক্ষণ (`reserved`) ছাড় পাবে আর বাতিলের
         * পথগুলো আটকে যাবে। মেপে দেখা গেল দুইটাই অপ্রয়োজনীয়:
         * **বাতিল ও ফেরতের প্রতিটা ডাক ইতিমধ্যেই `date: now()` পাঠায়**
         * (StockTransfer ২১৩·২৩২·২৮২, SalesOrder ২০১, …), ঠিক যেমন
         * PostingEngine উল্টো এন্ট্রি আজকের তারিখে লেখে। তাই নিয়মটা
         * ব্যতিক্রমহীন রাখা গেল, আর ব্যতিক্রমহীন নিয়মই একমাত্র নিয়ম
         * যেটা ছয় মাস পরও কেউ ভুল বোঝে না।
         *
         * ── জানালাটা এখানে কাকে আটকায় না ────────────────────────────
         * `assertOpen()` মাসের তালার সাথে পেছনের-তারিখের জানালাটাও
         * দেখে, কিন্তু [[OpenPeriod::windowDays()]] লগইন ছাড়া চলা কোড
         * ও `accounts.backdate.override` — দুইটাকেই ছেড়ে দেয়। তাই
         * সিডার, ইমপোর্ট আর খোলা মজুদ আগের মতোই বসে।
         */
        $this->period->assertOpen($date ?? now());

        return DB::transaction(function () use (
            $product, $warehouse, $sourceType, $sourceId,
            $floor, $reserved, $hold, $reason, $date, $documentNo, $narration,
            $free, $freeReserved, $batch, $unplaced, $unplacedFree, $location,
            $fromAvailable, $ownReservations
        ) {
            /*
             * তাকে যা নেই তা বের করা যায় না।
             *
             * লকটা দরকার: দুইজন একই মুহূর্তে শেষ কার্টনটা বেচলে দুইজনেই
             * "আছে" দেখত, আর দুইটা চালান ছাপা হয়ে যেত। নম্বর সিরিজে ঠিক
             * একই সমস্যা, একই সমাধান।
             */
            if (bccomp($floor, '0', 4) < 0) {
                $this->assertEnoughOnFloor($product, $warehouse, $floor);

                // ⭐ লটের নিজের তাকও (Inventory অডিট ম১৭) — পণ্যের মোট থাকলেও লট শূন্যের নিচে নামে না
                if ($batch !== null) {
                    $this->assertEnoughInTheLot($product, $warehouse, $batch, $floor);
                }
            }

            // ⭐ আটকানো ঘর শূন্যের নিচে নামে না (ম১৭) — যতটা আটকে আছে তার বেশি ছাড়া যায় না
            if (bccomp($hold, '0', 4) < 0) {
                $this->assertEnoughHeld($product, $warehouse, $batch, $hold);
            }

            // ⭐ গ১১ — বিক্রি হলে "পাওয়া যায়"-ও, তালাসহ ([[assertEnoughAvailable()]])
            if ($fromAvailable) {
                $this->assertEnoughAvailable($product, $warehouse, $floor, $reserved, $hold, $ownReservations);
            }

            // ফ্রি ভাণ্ডারেও একই নিয়ম — যে ফ্রি মাল নেই তা দেওয়া যায় না।
            // না আটকালে ফ্রি স্টক ঋণাত্মক হয়ে যেত, আর প্রস্তুতকারকের কাছে
            // হিসাব দিতে গিয়ে দেখা যেত আমরা যা পেয়েছি তার চেয়ে বেশি দিয়েছি।
            if (bccomp($free, '0', 4) < 0) {
                $this->assertEnoughFree($product, $warehouse, $free);
            }

            return StockMovement::create([
                'branch_id' => $warehouse->branch_id ?? CompanyContext::branchId(),
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'storage_location_id' => $location?->id,
                'batch_id' => $batch?->id,
                'trx_date' => ($date instanceof Carbon ? $date : Carbon::parse($date ?? now()))->toDateString(),
                'floor_change' => $floor,
                'reserved_change' => $reserved,
                'hold_change' => $hold,
                'free_change' => $free,
                'free_reserved_change' => $freeReserved,
                'unplaced_change' => $unplaced,
                'unplaced_free_change' => $unplacedFree,
                'reason_code_id' => $reason?->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'document_no' => $documentNo,
                'narration' => $narration,
                // ⓘ কর্মী হলে তাঁর id; ডিলার পোর্টালের গ্রাহক হলে null — users-এর FK ভাঙে না (abos-2c, ৩ অক্টোবর ২০২৬)
                'created_by' => Actor::userId(),
            ]);
        });
    }

    /**
     * তাক থেকে মাল বের করা — লট ধরা থাকলে লট বেছে।
     *
     * ── কেন এটা move()-এর পাশে, ভেতরে নয় ────────────────────────────
     * move() একটা সারি লেখে। লট ধরা পণ্যে একটা বিক্রয় কয়টা সারি হবে
     * তা আগে থেকে জানা যায় না — পাঁচটা চাইলে পুরনো লটে তিনটা, পরেরটায়
     * দুইটা, অর্থাৎ দুইটা সারি। move()-কে বহুবচন বানালে বাকি সব
     * ডাকনেওয়ালার কাছেও সেটা ফেরত দিত, অথচ তাদের একটাই সারি।
     *
     * ── কেন track_batch দেখে ─────────────────────────────────────────
     * ডিপোর চাল-ডাল-সাবানে লট নেই, আর কোনোদিন হবেও না। সবাইকে লট দিয়ে
     * বের করতে বললে ওই পণ্যগুলোর প্রতিটা বিক্রয় "লটে যথেষ্ট নেই" বলে
     * ফিরে যেত — একটা ফার্মেসি-সুবিধা চালু করলে গোটা ডিপো বন্ধ।
     *
     * @return list<StockMovement> লট ধরা না থাকলে একটাই সারি
     */
    public function issue(
        Product $product,
        Warehouse $warehouse,
        string $sourceType,
        int $sourceId,
        string $qty,
        string $reserved = '0',
        Carbon|string|null $date = null,
        ?string $documentNo = null,
        ?string $narration = null,
        string $hold = '0',

        /*
         * কেন মালটা বেরোল — সবার শেষে, ডিফল্ট `null`।
         *
         * ⓘ বিক্রয়ে কারণ লাগে না — কাগজটাই কারণ। ⚠️ কিন্তু সমন্বয়ে
         * কারণটাই মূল খবর: নষ্ট হয়েছিল না চুরি গিয়েছিল, আর সেই
         * উত্তরটা খুঁজতে ছয় মাস পরে এই সারিগুলোই পড়া হবে।
         *
         * ⛔ কারণটা **প্রতিটা** সারিতে বসে, প্রথমটায় নয় — ধরা মাল বা
         * আটকানোর অংকের মতো এটা ভাগ করার জিনিস নয়। ⓘ তিন লট জুড়ে
         * একটা ঘাটতি হলে তিন সারির তিনটার কারণই একই, আর দুইটা সারি
         * কারণহীন রেখে দিলে খাতায় তারা অব্যাখ্যাত হয়ে থাকত।
         */
        ?ReasonCode $reason = null,

        /*
         * ⭐ বলা লট — সবার শেষে, ডিফল্ট `null`, আর সেটাই আসল কথা।
         *
         * ── ⓘ কেন ঐচ্ছিক ─────────────────────────────────────────────
         * `null` মানে **আজকের আচরণ, হুবহু**: লট ধরা পণ্যে FEFO চলে
         * ([[BatchAllocator]])। ⚠️ ক্রয়, স্থানান্তর, সমন্বয়, ফেরত —
         * কেউ এই তর্কটা দেয় না, তাই কারো আচরণ এক চুলও বদলায় না।
         *
         * ── ⛔ কেন এটা লাগল ──────────────────────────────────────────
         * মালিকের সিদ্ধান্ত, ২৫ সেপ্টেম্বর ২০২৬: কাউন্টারে লট বাছা
         * **বাধ্যতামূলক**। ⚠️ বাছাইটা এখান পর্যন্ত না পৌঁছালে সে নীরবে
         * হারাত — কাগজে এক লট, গুদাম থেকে যেত অন্যটা, আর পার্থক্যটা
         * ধরা পড়ত কেবল রিকলের দিন।
         *
         * ⓘ লট ধরা **নয়** এমন পণ্যে এটা উপেক্ষিত: ওখানে লট বলে কিছু
         * নেই, আর একটা আইডি জোর করে বসালে চলাচলের সারিটা মিথ্যা বলত।
         */
        ?Batch $batch = null,

        /* ⭐ গ১১ — বিক্রির ডাকে "পাওয়া যায়"-এর পাহারা; অর্থ [[move()]]-এর একই নামের ঘরে */
        bool $fromAvailable = false,
        array $ownReservations = [],
        // ⭐ ঘাটতি লেখা — লট না বললে মেয়াদ পেরোনো লটও, আগে-মেয়াদ আগে (মজুদ ছ১৩; [[BatchAllocator::allocate()]])
        bool $anyLot = false,
    ): array {
        $out = bcmul($qty, '-1', 4);

        if (! $product->track_batch) {
            return [$this->move(
                product: $product,
                warehouse: $warehouse,
                sourceType: $sourceType,
                sourceId: $sourceId,
                floor: $out,
                reserved: $reserved,
                hold: $hold,
                date: $date,
                documentNo: $documentNo,
                narration: $narration,
                reason: $reason,
                fromAvailable: $fromAvailable,
                ownReservations: $ownReservations,
            )];
        }

        /*
         * ⭐ লট বলা থাকলে বাছাই হয় না — বলা লটটাই যায়।
         *
         * ── ⚠️ তবু পাহারাটা এখানেই ────────────────────────────────────
         * ⓘ পর্দা ঐ লট দেখায় বলে ধরে নেওয়া যায় না যে ওখানে মাল আছে:
         * পর্দা আঁকা হয়েছিল কয়েক মিনিট আগে, আর মাঝখানে **অন্য কাউন্টার**
         * পুরোটা নিয়ে যেতে পারে। ⛔ না দেখলে `floor` ঋণাত্মক হত, আর
         * মজুদের সংখ্যাটা এমন একটা মাল দেখাত যা কোনোদিন ছিলই না।
         *
         * ⓘ বার্তাটা [[BatchAllocator]]-এর ঘাটতির বার্তা নয়, আলাদা —
         * ওখানে "সব লট মিলিয়েও যথেষ্ট নেই", এখানে "**এই** লটে নেই"।
         * ⚠️ দুইটা আলাদা কথা, আর করণীয়ও আলাদা।
         */
        if ($batch !== null) {
            /*
             * ⭐ লটের সারিতে তালা, তারপর গোনা — চূড়ান্ত অডিট ⛔৫, ৩০ সেপ্টেম্বর ২০২৬।
             *
             * ── ⛔ কী ভাঙা ছিল ─────────────────────────────────────────
             * এই পাহারাটা লটের মাল গুনত **তালা ছাড়া**। দুই কাউন্টার একই লটে ১০ দেখে দুজনেই ৮ বেচতেন:
             * নিচের [[assertEnoughOnFloor()]] দুজনকে পালা করে চালায় ঠিকই, কিন্তু সে গোনে **গোটা পণ্য** —
             * অন্য লটে মাল থাকলে দুজনকেই ছেড়ে দিত, আর এই লট −৬-এ যেত। ⓘ FEFO-র পথ আগে থেকেই লটে
             * তালা দিত ([[BatchAllocator::candidates()]]); মালিকের সিদ্ধান্তে (২৫ সেপ্টেম্বর) বাছা লটই এখন
             * বিক্রির আসল পথ, আর ফাঁকটা ছিল ঠিক সেখানেই।
             *
             * ── ⚠️ কেন গোনাটাও তালাসহ ───────────────────────────────────
             * সারিতে তালা পড়ার পরও সাধারণ `SUM` লেনদেনের প্রথম পড়ার snapshot দেখতে পারে — দ্বিতীয়জন
             * অপেক্ষা শেষে পুরনো ১০-ই পড়তেন। ⓘ তাই গোনা `FOR UPDATE`-এ, যা সবসময় সর্বশেষ কমিট দেখে
             * (মোটের পাহারার সেই একই কৌশল)। ⓘ লেনদেনটা এখানেই খোলা, যাতে ডাকনেওয়ালা লেনদেনে না থাকলেও
             * তালাটা চলাচলের সারি লেখা পর্যন্ত টেকে; থাকলে এটা তার ভেতরে savepoint হয়।
             */
            return DB::transaction(function () use (
                $product, $warehouse, $sourceType, $sourceId, $qty, $out, $reserved, $hold,
                $date, $documentNo, $narration, $reason, $batch, $fromAvailable, $ownReservations
            ) {
                Batch::query()->withoutGlobalScopes(self::VIEW_WALLS)->whereKey($batch->id)->lockForUpdate()->first();

                /*
                 * ⛔ তাকের মাল — তোলার-অপেক্ষারটা নয় ([[Batch::floorBalance()]]); তালাসহ গোনা।
                 *
                 * ⭐ আর এই লটে যা আটকানো, সেটাও বাদ — অডিট গ২, ৪ অক্টোবর ২০২৬। ⛔ লট A-র ১০টা পরিদর্শনে
                 * বাতিল হয়ে আটকানো থাকলেও এখানে গোনা হত পুরো তাক, আর বাতিল মাল ডিলারের কাছে যেত। ⓘ কেবল যে
                 * আটকানো সারিতে লট লেখা আছে সেটুকু — লট ছাড়া আটকানো পণ্যের মোটে বসে, আর সেটা মাপে [[move()]]।
                 */
                $shelf = $this->lockedLotSum($batch, $warehouse, 'floor_change');
                $have = $this->lockedLotSum($batch, $warehouse, 'floor_change - hold_change');

                if (bccomp($have, $qty, 4) < 0) {
                    // ⭐ গ২ — মাল তাকে আছে, কিন্তু এই লটে আটকানো: কারণটা আলাদা, করণীয়ও আলাদা
                    if (bccomp($shelf, $qty, 4) >= 0) {
                        throw ValidationException::withMessages([
                            'qty' => __('inventory::validation.chosen_lot_held', [
                                'lot' => $batch->batch_no,
                                'available' => rtrim(rtrim($have, '0'), '.') ?: '0',
                                'held' => rtrim(rtrim(bcsub($shelf, $have, 4), '0'), '.'),
                            ]),
                        ]);
                    }

                    /*
                     * ⓘ মাল আছে, কিন্তু এখনো তাকে তোলা হয়নি — কারণটা আলাদা করে বলা হয়
                     * (২৯ সেপ্টেম্বর ২০২৬): নাহলে কাউন্টার ভাবত লট খালি, অথচ করণীয় হলো
                     * আগে তাকে তোলা, অন্য লট বাছা নয়।
                     */
                    $waiting = $this->lockedLotSum($batch, $warehouse, 'unplaced_change');

                    if (bccomp($waiting, '0', 4) > 0) {
                        throw ValidationException::withMessages([
                            'qty' => __('inventory::validation.chosen_lot_not_shelved', [
                                'lot' => $batch->batch_no,
                                'available' => rtrim(rtrim($have, '0'), '.') ?: '0',
                                'waiting' => rtrim(rtrim($waiting, '0'), '.'),
                            ]),
                        ]);
                    }

                    throw ValidationException::withMessages([
                        'qty' => __('inventory::validation.chosen_lot_short', [
                            'lot' => $batch->batch_no,
                            'available' => rtrim(rtrim($have, '0'), '.'),
                        ]),
                    ]);
                }

                return [$this->move(
                    product: $product,
                    warehouse: $warehouse,
                    sourceType: $sourceType,
                    sourceId: $sourceId,
                    floor: $out,
                    reserved: $reserved,
                    hold: $hold,
                    date: $date,
                    documentNo: $documentNo,
                    narration: $narration,
                    reason: $reason,
                    batch: $batch,
                    fromAvailable: $fromAvailable,
                    ownReservations: $ownReservations,
                )];
            });
        }

        $allocation = app(BatchAllocator::class)->allocate(
            $product,
            $warehouse,
            $qty,
            $date === null ? null : ($date instanceof Carbon ? $date : Carbon::parse($date)),
            anyLot: $anyLot,
        );

        $movements = [];

        foreach ($allocation as $index => $slice) {
            /*
             * ধরা মাল ছাড়ার অঙ্কটা প্রথম সারিতেই, ভাগ করে নয়।
             *
             * Reserved লট ধরে রাখা হয় না — ওটা পণ্য ও গুদামের সংখ্যা।
             * প্রতিটা সারিতে ভাগ করে বসালে যোগফল একই থাকত, কিন্তু
             * পড়ার সময় মনে হত লট ধরেও কিছু ধরা আছে, যা মিথ্যা।
             */
            $movements[] = $this->move(
                product: $product,
                warehouse: $warehouse,
                sourceType: $sourceType,
                sourceId: $sourceId,
                floor: bcmul($slice['qty'], '-1', 4),
                reserved: $index === 0 ? $reserved : '0',
                hold: $index === 0 ? $hold : '0',
                date: $date,
                documentNo: $documentNo,
                narration: $narration,
                reason: $reason,
                batch: $slice['batch'],
                fromAvailable: $fromAvailable,
                ownReservations: $ownReservations,
            );
        }

        return $movements;
    }

    /**
     * আগের চলাচলগুলো উল্টে দেওয়া — বাতিল বা ফেরতের সময়।
     *
     * ── কেন লাইন থেকে নতুন করে গোনা হয় না ───────────────────────────
     * বেরোনোর সময় কোন লট থেকে কতটা গেছে সেটা কেবল চলাচলের সারিতেই
     * লেখা আছে। লাইন থেকে আবার গুনলে FEFO আজকের অবস্থা ধরে অন্য লট
     * বাছত — মাল ফিরত সেই লটে যেখান থেকে কখনো বেরোয়ইনি, আর রিকলের
     * খাতা মিথ্যা হয়ে যেত।
     *
     * ── ফ্রি ভাণ্ডারও উল্টায় ────────────────────────────────────────
     * প্রথম লেখায় কেবল `floor_change` উল্টাত। তখন ধরা পড়েনি, কারণ ফ্রি
     * ভাণ্ডারে মাল ঢোকানোর কোনো পথই ছিল না — সারিগুলো সবসময় শূন্য
     * থাকত, আর শূন্য উল্টালে কিছুই বদলায় না।
     *
     * পথটা বসানোর সাথে সাথেই এটা সত্যিকারের বাগ হয়ে উঠত: বাতিল করা
     * বিলের ফ্রি মাল গুদামে থেকে যেত, আর বাতিল করা বিক্রয়ের ফ্রি মাল
     * ফিরত না — প্রস্তুতকারকের কাছে "কত ফ্রি দিলাম" বলার সংখ্যাটাই
     * ভুল হয়ে যেত।
     *
     * @return list<StockMovement>
     */
    public function reverse(
        string $sourceType,
        int $sourceId,
        string $reversedType,
        Carbon|string|null $date = null,
        ?string $narration = null,
        ?callable $reservedFor = null,
    ): array {
        /*
         * ⭐ কেবল যা এখনো ফেরানো হয়নি — ১৯ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ আগে উৎসের **সব** চলাচল তোলা হত। নিশ্চিত ক্রয় বিল সম্পাদনায়
         * (মাল ফেরত → বদলানো → আবার ঢোকানো) দ্বিতীয় সম্পাদনা বা পরে বাতিল
         * করলে প্রথমবার ঢোকানো মালটাও আবার বের হত — মজুদ নীরবে কমত।
         *
         * ⓘ ফেরানোর সারি সবসময় যা ফেরায় তার **পরে** বসে, তাই শেষ ফেরানো
         * সারির id-র পরের চলাচলগুলোই খোলা। প্রথমবার ফেরানো সারি নেই, তাই
         * সব — আগের আচরণ অবিকল। [[PostingEngine::reverse()]]-এর একই নিয়ম।
         */
        $lastReversed = $this->movements()
            ->where('source_type', $reversedType)
            ->where('source_id', $sourceId)
            ->max('id');

        $original = $this->movements()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->when($lastReversed !== null, fn ($q) => $q->where('id', '>', (int) $lastReversed))
            ->with(['product', 'warehouse' => fn ($q) => $q->withoutGlobalScopes(self::VIEW_WALLS), 'batch' => fn ($q) => $q->withoutGlobalScopes(self::VIEW_WALLS)])
            ->get();

        $movements = [];

        foreach ($original as $row) {
            if ($row->product === null || $row->warehouse === null) {
                continue;
            }

            $reserved = $reservedFor === null ? '0' : (string) $reservedFor($row);
            $free = bcmul((string) $row->free_change, '-1', 4);

            /*
             * বসার অপেক্ষায় থাকা মালও ফিরে যায় — Stock Placement।
             *
             * ⚠️ **এটা না থাকলে বাতিল করা ক্রয়ের মাল চিরকাল "বসেনি"
             * ঘরে বসে থাকত।** ক্রয়ের মাল এখন `floor`-এ ঢোকে না, তাই
             * উল্টানোর সারিতে `floor_change` শূন্য — আর নিচের শর্তটা
             * সারিটাকে **পুরোপুরি এড়িয়ে যেত** ("কিছুই নড়েনি")।
             *
             * ফল হত সবচেয়ে খারাপ ধরনের: বিলটা বাতিল, খতিয়ান উল্টে
             * গেছে, অথচ Placement-এর পর্দায় কাগজটা রয়ে গেছে — আর কেউ
             * ওটা বসিয়ে দিলে **বাতিল করা মাল বিক্রয়যোগ্য হয়ে যেত।**
             */
            $unplaced = bcmul((string) $row->unplaced_change, '-1', 4);
            $unplacedFree = bcmul((string) $row->unplaced_free_change, '-1', 4);

            // পুরোপুরি শূন্য সারি উল্টানোর কিছু নেই — move() নিজেই
            // আপত্তি করত ("কিছুই নড়ছে না"), আর সেটা ঠিকই করত
            if (bccomp((string) $row->floor_change, '0', 4) === 0
                && bccomp($reserved, '0', 4) === 0
                && bccomp($free, '0', 4) === 0
                && bccomp($unplaced, '0', 4) === 0
                && bccomp($unplacedFree, '0', 4) === 0) {
                continue;
            }

            $movements[] = $this->move(
                product: $row->product,
                warehouse: $row->warehouse,
                sourceType: $reversedType,
                sourceId: $sourceId,
                floor: bcmul((string) $row->floor_change, '-1', 4),
                reserved: $reserved,
                date: $date,
                documentNo: $row->document_no,
                narration: $narration,
                free: $free,
                batch: $row->batch,
                unplaced: $unplaced,
                unplacedFree: $unplacedFree,
            );
        }

        return $movements;
    }

    /**
     * মাল আটকানো — কারণ সহ।
     *
     * কারণ ছাড়া আটকানো যায় না, আর কারণটা মাস্টার তালিকা থেকে। মুক্ত
     * লেখা হলে "damaged", "Damaged", "ক্ষতিগ্রস্ত" তিন রকম বানানে জমত,
     * আর তখন "কত মাল ক্ষতিগ্রস্ত" প্রশ্নের উত্তর বের করা যেত না।
     *
     * আর সবচেয়ে জরুরি: দাম বাড়ার অপেক্ষায় ধরে রাখা মালও এখানেই বসে,
     * কিন্তু তার কারণ আলাদা — রিপোর্টে দুইটা মিলিয়ে ফেললে মালিককে বলা
     * হত তার মালে সমস্যা, অথচ ওটা তার সিদ্ধান্ত।
     */
    public function hold(
        Product $product,
        Warehouse $warehouse,
        string $qty,
        ReasonCode $reason,
        Carbon|string|null $date = null,
        ?string $narration = null,

        /*
         * ⭐ দুইটা ঐচ্ছিক ঘর — ২৪ সেপ্টেম্বর ২০২৬, গুণমান পরিদর্শনের জন্য।
         *
         * ── ⛔ কেন এগুলো এখানে, আর পরিদর্শনের সেবায় নয় ───────────────
         * [[QualityInspectionService]] প্রথমে সরাসরি [[move()]] ডাকত,
         * কারণ তার লট আর কাগজের নম্বর দুইটাই লাগে। ⚠️ তাতে **উপরের
         * দুইটা পাহারা এড়িয়ে যেত**: কারণটা সত্যিই আটকানোর কারণ কি না,
         * আর যা বেচা যায় তার বেশি আটকানো হচ্ছে কি না।
         *
         * ⛔ দ্বিতীয়টা এড়ানো মানে বিক্রয়যোগ্য মজুদ ঋণাত্মক হয়ে যাওয়া,
         * আর ঋণাত্মক "বিক্রয়যোগ্য" বলে কিছু নেই।
         *
         * ⭐ নিয়মটা দুই জায়গায় লেখার বদলে ঘর দুইটা এখানে যোগ করা হলো —
         * শেষে, ডিফল্ট খালি, তাই আগের একটা ডাকও বদলাতে হয়নি।
         */
        ?Batch $batch = null,
        ?string $documentNo = null,

        /*
         * ⭐ কোন কাগজের আটকানো — অডিট গ৩, ৪ অক্টোবর ২০২৬। ডিফল্ট আগের মতোই `HOLD` আর পণ্যের id।
         * ⓘ পরিদর্শনের অপেক্ষার আটকানো নিজের কাগজের নামে বসে ([[QualityInspectionService::WAITING_SOURCE]]), যাতে
         * রায়ের সময় ঠিক ততটাই ফেরে, আর সাধারণ "ছাড়ো" পর্দা ওটা ছুঁতে না পারে ([[release()]])।
         */
        ?string $sourceType = null,
        ?int $sourceId = null,
    ): StockMovement {
        if (bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'qty' => __('inventory::validation.hold_needs_quantity'),
            ]);
        }

        if ($reason->context !== ReasonCode::HOLD) {
            throw ValidationException::withMessages([
                'reason_code_id' => __('inventory::validation.wrong_reason_context'),
            ]);
        }

        return DB::transaction(function () use (
            $product, $warehouse, $qty, $reason, $date, $narration, $batch, $documentNo, $sourceType, $sourceId
        ) {
            /*
             * যা বেচা যায় তার বেশি আটকানো যায় না — নাহলে Available ঋণাত্মক হয়ে যেত, আর ঋণাত্মক
             * "বিক্রয়যোগ্য" বলে কিছু নেই। ⓘ তালাসহ গোনা (৪ অক্টোবর ২০২৬) — দুই আটকানো একসাথে এলে দুজনেই
             * পুরনো সংখ্যা দেখত।
             */
            $available = (string) $this->movements()
                ->forProduct($product->id)
                ->inWarehouse($warehouse->id)
                ->lockForUpdate()
                ->selectRaw('COALESCE(SUM(floor_change - reserved_change - hold_change), 0) as available')
                ->value('available');

            if (bccomp($qty, $available, 4) > 0) {
                throw ValidationException::withMessages([
                    'qty' => __('inventory::validation.not_enough_available', [
                        'available' => $available,
                    ]),
                ]);
            }

            /*
             * ⭐ লট বলা থাকলে সেই লটেও — অডিট গ২। ⛔ লটে যা নেই তা লটের নামে আটকালে লটের বিক্রয়যোগ্য
             * সংখ্যা ঋণাত্মক হত, আর ছাড়ার দিন অন্য লটের মাল "ফিরত"।
             */
            if ($batch !== null) {
                $inLot = $this->lockedLotSum($batch, $warehouse, 'floor_change - hold_change');

                if (bccomp($qty, $inLot, 4) > 0) {
                    throw ValidationException::withMessages([
                        'qty' => __('inventory::validation.chosen_lot_short', [
                            'lot' => $batch->batch_no,
                            'available' => rtrim(rtrim($inLot, '0'), '.') ?: '0',
                        ]),
                    ]);
                }
            }

            return $this->move(
                product: $product,
                warehouse: $warehouse,
                sourceType: $sourceType ?? self::HOLD,
                sourceId: $sourceId ?? $product->id,
                hold: $qty,
                reason: $reason,
                date: $date,
                documentNo: $documentNo,
                narration: $narration,
                batch: $batch,
            );
        });
    }

    /**
     * আটকানো মাল ছেড়ে দেওয়া — যে কারণে, যে লটে, যে কাগজে আটকানো ছিল, ঠিক সেখান থেকে।
     *
     * ── ⛔ কী ভাঙা ছিল — অডিট গ১, ৪ অক্টোবর ২০২৬ ─────────────────────────
     * সীমাটা ছিল গুদামে পণ্যের **মোট** আটকানো। ফলে "দাম বাড়ার অপেক্ষা" কারণে ছাড়তে গিয়ে আসলে ছাড়া যেত
     * স্থানান্তরের ট্রাকের মাল (`HOLD-TRN`) বা পরিদর্শনে বাতিল মাল (`HOLD-REJ`) — আর পরদিন সেই মাল কাউন্টারে
     * বিক্রি। ⚠️ ট্রাক পৌঁছালে উৎসের মজুদ ঋণাত্মক হত, বাতিল ওষুধ যেত ডিলারের হাতে।
     *
     * ── ⭐ এখন ─────────────────────────────────────────────────────────────
     * সীমা = এই কারণ · এই লট (না বললে লট-ছাড়া সারি) · এই কাগজের (ডিফল্ট `HOLD`) আটকানোর যোগফল, তালাসহ।
     * ⓘ স্থানান্তর আর অপেক্ষমাণ পরিদর্শন নিজের কাগজের নামে আটকায়, তাই এখান দিয়ে ছোঁয়াই যায় না।
     */
    public function release(
        Product $product,
        Warehouse $warehouse,
        string $qty,
        ReasonCode $reason,
        Carbon|string|null $date = null,
        ?Batch $batch = null,
        ?string $sourceType = null,
        ?int $sourceId = null,
    ): StockMovement {
        // ⛔ ছ১ — শূন্য বা ঋণাত্মক "ছাড়" আসলে একটা যাচাইহীন আটকানো হত
        if (! is_numeric($qty) || bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'qty' => __('inventory::validation.release_needs_quantity'),
            ]);
        }

        if ($reason->context !== ReasonCode::HOLD) {
            throw ValidationException::withMessages([
                'reason_code_id' => __('inventory::validation.wrong_reason_context'),
            ]);
        }

        return DB::transaction(function () use ($product, $warehouse, $qty, $reason, $date, $batch, $sourceType, $sourceId) {
            $held = (string) $this->movements()
                ->forProduct($product->id)
                ->inWarehouse($warehouse->id)
                ->where('reason_code_id', $reason->id)
                ->where('source_type', $sourceType ?? self::HOLD)
                ->when($sourceId !== null, fn ($q) => $q->where('source_id', $sourceId))
                ->when($batch === null,
                    fn ($q) => $q->whereNull('batch_id'),
                    fn ($q) => $q->where('batch_id', $batch->id))
                ->lockForUpdate()
                ->selectRaw('COALESCE(SUM(hold_change), 0) as held')
                ->value('held');

            if (bccomp($qty, $held, 4) > 0) {
                throw ValidationException::withMessages([
                    'qty' => __('inventory::validation.not_that_much_held', [
                        'held' => rtrim(rtrim(bccomp($held, '0', 4) > 0 ? $held : '0', '0'), '.') ?: '0',
                    ]),
                ]);
            }

            return $this->move(
                product: $product,
                warehouse: $warehouse,
                sourceType: $sourceType ?? self::HOLD,
                sourceId: $sourceId ?? $product->id,
                hold: bcmul($qty, '-1', 4),
                reason: $reason,
                date: $date,
                batch: $batch,
            );
        });
    }

    /**
     * একটা কাগজ এখনো যতটা সংরক্ষণ ধরে আছে, ঠিক ততটা ছেড়ে দেওয়া — পণ্য·গুদাম ধরে, তালাসহ (অডিট গ১২, ৪ অক্টোবর ২০২৬)।
     *
     * ⓘ হিসাবটা খাতার সারি থেকে, কাগজের আজকের লাইন থেকে নয়: ধরে রাখা বিল ফিরিয়ে এনে লাইন বদলালে লাইন গুনে
     * ছাড়া ভুল পরিমাণ ফেরাত ([[ParkedStockReservation::release()]])। কিছু ধরা না থাকলে কিছুই লেখা হয় না —
     * তাই দুইবার ডাকলেও দ্বিতীয়বার কিছু ফেরে না।
     *
     * @return list<StockMovement>
     */
    public function releaseReservedBy(string $sourceType, int $sourceId, ?string $documentNo = null): array
    {
        return DB::transaction(function () use ($sourceType, $sourceId, $documentNo) {
            $rows = $this->movements()
                ->where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->lockForUpdate()
                ->groupBy('product_id', 'warehouse_id')
                ->selectRaw('product_id, warehouse_id, COALESCE(SUM(reserved_change), 0) as still')
                ->get();

            $movements = [];

            foreach ($rows as $row) {
                $still = (string) $row->still;

                if (bccomp($still, '0', 4) <= 0) {
                    continue;
                }

                $product = Product::query()->find((int) $row->product_id);
                $warehouse = Warehouse::query()->withoutGlobalScopes()->find((int) $row->warehouse_id);

                if ($product === null || $warehouse === null) {
                    continue;
                }

                $movements[] = $this->move(
                    product: $product,
                    warehouse: $warehouse,
                    sourceType: $sourceType,
                    sourceId: $sourceId,
                    reserved: bcmul($still, '-1', 4),
                    date: now(),
                    documentNo: $documentNo,
                );
            }

            return $movements;
        });
    }

    // ── অবস্থাগুলো ─────────────────────────────────────────────────────

    /**
     * ⭐ "বিক্রয়যোগ্য"-এর একটাই সূত্র, চলাচলের প্রতি সারিতে — তাকে − অর্ডারে ধরা − আটকানো − মেয়াদ পেরোনো লটে পড়ে থাকা মাল
     * (পুরো-ERP অডিট, মজুদ M27; fe-র সিদ্ধান্ত (ক), ১০ অক্টোবর ২০২৬; [[TheExpiredLotIsNotForSaleAnywhereTest]])।
     *
     * ⛔ আগে মেয়াদ পেরোনো লট "পাওয়া যায়"-তে গোনা হত, অথচ বেচতে গেলে লট-বাছাই ([[BatchAllocator]]) সেটা নিত না — পর্দা বলত
     * আছে, কাউন্টার বলত নেই। ⓘ মেয়াদ পেরোনো মানে [[Batch::scopeUnexpired()]]-এর উল্টো: মেয়াদের দিন আজকের আগে; সেই লটের
     * তাক − আটকানো বাদ যায় (আটকানোটা আগেই বাদ)। ⓘ সূত্রটা ১৪ জায়গায় হাতে লেখা ছিল; এখন সবাই এটা ডাকে, আর
     * [[NobodyCountsAvailableByHandTest]] নতুন হাতে-লেখা দেখলে লাল হয়। ⓘ আটকানোর তালা-গোনা ইচ্ছা করে পুরনো সূত্রে — মেয়াদি
     * লট আটকানো তো দরকারই। ⭐ বিক্রির তালা-গোনা ([[assertEnoughAvailable()]]) ১৩ অক্টোবর ২০২৬ থেকে এই সূত্রে (fe-র সিদ্ধান্ত)।
     *
     * @param  string  $prefix  চলাচলের টেবিলের নাম-আগে, যেমন `m.`
     */
    public static function availableSql(string $prefix = ''): string
    {
        $day = now()->toDateString();

        /*
         * ⛔ লট-ধরা পণ্যের লট-ছাড়া মাল — লট-বাছাই ([[BatchAllocator]]) সেটা নেয় না, তাই বিক্রয়যোগ্যও নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬:
         *   কাউন্টারের তালিকা "১২০০" দেখাত, বিলে যোগ হত, শেষে "বেচা যাবে না")। ⓘ মেয়াদ পেরোনো লটের মতোই বাদ — তাক − আটকানো।
         */
        return "{$prefix}floor_change - {$prefix}reserved_change - {$prefix}hold_change"
            ." - CASE WHEN {$prefix}batch_id IN (select eb.id from inv_batches eb where eb.expiry_date < '{$day}')"
            ." OR ({$prefix}batch_id IS NULL AND {$prefix}product_id IN (select bp.id from inv_products bp where bp.track_batch = 1))"
            ." THEN {$prefix}floor_change - {$prefix}hold_change ELSE 0 END";
    }

    /**
     * সবগুলো সংখ্যা একসাথে — একটা কোয়েরিতে।
     *
     * আলাদা করে বারবার গুনলে একই পাতায় অনেকগুলো কোয়েরি হত, আর তালিকায়
     * পঞ্চাশ পণ্যে কয়েকশো। তার চেয়েও বড় কথা: আলাদা মুহূর্তে গোনা সংখ্যা
     * একে অন্যের সাথে না-ও মিলতে পারে।
     *
     * বিক্রির মাল আর ফ্রি মাল দুইটা আলাদা ভাণ্ডার, একই ছকে গোনা:
     *
     *     বিক্রয়যোগ্য     = তাকে − অর্ডারে ধরা − আটকানো
     *     ফ্রি পাওয়া যাবে = ফ্রি তাকে − ফ্রি অর্ডারে ধরা
     *
     * ফ্রি মালে "আটকানো" নেই — দাম বাড়ার অপেক্ষায় ফ্রি মাল কেউ ধরে রাখে
     * না, কারণ ওটা বেচাই হয় না।
     *
     * @return array{floor: string, reserved: string, hold: string, available: string, free: string, free_reserved: string, free_available: string, unplaced: string, on_hand: string, unplaced_free: string, free_on_hand: string}
     */
    public function statesFor(Product $product, ?Warehouse $warehouse = null): array
    {
        $row = $this->movements(walled: $warehouse === null)
            ->forProduct($product->id)
            ->inWarehouse($warehouse?->id)
            ->selectRaw('
                COALESCE(SUM(floor_change), 0) as floor,
                COALESCE(SUM(reserved_change), 0) as reserved,
                COALESCE(SUM(hold_change), 0) as hold,
                COALESCE(SUM(free_change), 0) as free,
                COALESCE(SUM(free_reserved_change), 0) as free_reserved,
                COALESCE(SUM(unplaced_change), 0) as unplaced,
                COALESCE(SUM(unplaced_free_change), 0) as unplaced_free,
                COALESCE(SUM('.self::availableSql().'), 0) as available
            ')
            ->first();

        $floor = (string) ($row->floor ?? 0);
        $reserved = (string) ($row->reserved ?? 0);
        $hold = (string) ($row->hold ?? 0);
        $free = (string) ($row->free ?? 0);
        $freeReserved = (string) ($row->free_reserved ?? 0);
        $unplaced = (string) ($row->unplaced ?? 0);
        $unplacedFree = (string) ($row->unplaced_free ?? 0);

        return [
            'floor' => $floor,
            'reserved' => $reserved,
            'hold' => $hold,
            // বিক্রয়যোগ্য = তাকে যা আছে − ধরা − আটকানো − মেয়াদ পেরোনো লট ([[availableSql()]], মজুদ M27)
            'available' => (string) ($row->available ?? 0),

            'free' => $free,
            'free_reserved' => $freeReserved,
            'free_available' => bcsub($free, $freeReserved, 4),

            /*
             * এসেছে, কিন্তু কেউ বুঝে নেয়নি।
             *
             * ⚠️ `available`-এর সূত্রে এটা **নেই, আর থাকবেও না** — সেটাই
             * গোটা নকশার ভিত্তি: বসানো হয়নি এমন মাল বিক্রয়যোগ্য নয়।
             *
             * ⭐ কিন্তু `on_hand` আলাদা কথা — *"গুদামে মোট কত"* প্রশ্নের
             * উত্তরে ওটা ধরতেই হবে। ⓘ না ধরলে গাড়ি থেকে নামা মাল
             * ব্যবস্থায় **উধাও** দেখাত, আর গুদামের লোক বলতেন "মাল তো
             * আছে" — লক্ষণ আর কারণ দুই বিভাগে।
             */
            'unplaced' => $unplaced,
            'on_hand' => bcadd($floor, $unplaced, 4),

            /* ফ্রি মালেরও একই জোড়া — একই গাড়ি, একই দায়িত্ব */
            'unplaced_free' => $unplacedFree,
            'free_on_hand' => bcadd($free, $unplacedFree, 4),
        ];
    }

    /**
     * গোটা ক্যাটালগের অবস্থা — একটা কোয়েরিতে।
     *
     * ── কেন এটা আলাদা করে লাগল ──────────────────────────────────────
     * `statesFor()` একটা পণ্যের জন্য একটা কোয়েরি করে, আর সেটাই ঠিক
     * যখন একটা পণ্যের পাতা খোলা হয়। কিন্তু চার্ট/বাল্ক DO-র শীটে
     * চারশো পণ্য একসাথে বসে — তখন ওটা চারশো কোয়েরি, আর পাতাটা
     * খুলতেই কয়েক সেকেন্ড।
     *
     * আরও একটা কারণ, যেটা গতির চেয়েও বড়: আলাদা আলাদা মুহূর্তে গোনা
     * চারশো সংখ্যা একে অন্যের সাথে না-ও মিলতে পারে। এক কোয়েরিতে
     * গুনলে গোটা শীটটা একই মুহূর্তের ছবি।
     *
     * @return array<int, array{floor: string, reserved: string, hold: string, available: string, free: string, free_reserved: string, free_available: string}>
     */
    public function statesForAll(?Warehouse $warehouse = null): array
    {
        $rows = $this->movements(walled: $warehouse === null)
            ->inWarehouse($warehouse?->id)
            ->groupBy('product_id')
            ->selectRaw('
                product_id,
                COALESCE(SUM(floor_change), 0) as floor,
                COALESCE(SUM(reserved_change), 0) as reserved,
                COALESCE(SUM(hold_change), 0) as hold,
                COALESCE(SUM(free_change), 0) as free,
                COALESCE(SUM(free_reserved_change), 0) as free_reserved,
                COALESCE(SUM(unplaced_change), 0) as unplaced,
                COALESCE(SUM(unplaced_free_change), 0) as unplaced_free,
                COALESCE(SUM('.self::availableSql().'), 0) as available
            ')
            ->get();

        $states = [];

        foreach ($rows as $row) {
            $floor = (string) $row->floor;
            $reserved = (string) $row->reserved;
            $hold = (string) $row->hold;
            $free = (string) $row->free;
            $freeReserved = (string) $row->free_reserved;
            $unplaced = (string) $row->unplaced;
            $unplacedFree = (string) $row->unplaced_free;

            $states[(int) $row->product_id] = [
                'floor' => $floor,
                'reserved' => $reserved,
                'hold' => $hold,
                'available' => (string) $row->available,
                'free' => $free,
                'free_reserved' => $freeReserved,
                'free_available' => bcsub($free, $freeReserved, 4),

                /* statesFor()-এর সাথে হুবহু এক — দুইটা আলাদা হলে একই
                   পণ্য দুই পর্দায় দুই সংখ্যা দেখাত */
                'unplaced' => $unplaced,
                'on_hand' => bcadd($floor, $unplaced, 4),
                'unplaced_free' => $unplacedFree,
                'free_on_hand' => bcadd($free, $unplacedFree, 4),
            ];
        }

        return $states;
    }

    /**
     * মাল বুঝে নেওয়া — `unplaced` থেকে `floor`-এ।
     *
     * ── কেন একটাই সারি, দুইটা নয় ────────────────────────────────────
     * এক চলাচলেই `unplaced` কমে আর `floor` বাড়ে, তাই **মোট কখনো নড়ে
     * না** — এমনকি এক মুহূর্তের জন্যও। দুইটা সারিতে করলে দুইটার মাঝখানে
     * মালটা কোথাও থাকত না, আর ঠিক ওই মুহূর্তে কেউ রিপোর্ট খুললে গুদাম
     * খালি দেখাত।
     *
     * ── আংশিক বসানো ইচ্ছাকৃতভাবে সম্ভব ──────────────────────────────
     * ⚠️ দশ কার্টনের আটটা ঠিক, দুইটা ভাঙা — সবটা একসাথে বসানোর নিয়ম
     * করলে লোকে ভাঙা মালও বসিয়ে দিতেন, কারণ কাজটা এগোতে হবে। বাকি
     * দুইটা `unplaced`-এই থেকে যায়, আর তালিকায় দেখা যায়।
     *
     * ⛔ যা বসেনি তার বেশি বসানো যায় না — নাহলে `unplaced` ঋণাত্মক হয়ে
     * শূন্য থেকে মাল তৈরি হত।
     */
    public function place(
        Product $product,
        Warehouse $warehouse,
        string $qty,

        /*
         * ⚠️ বসানোর সারিটা **মূল কাগজের উৎসেই** লেখা হয়, নিজের নামে নয়।
         *
         * ── কী ভাঙা ছিল, ৪ সেপ্টেম্বর ২০২৬ ─────────────────────────
         * প্রথমে এখানে `sourceType: self::PLACEMENT` বসত। ফলে আসা আর
         * বসানো **দুইটা আলাদা দলে** পড়ত: চালানের দলে `unplaced +১২`,
         * বসানোর দলে `−১২`। যোগফল কাটাকাটি হত না, আর **কাগজটা
         * তালিকা থেকে কোনোদিন সরত না** — যদিও মাল বসে গেছে।
         *
         * ⓘ ধরা পড়েছে ব্রাউজারে পুরোটা চালিয়ে: পণ্যের যোগফল ঠিক
         * (`unplaced=0`), অথচ পর্দায় কাগজটা রয়ে গেছে। কোড পড়ে ধরা
         * পড়ত না, কারণ দুইটা সংখ্যাই আলাদাভাবে সঠিক।
         *
         * ⭐ একই উৎসে লেখায় ড্রিল-ডাউনও ঠিক থাকে: সারিটা যে চালান
         * থেকে এসেছিল, বসানোর সারিটাও সেখানেই নিয়ে যায়।
         */
        string $sourceType,
        int $sourceId,
        Carbon|string|null $date = null,
        ?string $documentNo = null,
        ?Batch $batch = null,

        /*
         * ফ্রি কার্টনও একই সারিতে — কাগজের লাইন ধরে।
         *
         * ⚠️ আলাদা করলে গুদামের লোক একই লাইনের অর্ধেক বসিয়ে চলে যেতে
         * পারতেন, আর বাকি ফ্রি কার্টনটা চিরকাল অপেক্ষায় থাকত।
         */
        string $freeQty = '0',

        /*
         * কোন তাকে রাখা হলো — গুদামে তাক থাকলে।
         *
         * ⚠️ তাকটা **এই গুদামেরই** কি না, সেটা এখানে মেলানো হয়।
         * ⛔ না মেলালে অন্য গুদামের একটা তাকের আইডি পাঠিয়ে দিলে খাতায়
         * এমন একটা সারি বসত যা বলত মালটা এমন জায়গায় আছে যেখানে ওই
         * গুদামের কেউ কোনোদিন যান না — আর ভুলটা ধরা পড়ত কেবল যেদিন
         * কেউ জিনিসটা খুঁজতে যেতেন।
         *
         * ⓘ কন্ট্রোলারেও একই যাচাই থাকবে (ব্যবহারকারী বাংলা বার্তা
         * পান), কিন্তু নিয়মটা এখানেও — সার্ভিসটা সিডার আর ইমপোর্ট
         * থেকেও ডাকা হয়, আর তারা কন্ট্রোলার দিয়ে আসে না।
         */
        ?StorageLocation $location = null,
    ): StockMovement {
        if ($location !== null && (int) $location->warehouse_id !== (int) $warehouse->id) {
            throw ValidationException::withMessages([
                'storage_location_id' => __('inventory::validation.location_not_in_warehouse'),
            ]);
        }

        $wantsPaid = bccomp($qty, '0', 4) > 0;
        $wantsFree = bccomp($freeQty, '0', 4) > 0;

        if (! $wantsPaid && ! $wantsFree) {
            throw ValidationException::withMessages([
                'qty' => __('inventory::validation.nothing_moves'),
            ]);
        }

        /*
         * ⭐ লট — পণ্যের নিজের, আর লট-ধরা পণ্যে বাধ্যতামূলক (অডিট গ১৪, ৪ অক্টোবর ২০২৬)।
         * ⛔ অন্য পণ্যের লট বসিয়ে দিলে সেই লটের মাল বাড়ত যা কোনোদিন আসেনি; লট ছাড়া বসালে লট-ধরা পণ্যের
         * মাল চিরকাল "লট ধরা শুরুর আগের" হয়ে অবিক্রেয় থাকত।
         */
        if ($batch !== null && (int) $batch->product_id !== (int) $product->id) {
            throw ValidationException::withMessages([
                'batch_id' => __('inventory::validation.lot_of_another_product', [
                    'lot' => $batch->batch_no,
                    'product' => $product->name(),
                ]),
            ]);
        }

        if ($batch === null && $product->track_batch) {
            throw ValidationException::withMessages([
                'batch_id' => __('inventory::validation.place_needs_lot', ['product' => $product->name()]),
            ]);
        }

        /*
         * ⭐ ফ্রি মাল নিজের উৎস-নামে অপেক্ষা করে (`…:free`) — ৪ অক্টোবর ২০২৬, af-এর ধরা।
         * ⛔ কাগজ·লটের দল-সীমা (অডিট গ১৪) আসার পর মূল উৎস-নামে এক চাপে টাকার মাল আর ফ্রি দুইটা বসাতে গেলে ফ্রির
         * অপেক্ষা ০ দেখাত ("বাকি আছে ০") — কারণ ফ্রি বসে আছে `purchase_bill:free`-এ। পর্দা আগে থেকেই দুই চাপে বসায়
         * ([[StockPlacementController]]); অন্য ডাকনেওয়ালারা (পরীক্ষা, ইমপোর্ট) এক চাপে ডাকে।
         * ⭐ তাই এখানেই ভাগ: ফ্রির অংশটা `…:free` দলে, টাকার অংশ নিজের দলে — দুই দলই তাদের নিজের সারি পায়, আর
         * কাগজটা অপেক্ষার তালিকা থেকে ঠিকঠাক সরে।
         */
        if ($wantsFree && ! str_contains($sourceType, ':free')
            && $this->waitingFreeUnder($product, $warehouse, $sourceType.':free', $sourceId, $batch)) {
            // ⓘ এক লেনদেনে — অর্ধেক বসানো কাগজ কখনো থাকে না
            return DB::transaction(function () use ($product, $warehouse, $qty, $sourceType, $sourceId, $date, $documentNo, $batch, $freeQty, $location, $wantsPaid) {
                $paid = $wantsPaid
                    ? $this->place($product, $warehouse, $qty, $sourceType, $sourceId, $date, $documentNo, $batch, '0', $location)
                    : null;

                $free = $this->place($product, $warehouse, '0', $sourceType.':free', $sourceId, $date, $documentNo, $batch, $freeQty, $location);

                return $paid ?? $free;
            });
        }

        return DB::transaction(function () use (
            $product, $warehouse, $qty, $sourceType, $sourceId, $date, $documentNo, $batch, $freeQty, $location,
            $wantsPaid, $wantsFree
        ) {
            /*
             * ⛔ কতটা বসানো যায় — এই কাগজের, এই লটের অপেক্ষা থেকে, তালাসহ (অডিট গ১৪)।
             *
             * ── কী ভাঙা ছিল ─────────────────────────────────────────────
             * সীমা ছিল গুদামে পণ্যের **মোট** অপেক্ষা, তালা ছাড়া। দুইটা বিলের মাল অপেক্ষায় থাকলে একটা বিলেই
             * দুইটার যোগফল বসানো যেত — এক লটে বেশি উঠত, অন্য বিল চিরকাল অপেক্ষায়; আর দুজন একসাথে বসালে
             * দুজনেই পুরোটা দেখতেন, অপেক্ষা ঋণাত্মক হত, শূন্য থেকে মাল জন্মাত।
             *
             * ⭐ এখন দুইটা সীমার ছোটটা: কাগজ·পণ্য·গুদাম·লটের দল ([[StockPlacementController::waiting()]]-এর
             * হুবহু দল — বাতিলের `…:cancel` সারিসহ), আর পণ্যের মোট (ক্রয় ফেরত অপেক্ষার ঘর থেকে নিলে নিজের
             * কাগজের নামে নেয়, দলে নয় — মোটটা সেটা ধরে)। ⓘ দুইটাই `FOR UPDATE`।
             */
            $group = $this->movements()
                ->forProduct($product->id)
                ->inWarehouse($warehouse->id)
                ->whereIn('source_type', [$sourceType, $sourceType.':cancel'])
                ->where('source_id', $sourceId)
                ->when($batch === null,
                    fn ($q) => $q->whereNull('batch_id'),
                    fn ($q) => $q->where('batch_id', $batch->id))
                ->lockForUpdate()
                ->selectRaw('COALESCE(SUM(unplaced_change), 0) as unplaced, COALESCE(SUM(unplaced_free_change), 0) as unplaced_free')
                ->first();

            $whole = $this->movements()
                ->forProduct($product->id)
                ->inWarehouse($warehouse->id)
                ->lockForUpdate()
                ->selectRaw('COALESCE(SUM(unplaced_change), 0) as unplaced, COALESCE(SUM(unplaced_free_change), 0) as unplaced_free')
                ->first();

            $waiting = $this->smaller((string) ($group->unplaced ?? '0'), (string) ($whole->unplaced ?? '0'));
            $waitingFree = $this->smaller((string) ($group->unplaced_free ?? '0'), (string) ($whole->unplaced_free ?? '0'));

            if (bccomp($qty, $waiting, 4) > 0) {
                throw ValidationException::withMessages([
                    'qty' => __('inventory::validation.more_than_unplaced', [
                        'waiting' => $waiting,
                    ]),
                ]);
            }

            if (bccomp($freeQty, $waitingFree, 4) > 0) {
                throw ValidationException::withMessages([
                    'free_qty' => __('inventory::validation.more_than_unplaced', [
                        'waiting' => $waitingFree,
                    ]),
                ]);
            }

            $movement = $this->move(
                product: $product,
                warehouse: $warehouse,
                sourceType: $sourceType,
                sourceId: $sourceId,
                narration: __('inventory::message.placed_narration'),
                floor: $wantsPaid ? $qty : '0',
                date: $date,
                documentNo: $documentNo,
                free: $wantsFree ? $freeQty : '0',
                batch: $batch,
                unplaced: $wantsPaid ? bcmul($qty, '-1', 4) : '0',
                unplacedFree: $wantsFree ? bcmul($freeQty, '-1', 4) : '0',
                location: $location,
            );

            /*
             * ⭐ পরিদর্শনের অপেক্ষার মাল তাকে উঠলেও বিক্রয়যোগ্য নয় — অডিট গ৩, ৪ অক্টোবর ২০২৬।
             * ⓘ গ্রহণে মাল অপেক্ষার ঘরে নামে, তাই কাগজ খোলার দিন আটকানোর মতো কিছু তাকে থাকে না; তাকে ওঠার এই
             * মুহূর্তেই, একই লেনদেনে, খোলা পরিদর্শন তার অংশটা আটকায় ([[QualityInspectionService::holdWhileWaiting()]])।
             */
            if ($wantsPaid) {
                app(QualityInspectionService::class)->holdPlacedGoods($sourceType, $sourceId, $product, $warehouse, $batch);
            }

            return $movement;
        });
    }

    /** দুই অঙ্কের ছোটটা — শূন্যের নিচে নয়। */
    /** ফ্রির নিজের দলে (`…:free`) কিছু অপেক্ষায় আছে কি না — [[place()]]-এর ভাগের প্রশ্ন */
    private function waitingFreeUnder(Product $product, Warehouse $warehouse, string $sourceType, int $sourceId, ?Batch $batch): bool
    {
        $waiting = $this->movements()
            ->forProduct($product->id)
            ->inWarehouse($warehouse->id)
            ->whereIn('source_type', [$sourceType, $sourceType.':cancel'])
            ->where('source_id', $sourceId)
            ->when($batch === null,
                fn ($q) => $q->whereNull('batch_id'),
                fn ($q) => $q->where('batch_id', $batch->id))
            ->sum('unplaced_free_change');

        return bccomp((string) $waiting, '0', 4) > 0;
    }

    private function smaller(string $a, string $b): string
    {
        $min = bccomp($a, $b, 4) <= 0 ? $a : $b;

        return bccomp($min, '0', 4) > 0 ? bcadd($min, '0', 4) : '0.0000';
    }

    /**
     * একটা কাগজ এ পর্যন্ত মাল কোথা থেকে কতটা নিয়েছে — পণ্য ধরে।
     *
     * ── কেন এটা লাগল, ৫ সেপ্টেম্বর ২০২৬ ─────────────────────────────
     * ক্রয়-ফেরত এখন **আগে অপেক্ষার ঘর, তারপর তাক** থেকে নেয় (কার্টন
     * না খুলে ফেরত দেওয়াটাই স্বাভাবিক)। ⚠️ তাই বাতিল করার সময় ভাগটা
     * আন্দাজ করা চলে না — দশটার ছয়টা অপেক্ষার ঘর থেকে গেলে ছয়টা
     * সেখানেই ফিরতে হবে।
     *
     * ⛔ সবটা `floor`-এ ফেরালে বাতিল করাটা নীরবে একটা **বসানোর কাজ**
     * হয়ে যেত, আর "বসানোর আগে বিক্রি নয়" নিয়মটা একটা বাতিল দিয়ে পাশ
     * কাটানো যেত।
     *
     * ⓘ কাগজের নিজের সারিগুলোই সত্য — কোনো নতুন কলাম লাগেনি।
     *
     * @return array<int, array{floor: string, unplaced: string, free: string, unplaced_free: string}>
     */
    public function netBySource(string $sourceType, int $sourceId): array
    {
        $rows = $this->movements()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->groupBy('product_id')
            ->selectRaw('product_id')
            ->selectRaw('COALESCE(SUM(floor_change), 0) as floor')
            ->selectRaw('COALESCE(SUM(unplaced_change), 0) as unplaced')
            ->selectRaw('COALESCE(SUM(free_change), 0) as free')
            ->selectRaw('COALESCE(SUM(unplaced_free_change), 0) as unplaced_free')
            ->get();

        $net = [];

        foreach ($rows as $row) {
            $net[(int) $row->product_id] = [
                'floor' => (string) $row->floor,
                'unplaced' => (string) $row->unplaced,
                'free' => (string) $row->free,
                'unplaced_free' => (string) $row->unplaced_free,
            ];
        }

        return $net;
    }

    /** কত মাল বুঝে নেওয়ার অপেক্ষায় — গুদাম ধরে, বা সব গুদামে। */
    public function unplacedQty(Product $product, ?Warehouse $warehouse = null): string
    {
        return $this->statesFor($product, $warehouse)['unplaced'];
    }

    /** তাকে থাকা ফ্রি মাল — বিক্রির মজুদের সাথে মেশে না। */
    public function freeQty(Product $product, ?Warehouse $warehouse = null): string
    {
        return $this->statesFor($product, $warehouse)['free'];
    }

    /** যত ফ্রি মাল সত্যিই দেওয়া যাবে। */
    public function freeAvailableQty(Product $product, ?Warehouse $warehouse = null): string
    {
        return $this->statesFor($product, $warehouse)['free_available'];
    }

    public function floorQty(Product $product, ?Warehouse $warehouse = null): string
    {
        return $this->statesFor($product, $warehouse)['floor'];
    }

    public function holdQty(Product $product, ?Warehouse $warehouse = null): string
    {
        return $this->statesFor($product, $warehouse)['hold'];
    }

    /** অর্ডারে ধরা পরিমাণ — Sales মডিউল এটাই লেখে ও পড়ে। */
    public function reservedQty(Product $product, ?Warehouse $warehouse = null): string
    {
        return $this->statesFor($product, $warehouse)['reserved'];
    }

    public function availableQty(Product $product, ?Warehouse $warehouse = null): string
    {
        return $this->statesFor($product, $warehouse)['available'];
    }

    /**
     * ⭐ বিক্রয়যোগ্য পরিমাণ — তালাসহ, সর্বশেষ কমিট ধরে (সার্ভিসের যন্ত্রাংশ ধরা, ১৮ ডিসেম্বর ২০২৬)।
     *
     * ⛔ [[availableQty()]] তালা ছাড়া পড়ে: দুই কাজ একই মুহূর্তে শেষ মালটা পড়ে দুজনেই ধরে নিত।
     * ⓘ লেনদেনের ভেতর থেকে ডাকতে হবে — সূত্র [[assertEnoughAvailable()]]-এর মতোই।
     */
    public function lockedAvailableQty(Product $product, Warehouse $warehouse): string
    {
        return (string) $this->movements()
            ->forProduct($product->id)
            ->inWarehouse($warehouse->id)
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM('.self::availableSql().'), 0) as available')
            ->value('available');
    }

    // ── নিয়ম ───────────────────────────────────────────────────────────

    private function assertSomethingMoves(
        string $floor,
        string $reserved,
        string $hold,
        string $free = '0',
        string $freeReserved = '0',
        string $unplaced = '0',
        string $unplacedFree = '0',
    ): void {
        $allZero = bccomp($floor, '0', 4) === 0
            && bccomp($reserved, '0', 4) === 0
            && bccomp($hold, '0', 4) === 0
            && bccomp($free, '0', 4) === 0
            && bccomp($freeReserved, '0', 4) === 0
            /* শেষ দুইটা ঘর না গুনলে কেবল-unplaced চলাচল "কিছুই নড়েনি"
               বলে ফিরে যেত — অর্থাৎ মাল আসার পথটাই বন্ধ থাকত */
            && bccomp($unplaced, '0', 4) === 0
            && bccomp($unplacedFree, '0', 4) === 0;

        if ($allZero) {
            // তিনটাই শূন্য মানে সারিটা কিছুই বলে না, শুধু খতিয়ান লম্বা করে
            throw ValidationException::withMessages([
                'qty' => __('inventory::validation.nothing_moves'),
            ]);
        }
    }

    /**
     * ফ্রি ভাণ্ডারে যা নেই তা দেওয়া যায় না।
     *
     * তাকের নিয়মের হুবহু যমজ, আলাদা ঘরে — কারণ ভাণ্ডার দুইটা। একটার ঘাটতি
     * অন্যটা দিয়ে পূরণ করা যায় না: বিক্রির মাল ফ্রি দিয়ে দিলে ওটার
     * ক্রয়মূল্য কোথাও যেত না, আর মুনাফা ঠিক ততটাই বেশি দেখাত।
     */
    private function assertEnoughFree(Product $product, Warehouse $warehouse, string $free): void
    {
        $onHand = $this->movements()
            ->forProduct($product->id)
            ->inWarehouse($warehouse->id)
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM(free_change), 0) as free')
            ->value('free');

        $wanted = bcmul($free, '-1', 4);

        if (bccomp($wanted, (string) $onHand, 4) > 0) {
            throw ValidationException::withMessages([
                'free_qty' => __('inventory::validation.not_enough_free', [
                    'product' => $product->name(),
                    'warehouse' => $warehouse->name(),
                    'have' => (string) $onHand,
                ]),
            ]);
        }
    }

    /**
     * একটা লটের একটা গুদামে যোগফল — তালাসহ, সর্বশেষ কমিট ধরে ([[issue()]]-এর বাছা লট, ⛔৫)।
     *
     * ⓘ `$column` কেবল এই ক্লাসের ভেতর থেকে আসে (`floor_change`, `floor_change - hold_change`,
     * `unplaced_change`, `hold_change`) — ব্যবহারকারীর লেখা কখনো নয়।
     */
    private function lockedLotSum(Batch $batch, Warehouse $warehouse, string $column): string
    {
        return (string) $this->movements()
            ->where('batch_id', $batch->id)
            ->inWarehouse($warehouse->id)
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM('.$column.'), 0) as total')
            ->value('total');
    }

    /**
     * ⭐ বিক্রি যতটা "পাওয়া যায়" কমায়, ততটা সত্যিই পাওয়া যায় — অডিট গ১১, ৪ অক্টোবর ২০২৬।
     *
     * ⓘ সারিটা `available`-কে বদলায় `floor − reserved − hold` পরিমাণে। ⭐ আদেশের ধরা মাল ছাড়লে
     * (`reserved` ঋণাত্মক) সেটুকু নিজেই ফিরে আসে, তাই আদেশের ভিতরের পরিমাণে কিছুই মাপা হয় না — মাপা হয় কেবল
     * তার বাইরেরটা। ⛔ যোগফল `FOR UPDATE`-এ, [[assertEnoughOnFloor()]]-এর মতোই: সাধারণ `SUM` লেনদেনের
     * পুরনো snapshot দেখতে পারত, আর দুই কাউন্টার একই "পাওয়া যায়" দুইবার বেচত।
     *
     * @param  list<array{0: string, 1: int}>  $ownReservations
     */
    private function assertEnoughAvailable(
        Product $product,
        Warehouse $warehouse,
        string $floor,
        string $reserved,
        string $hold,
        array $ownReservations,
    ): void {
        $takes = bcsub(bcadd($reserved, $hold, 4), $floor, 4);

        if (bccomp($takes, '0', 4) <= 0) {
            return;
        }

        $available = (string) $this->movements()
            ->forProduct($product->id)
            ->inWarehouse($warehouse->id)
            ->lockForUpdate()
            /*
             * ⭐ বিক্রয়যোগ্যের একটাই সূত্র — মেয়াদ পেরোনো লট বাদ (fe-র সিদ্ধান্ত, ১৩ অক্টোবর ২০২৬; আন্তর্জাতিক নিয়ম: মেয়াদি মাল
             * বিক্রয়যোগ্য নয়)। ⛔ আগে এই তালা-গোনা পুরনো সূত্রে: মেয়াদি ১০ + ভালো ১০, আর অন্য ডিওর ১০ ধরা — ভালো লট থেকে ১০
             * বেচা যেত, ডিওর মাল শেষ, পেছনে কেবল মেয়াদি মাল। ⓘ বিনাশ আর ফেরত এই পাহারা দিয়ে যায় না (তারা `available` কমায় না)।
             */
            ->selectRaw('COALESCE(SUM('.self::availableSql().'), 0) as available')
            ->value('available');

        // ⓘ এই বিক্রিরই অন্য সংরক্ষণ — যতটা এখনো ধরা আছে, ততটা এই বিক্রির জন্যই রাখা
        foreach ($ownReservations as [$type, $id]) {
            $mine = (string) $this->movements()
                ->forProduct($product->id)
                ->inWarehouse($warehouse->id)
                ->where('source_type', $type)
                ->where('source_id', $id)
                ->lockForUpdate()
                ->selectRaw('COALESCE(SUM(reserved_change), 0) as reserved')
                ->value('reserved');

            if (bccomp($mine, '0', 4) > 0) {
                $available = bcadd($available, $mine, 4);
            }
        }

        if (bccomp($takes, $available, 4) > 0) {
            throw ValidationException::withMessages([
                'qty' => __('inventory::validation.not_enough_available_to_sell', [
                    'product' => $product->name(),
                    'warehouse' => $warehouse->name(),
                    'available' => rtrim(rtrim(bccomp($available, '0', 4) > 0 ? $available : '0', '0'), '.') ?: '0',
                ]),
            ]);
        }
    }

    /**
     * ⭐ লটের নিজের তাকে যা নেই তা সেই লট থেকে বেরোয় না — Inventory অডিট ম১৭, ৫ অক্টোবর ২০২৬।
     *
     * ⛔ আগে কেবল পণ্যের মোট দেখা হত ([[assertEnoughOnFloor()]]): লট A বিক্রি হয়ে শেষ, লট B-তে মাল আছে — তখন
     * A-তে ফেরা মালের ফেরত বাতিল করলে A শূন্যের নিচে নামত, আর মোটটা মিলত বলে কেউ টের পেত না। ⓘ তালাসহ, পণ্যের
     * মোটের একই নিয়মে।
     */
    private function assertEnoughInTheLot(Product $product, Warehouse $warehouse, Batch $batch, string $floor): void
    {
        $inLot = $this->movements()
            ->forProduct($product->id)
            ->inWarehouse($warehouse->id)
            ->where('batch_id', $batch->id)
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM(floor_change), 0) as floor')
            ->value('floor');

        if (bccomp(bcmul($floor, '-1', 4), (string) $inLot, 4) > 0) {
            throw ValidationException::withMessages([
                'qty' => __('inventory::validation.lot_floor_short', [
                    'product' => $product->name(),
                    'lot' => $batch->batch_no,
                    'have' => bcadd((string) $inLot, '0', 4),
                ]),
            ]);
        }
    }

    /**
     * ⭐ যতটা আটকে আছে তার বেশি ছাড়া যায় না — Inventory অডিট ম১৭, ৫ অক্টোবর ২০২৬।
     *
     * ⛔ আগে কোনো পাহারাই ছিল না: আটকে রাখা ফেরত মাল ছাড়ার পরে ফেরতটা বাতিল করলে আটকানো ঘর ঋণাত্মক হত, আর
     * "পাওয়া যায়" (তাক − ধরা − আটকানো) তাকের চেয়ে **বেশি** দেখাত। ⓘ লট দিলে সেই লটের আটকানো, নইলে পণ্যের।
     */
    private function assertEnoughHeld(Product $product, Warehouse $warehouse, ?Batch $batch, string $hold): void
    {
        $held = $this->movements()
            ->forProduct($product->id)
            ->inWarehouse($warehouse->id)
            ->when($batch !== null, fn ($q) => $q->where('batch_id', $batch->id))
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM(hold_change), 0) as held')
            ->value('held');

        if (bccomp(bcmul($hold, '-1', 4), (string) $held, 4) > 0) {
            throw ValidationException::withMessages([
                'qty' => __('inventory::validation.hold_short', [
                    'product' => $product->name(),
                    'warehouse' => $warehouse->name(),
                    'have' => bcadd((string) $held, '0', 4),
                ]),
            ]);
        }
    }

    private function assertEnoughOnFloor(Product $product, Warehouse $warehouse, string $floor): void
    {
        $onFloor = $this->movements()
            ->forProduct($product->id)
            ->inWarehouse($warehouse->id)
            ->lockForUpdate()
            ->selectRaw('COALESCE(SUM(floor_change), 0) as floor')
            ->value('floor');

        $wanted = bcmul($floor, '-1', 4);

        if (bccomp($wanted, (string) $onFloor, 4) > 0) {
            throw ValidationException::withMessages([
                'qty' => __('inventory::validation.not_enough_on_floor', [
                    'product' => $product->name(),
                    'warehouse' => $warehouse->name(),
                    'have' => (string) $onFloor,
                ]),
            ]);
        }
    }
}
