<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * দাম বদলের কাগজের একটা সারি — তখনকার দাম, চাওয়া দাম, আর বসার ফল (`applied` · `same` · `moved`) ([[PriceChanges]])।
 *
 * @property int $id
 * @property int $product_id
 * @property string $old_price
 * @property string $new_price
 * @property string|null $outcome
 */
class PriceChangeLine extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    public const APPLIED = 'applied';

    public const MOVED = 'moved';

    protected $table = 'inv_price_change_lines';

    protected $fillable = ['price_change_id', 'product_id', 'old_price', 'new_price', 'outcome'];

    protected function casts(): array
    {
        return ['old_price' => 'decimal:4', 'new_price' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<PriceChange, $this> */
    public function priceChange(): BelongsTo
    {
        return $this->belongsTo(PriceChange::class);
    }

    /** ⓘ অডিটের দাগ কাগজের খাতায় — সারির নিজের company_id নেই, কাগজটা জানে কার। */
    public function auditCompanyId(): ?int
    {
        return $this->priceChange?->company_id;
    }

    /** ⓘ শাখাও কাগজের — একই কাগজের সব সারি একই শাখায়। */
    public function auditBranchId(): ?int
    {
        $branch = $this->priceChange?->branch_id;

        return $branch === null ? null : (int) $branch;
    }

    /** ⓘ সারির নিজের company_id নেই — কোম্পানির দেয়াল কাগজের ভেতর দিয়ে ([[BelongsToCompanyThroughParent]])। */
    protected function companyParent(): string
    {
        return 'priceChange';
    }
}
