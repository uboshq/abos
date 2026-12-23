<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Support\DateFormat;
use App\Core\Support\Money;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Production\Services\ProductionOrders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * উৎপাদন আদেশ — পরিকল্পিত → ছাড়া → চলছে → শেষ → বন্ধ (বা বাতিল)।
 *
 * ⓘ মজুদ আর খাতা নড়ে কেবল চলাচলে ([[ProductionOrderMove]]): কাঁচামাল দেওয়া (চলতি কাজ WIP-এ), তৈরি মাল গ্রহণ (WIP থেকে মজুদে)।
 *   বন্ধ করলে WIP-এ যা থাকে তা উৎপাদনের পার্থক্যে।
 *
 * @property string $conversion_cost
 * @property array<string, mixed>|null $standard
 * @property string $variance_price
 * @property string $variance_qty
 * @property string $variance_conversion
 * @property Carbon|null $released_at
 * @property Carbon|null $planned_on
 */
class ProductionOrder extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    // ⛔ শাখার দেয়াল — আদেশ শাখার কাগজ; এক শাখার লোক অন্য শাখার আদেশ দেখতেন আর চালাতেন (নিজের পরীক্ষা, ২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;

    public const NUMBER_SERIES = 'PRD';

    public const STOCK_SOURCE = 'production_order';

    public const PLANNED = 'planned';

    public const RELEASED = 'released';

    public const IN_PROGRESS = 'in_progress';

    public const DONE = 'done';

    public const CLOSED = 'closed';

    public const CANCELLED = 'cancelled';

    /** ⓘ আদেশের ধরন (দ্বিতীয় ভাগ) — সাধারণ, পুনর্কাজ, ভেঙে আলাদা */
    public const KIND_MAKE = 'make';

    public const KIND_REWORK = 'rework';

    public const KIND_UNBUILD = 'unbuild';

    public const STATUSES = [self::PLANNED, self::RELEASED, self::IN_PROGRESS, self::DONE, self::CLOSED, self::CANCELLED];

    protected $table = 'prd_orders';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'bom_id', 'product_id', 'warehouse_id', 'planned_on', 'planned_qty',
        'made_qty', 'scrap_qty', 'status', 'material_cost', 'received_cost', 'variance', 'note', 'created_by', 'closed_at',
        'conversion_cost', 'standard', 'variance_price', 'variance_qty', 'variance_conversion', 'released_at', 'kind',
        'over_receipt_percent',
    ];

    protected function casts(): array
    {
        return [
            'planned_on' => 'date',
            'planned_qty' => 'decimal:4',
            'made_qty' => 'decimal:4',
            'scrap_qty' => 'decimal:4',
            'material_cost' => 'decimal:4',
            'received_cost' => 'decimal:4',
            'variance' => 'decimal:4',
            'closed_at' => 'datetime',
            'conversion_cost' => 'decimal:4',
            'standard' => 'array',
            'variance_price' => 'decimal:4',
            'variance_qty' => 'decimal:4',
            'variance_conversion' => 'decimal:4',
            'released_at' => 'datetime',
        ];
    }

    /**
     * ⭐ ছাড়ার সইদাতা যা দেখেন — কী, কত, কবে, কোন BOM সংস্করণ, আদর্শ খরচ (কাঁচামাল + শ্রম-মেশিন), আর প্রতিটা কাঁচামাল
     *   কত লাগবে কোন দরে (না দেখে সই নয় — [[ShowsItselfForSigning]])। ⓘ আদর্শ এখনকার দরে; ছাড়ার মুহূর্তে আবার আটকানো হয়।
     */
    public function signingSheet(): array
    {
        $this->loadMissing(['product', 'bom']);
        $standard = app(ProductionOrders::class)->standard($this);
        $num = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
        $names = Product::query()->whereKey(array_keys($standard['materials']))->get()->keyBy('id');
        $rows = [];
        foreach ($standard['materials'] as $productId => $m) {
            $rows[] = ['item' => (string) $names->get($productId)?->name(), 'qty' => $num($m['qty']),
                'rate' => Money::format(bcadd((string) $m['rate'], '0', 2)),
                'value' => Money::format(bcmul((string) $m['qty'], (string) $m['rate'], 2))];
        }
        $total = bcadd((string) $standard['material'], (string) $standard['conversion'], 2);

        return [
            'facts' => [
                ['label' => (string) __('production::doc.order'), 'value' => (string) $this->document_no],
                ['label' => (string) __('production::field.product'), 'value' => (string) $this->product?->name()],
                ['label' => (string) __('production::field.planned_qty'), 'value' => $num($this->planned_qty)],
                ['label' => (string) __('production::field.planned_on'), 'value' => $this->planned_on ? DateFormat::format($this->planned_on) : '—'],
                ['label' => (string) __('production::field.bom'), 'value' => (string) $this->bom?->code.' v'.$this->bom?->version],
                ['label' => (string) __('production::field.std_material'), 'value' => Money::format(bcadd((string) $standard['material'], '0', 2))],
                ['label' => (string) __('production::field.std_conversion'), 'value' => Money::format(bcadd((string) $standard['conversion'], '0', 2))],
                ['label' => (string) __('production::field.std_total'), 'value' => Money::format($total)],
            ],
            'columns' => [
                ['key' => 'item', 'label' => (string) __('production::field.line_product')],
                ['key' => 'qty', 'label' => (string) __('production::field.qty'), 'numeric' => true],
                ['key' => 'rate', 'label' => (string) __('production::field.std_rate'), 'numeric' => true],
                ['key' => 'value', 'label' => (string) __('production::field.std_value'), 'numeric' => true],
            ],
            'rows' => $rows,
        ];
    }

    /** @return BelongsTo<Bom, $this> */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return HasMany<ProductionOrderMove, $this> */
    public function moves(): HasMany
    {
        return $this->hasMany(ProductionOrderMove::class, 'order_id');
    }

    /** @return HasMany<ProductionOrderTime, $this> */
    public function times(): HasMany
    {
        return $this->hasMany(ProductionOrderTime::class, 'order_id');
    }

    /** @return HasMany<ProductionOrderLot, $this> লটের বংশলতিকা — ঢোকা কাঁচামালের আর বেরোনো তৈরি মালের লট (দ্বিতীয় ভাগ, কাজ ২) */
    public function lots(): HasMany
    {
        return $this->hasMany(ProductionOrderLot::class, 'order_id');
    }

    /** @return HasMany<ProductionJobWork, $this> বাইরের কারিগরের কাছে পাঠানো (ধাপ ৫) */
    public function jobWorks(): HasMany
    {
        return $this->hasMany(ProductionJobWork::class, 'order_id');
    }

    /** চলতি কাজে (WIP) এখনো কত টাকা — দেওয়া কাঁচামাল আর শ্রম-মেশিনের খরচ (ধাপ ৪) বাদ গ্রহণ করা মাল */
    public function wip(): string
    {
        return bcsub(bcadd((string) $this->material_cost, (string) $this->conversion_cost, 4), (string) $this->received_cost, 4);
    }

    /** আদর্শে এক একক তৈরি মালের দাম — ছাড়ার মুহূর্তে আটকানো; পুরনো আদেশে (আদর্শ নেই) null */
    public function standardUnitCost(): ?string
    {
        $unit = $this->standard['unit_cost'] ?? null;

        return $unit === null ? null : (string) $unit;
    }

    /** আদর্শে মালের মোট — পাতা চাবির নাম জানে না (থিমের নামের সাথে বানানে মেলে, [[EveryScreenObeysTheThemeTest]]) */
    public function standardMaterial(): string
    {
        return (string) ($this->standard['material'] ?? '0');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::RELEASED, self::IN_PROGRESS, self::DONE], true);
    }

    public function nameWithPoint(): string
    {
        return $this->document_no.' · '.($this->product?->name() ?? '');
    }
}
