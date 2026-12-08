<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models\Connect;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * বাইরের একটা ডাক — কবে, কী, ফল, আর ফেরালে কারণ (পর্দা ১৯-এর "আজ পাঠানো · আজ ফেরানো")।
 *
 * ⓘ কেবল লেখা হয়, বদলায় না — তাই নিরীক্ষার ছাপ লাগে না; সারিটাই ছাপ।
 *
 * @property int $id
 * @property int $company_id
 * @property int $api_key_id
 * @property string $method
 * @property string $path
 * @property int $status
 * @property string|null $idempotency_key
 * @property int|null $entry_id
 * @property string|null $error
 * @property \Illuminate\Support\Carbon $created_at
 */
class ApiCall extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const UPDATED_AT = null;

    protected $table = 'si_api_calls';

    protected $fillable = ['api_key_id', 'method', 'path', 'status', 'idempotency_key', 'entry_id', 'error'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<ApiKey, $this> */
    public function key(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }
}
