<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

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
}
