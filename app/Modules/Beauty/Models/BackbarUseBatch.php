<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — ব্যাকবারের এক ব্যবহারের ব্যাচ (সারি 97): কোন ব্যাচ থেকে কতটা; ফেরত ডাকা ব্যাচের "কে পেলেন" রিপোর্ট এখান থেকে।
 */
class BackbarUseBatch extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_backbar_use_batches';

    protected $fillable = ['backbar_use_id', 'batch_id', 'stock_movement_id', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4'];
    }
}
