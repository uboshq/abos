<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D6 A/B (30 Dec 2026) — দোকানের পাতার দুই রূপের পরীক্ষা ([[Experiments]])।
 *
 * @property array{text?: string, sort?: string} $variant_a
 * @property array{text?: string, sort?: string} $variant_b
 */
class Experiment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const KINDS = ['banner', 'sort'];

    /** ⓘ পণ্যের ক্রম — picks = সুপারিশ আগে (দোকানের আগের মতো) */
    public const SORTS = ['picks', 'price_low', 'name', 'newest'];

    public const DRAFT = 'draft';

    public const RUNNING = 'running';

    public const STOPPED = 'stopped';

    protected $table = 'commerce_experiments';

    protected $fillable = ['company_id', 'storefront_id', 'name', 'kind', 'variant_a', 'variant_b', 'split_b', 'sample_size', 'status', 'started_at', 'stopped_at', 'created_by'];

    protected function casts(): array
    {
        return ['variant_a' => 'array', 'variant_b' => 'array', 'split_b' => 'integer', 'sample_size' => 'integer', 'started_at' => 'datetime', 'stopped_at' => 'datetime'];
    }

    /** @return array{text?: string, sort?: string} */
    public function variant(string $which): array
    {
        return $which === 'b' ? ($this->variant_b ?? []) : ($this->variant_a ?? []);
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }
}
