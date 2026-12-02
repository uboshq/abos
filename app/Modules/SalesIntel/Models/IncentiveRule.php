<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ইনসেনটিভের একটা নিয়ম (নমুনা v3 পর্দা ১১, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ধরন: per_pieces (প্রতি N পিসে) · per_carton (প্রতি কার্টনে; কার্টনের পিস `group_size`-এ) · target_steps (লক্ষ্যের % ধাপে)।
 * ⓘ কে পাবেন: SR, AM, ডিস্ট্রিবিউটরের যেকোনো দল (`payees`) — "SR আর AM, দুজনেই" একটা সেটিং মাত্র।
 * ⛔ হিসাবের দিনের নিয়মটা হিসাবের সাথেই জমা থাকে ([[IncentivePayout::$rule_snapshot]]) — পরে বদলালে পুরনো হিসাব বদলায় না।
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $type
 * @property string $base
 * @property list<string> $payees
 * @property int|null $product_id
 * @property string|null $group_size
 * @property string|null $rate
 * @property list<array{0: string|int|float, 1: string|int|float}>|null $steps
 * @property string|null $cap
 * @property \Illuminate\Support\Carbon $starts_on
 * @property \Illuminate\Support\Carbon $ends_on
 * @property bool $is_active
 */
class IncentiveRule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    public const TYPES = ['per_pieces', 'per_carton', 'target_steps'];

    public const BASES = ['lifting', 'secondary'];

    public const PAYEES = ['sr', 'am', 'distributor'];

    protected $table = 'si_incentive_rules';

    protected $fillable = ['name', 'type', 'base', 'payees', 'product_id', 'group_size', 'rate', 'steps', 'cap', 'starts_on', 'ends_on', 'is_active'];

    protected function casts(): array
    {
        return [
            'payees' => 'array', 'steps' => 'array', 'group_size' => 'decimal:4', 'rate' => 'decimal:4', 'cap' => 'decimal:4',
            'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<IncentivePayout, $this> */
    public function payouts(): HasMany
    {
        return $this->hasMany(IncentivePayout::class, 'rule_id');
    }

    /** হিসাবের দিনের ছবি — যা দিয়ে হিসাব হল, হুবহু */
    public function snapshot(): array
    {
        return [
            'name' => $this->name, 'type' => $this->type, 'base' => $this->base, 'payees' => array_values((array) $this->payees),
            'product_id' => $this->product_id, 'group_size' => $this->group_size, 'rate' => $this->rate,
            'steps' => $this->steps, 'cap' => $this->cap,
            'starts_on' => $this->starts_on?->toDateString(), 'ends_on' => $this->ends_on?->toDateString(),
        ];
    }
}
