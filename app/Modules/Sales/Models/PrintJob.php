<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * একটা কাগজ, তার অবস্থা, আর কতবার ছাপা হয়েছে।
 *
 * ── কেন এটা অডিটে ───────────────────────────────────────────────────
 * ছাপা যন্ত্রের কাজ, ব্যবসার সিদ্ধান্ত নয় — এই যুক্তিতে একে অডিটের
 * বাইরে রাখা যেত। কিন্তু যে বিপদটার জন্য DUPLICATE বসানো হয়েছে,
 * সেটা যন্ত্রের নয়: কর্মী একটা কপি দেখিয়ে দ্বিতীয়বার টাকা নিতে
 * পারেন, বা ক্রেতা দুইটা কাগজ নিয়ে দুইবার ফেরত চাইতে পারেন।
 *
 * সেই প্রশ্নের উত্তর — "দ্বিতীয় কপিটা কে ছেপেছিলেন" — এই টেবিলে
 * নেই। `created_by` প্রথমবারের মানুষটার নাম রাখে, পরেরবারগুলোর নয়।
 * অডিট রাখে: প্রতিটা পুনঃছাপা একটা সারি, printed_count ৩ → ৪, আর
 * সাথে কে চেপেছিলেন।
 *
 * @property \Illuminate\Support\Carbon|null $printed_at
 */
class PrintJob extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    // ⭐ বিক্রয়কর্মী কেবল নিজের বাঁধা ডিলারের কাগজ দেখেন — ⛔১৬, ২ অক্টোবর ২০২৬ ([[DealerScope]])
    use ScopedToUserDealers;

    /*
     * ⛔ শাখার দেয়াল — Sales লাইন-ধরা নিরীক্ষা, ১৩ অক্টোবর ২০২৬। ⚠️ সারিতে `branch_id` ছিল, দেয়াল ছিল না: ছাপার সারির তালিকায় সব
     * শাখার বিলের নম্বর আসত, আর অন্য শাখার সারি "বেরিয়ে গেছে" চিহ্নিত করা যেত। ⓘ ছাপার নিজের খোঁজা ([[PrintQueue]]) দেয়াল ছাড়া —
     * একই কাগজের সারি একটাই, যে শাখা থেকেই ছাপা হোক।
     */
    use \App\Core\Concerns\ScopedToUserBranch;

    /** সারিতে আছে, এখনো ছাপা হয়নি। */
    public const WAITING = 'waiting';

    /** ছাপা হয়ে গেছে — অন্তত একবার। */
    public const PRINTED = 'printed';

    /** চেষ্টা হয়েছে, ব্যর্থ — কারণটা `failure`-এ। */
    public const FAILED = 'failed';

    /**
     * কোন কাগজ, আর সেটা আবার চাইতে হলে কোন রুট।
     *
     * ── কেন মানচিত্রটা এখানে ────────────────────────────────────────
     * নামগুলো আগে দুই ফাইলে হাতে লেখা স্ট্রিং ছিল
     * (`SalesPrintController`-এ বসানো, সারির পর্দায় পড়া)। তৃতীয় কাগজ
     * যোগ করার দিনে একটা জায়গায় লিখে অন্যটা ভোলা যেত, আর ভুলটা কোনো
     * ভুল দেখাত না — সারিটা শুধু একটা লিংকহীন সারি হয়ে বসে থাকত।
     */
    public const INVOICE = 'sales_invoice';

    public const CHALLAN = 'sales_challan';

    /*
     * ⭐ বাকি কাগজগুলোও গোনা হয়, যাতে দ্বিতীয় ছাপায় DUPLICATE বসে (পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬, ছাপা ১৩;
     * [[EveryReprintSaysDuplicateTest]])। ⓘ আগে কেবল বিল আর চালান — গেটপাস, রসিদ আর আদেশ বারবার হুবহু একই ছাপা হত।
     */
    public const CHALLAN_GATEPASS = 'sales_challan_gatepass';

    public const GATE_PASS = 'sales_gate_pass';

    public const ORDER = 'sales_order';

    public const DELIVERY_ORDER = 'sales_delivery_order';

    public const RECEIPT = 'sales_collection';

    public const PAPERS = [
        self::INVOICE => ['route' => 'sales.print.invoice', 'param' => 'invoice'],
        self::CHALLAN => ['route' => 'sales.print.challan', 'param' => 'challan'],
        self::CHALLAN_GATEPASS => ['route' => 'sales.print.gatepass', 'param' => 'challan'],
        self::GATE_PASS => ['route' => 'sales.print.gate_pass', 'param' => 'gatePass'],
        self::ORDER => ['route' => 'sales.print.order', 'param' => 'order'],
        self::DELIVERY_ORDER => ['route' => 'sales.print.delivery_order', 'param' => 'order'],
        self::RECEIPT => ['route' => 'sales.print.receipt', 'param' => 'collection'],
    ];

    protected $table = 'sal_print_jobs';

    /**
     * ⭐ ছাপার সারি বিল বা চালানের — দেখা ডিলারের কাগজগুলোরই (⛔১৬)।
     * ⓘ অচেনা ধরনের সারি দেয়ালের ভিতরের মানুষ দেখেন না — fail-closed।
     */
    public function applyDealerWall(Builder $builder, \Illuminate\Database\Query\Builder $dealerIds): void
    {
        $table = $this->getTable();
        $invoices = DB::table('sal_invoices')->select('sal_invoices.id')
            ->where('sal_invoices.company_id', CompanyContext::id())
            ->whereIn('sal_invoices.customer_id', $dealerIds);

        $builder->where(fn ($w) => $w
            ->where(fn ($i) => $i->where($table.'.document_type', self::INVOICE)->whereIn($table.'.document_id', $invoices))
            ->orWhere(fn ($c) => $c->where($table.'.document_type', self::CHALLAN)->whereIn($table.'.document_id', self::challansOfDealers($dealerIds))));
    }

    protected $fillable = [
        'company_id', 'branch_id',
        'document_type', 'document_id', 'document_no', 'paper',
        'status', 'printed_count', 'printed_at', 'failure', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'printed_at' => 'datetime',
            'printed_count' => 'integer',
        ];
    }

    /**
     * এই কাগজটা কি আগে ছাপা হয়েছে।
     *
     * এটাই DUPLICATE বসানোর একমাত্র শর্ত। "দ্বিতীয়বার" গোনার জন্য
     * সময় দেখা হয় না — একই মিনিটে দুইবার ছাপাও দ্বিতীয়বারই।
     */
    public function isReprint(): bool
    {
        return $this->printed_count > 0;
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereIn('status', [self::WAITING, self::FAILED]);
    }

    /**
     * কাগজটা আবার চাওয়ার ঠিকানা — অচেনা ধরনে কিছুই না।
     *
     * সারির পর্দা লিংকটা এখান থেকেই নেয়। পর্দায় `if` লিখে ধরন মেলালে
     * ওই তালিকাটা দ্বিতীয়বার লেখা হত, আর দুইটা তালিকা একদিন আলাদা হত।
     */
    public function printUrl(): ?string
    {
        $paper = self::PAPERS[$this->document_type] ?? null;

        if ($paper === null) {
            return null;
        }

        return route($paper['route'], [
            $paper['param'] => $this->document_id,
            'paper' => $this->paper,
        ]);
    }
}
