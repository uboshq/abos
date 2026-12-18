<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১৪২ — একটা জবের একটা যন্ত্রাংশে এক সরবরাহকারীর দর; প্রতি যন্ত্রাংশে একটাই বাছা। */
class PartQuote extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_part_quotes';

    protected $fillable = ['company_id', 'job_card_id', 'product_id', 'supplier_id', 'rate', 'lead_days', 'note', 'chosen', 'created_by'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:4', 'lead_days' => 'integer', 'chosen' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Inventory\Models\Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Supplier\Models\Supplier::class);
    }
}
