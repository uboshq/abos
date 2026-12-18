<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৯ — ভ্যানে একটা যন্ত্রাংশ কতটা থাকার কথা ([[VanStock]])। ⓘ শাখা টেকনিশিয়ানের — আলাদা দেয়াল লাগে না।
 */
class VanLevel extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_van_levels';

    protected $fillable = ['company_id', 'technician_id', 'product_id', 'par_qty'];

    protected function casts(): array
    {
        return ['par_qty' => 'decimal:4'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
