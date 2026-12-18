<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ গ্যাপ ২৬ — অনলাইন অর্ডারে কর্মীর ভেতরের নোট ([[OrderNotes]]); ⛔ কেবল যোগ, ক্রেতার কোনো পাতায় নয়।
 *
 * @property int $online_order_id
 * @property string $body
 * @property int|null $created_by
 */
class OrderNote extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_order_notes';

    protected $fillable = ['company_id', 'online_order_id', 'body', 'created_by'];

    protected function casts(): array
    {
        return ['online_order_id' => 'integer', 'created_by' => 'integer'];
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
