<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * BOM — একটা পণ্য বানাতে কী কত লাগে (প্রোডাকশন স্যুট ধাপ ১, মালিক ২২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ সংস্করণ: পুরনো তালিকা মোছে না — নতুন সংস্করণ বসে, পুরনো আদেশ তার নিজের সংস্করণেই থাকে (SAP-এর BOM alternative/
 *   Dynamics-এর BOM version)। এক পণ্যের একটাই চালু সংস্করণ।
 */
class Bom extends Model
{
    use BelongsToCompany;
    use HasActiveState;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $table = 'prd_boms';

    protected $fillable = ['company_id', 'product_id', 'code', 'version', 'yield_qty', 'is_active', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['yield_qty' => 'decimal:4', 'is_active' => 'boolean', 'version' => 'integer'];
    }

    /** @return BelongsTo<\App\Modules\Inventory\Models\Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<BomLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BomLine::class, 'bom_id')->orderBy('sort');
    }

    /** @return HasMany<BomStep, $this> ধাপ — কোন কাজের জায়গায় কত মিনিট (ধাপ ৪) */
    public function steps(): HasMany
    {
        return $this->hasMany(BomStep::class, 'bom_id')->orderBy('sort');
    }

    /** @return HasMany<BomLine, $this> কাঁচামাল আর আধা-তৈরি মাল */
    public function inputs(): HasMany
    {
        return $this->lines()->where('kind', BomLine::INPUT);
    }

    /** @return HasMany<BomLine, $this> সাথে বেরোনো পণ্য — সহ-পণ্য (খরচের ভাগ > ০) বা উপজাত (০) */
    public function byProducts(): HasMany
    {
        return $this->lines()->where('kind', BomLine::BY_PRODUCT);
    }

    /**
     * ⭐ মূল পণ্যের খরচের ভাগ % = ১০০ − সহ-পণ্যগুলোর ভাগ (SAP-এর apportionment structure-এর একই যোগ; সহ-পণ্যের খরচের ভাগ, ২৩ ডিসেম্বর ২০২৬)।
     */
    public function mainShare(): string
    {
        $co = $this->lines->where('kind', BomLine::BY_PRODUCT)->reduce(fn (string $c, BomLine $l) => bcadd($c, (string) $l->cost_share, 2), '0');

        return bcsub('100', $co, 2);
    }

    public function nameWithPoint(): string
    {
        return $this->code.' v'.$this->version.' · '.($this->product?->name() ?? '');
    }
}
