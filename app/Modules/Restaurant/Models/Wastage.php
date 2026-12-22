<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\ReasonCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একটা অপচয়ের লেখা ([[WastageBook]]; ১৭ ডিসেম্বর ২০২৬)। ⛔ মোছা যায় না — মজুদ আর খাতা আগেই নড়েছে।
 *
 * @property int $id
 * @property string|null $waste_no
 * @property \Illuminate\Support\Carbon $trx_date
 * @property int $product_id
 * @property string $qty
 * @property string $cause
 * @property string $cost
 * @property bool $by_recipe
 */
class Wastage extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;
    use BelongsToCompany;
    use IsAudited;

    /** @var list<string> */
    public const CAUSES = ['spoiled', 'overcooked', 'dropped', 'expired', 'returned', 'staff_meal', 'other'];

    protected $table = 'rest_wastage';

    protected $fillable = ['company_id', 'branch_id', 'waste_no', 'trx_date', 'product_id', 'qty', 'cause', 'reason_code_id', 'warehouse_id',
        'cost', 'by_recipe', 'order_line_id', 'note', 'created_by'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('A wastage entry moved stock and books; it is never deleted.'));
    }

    protected function casts(): array
    {
        return ['trx_date' => 'date', 'qty' => 'decimal:4', 'cost' => 'decimal:4', 'by_recipe' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ReasonCode, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class, 'reason_code_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
