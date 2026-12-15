<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ বিলের খবর পাঠানোর খাতা — ইমেইল, ভয়েস কল/বার্তা, SMS (মালিক, ১৫ ডিসেম্বর ২০২৬: "মেইলে মেইল যাবে এবং … অটোমেটিক ভয়েস কল")।
 * ⓘ `logged` = সেবাদাতা বসানো নেই, কেবল খাতায় লেখা (ডেমো)। যন্ত্রের নিজের খাতা — বদলায় না, তাই নিরীক্ষা নয়।
 */
final class PlatformBillNotice extends Model
{
    use IsAudited;

    protected $table = 'platform_bill_notices';

    protected $fillable = ['platform_invoice_id', 'channel', 'kind', 'to', 'status', 'detail'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'platform_invoice_id');
    }
}
