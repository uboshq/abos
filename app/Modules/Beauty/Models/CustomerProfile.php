<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটির গ্রাহক-পাতার নিজের ঘর — পছন্দ, প্রিয় কর্মী; আর গোপন অংশ: অ্যালার্জি, প্যাচ-টেস্ট, গোপন নোট ([[BeautyProfileCard]])।
 * ⛔ গোপন ঘর কেবল `beauty.consent.view_sensitive` চাবিতে, আর দেখা অডিটে লেখা।
 */
class CustomerProfile extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const SENSITIVE = ['allergies', 'patch_test_on', 'patch_test_result', 'sensitive_note'];

    public const PATCH_RESULTS = ['negative', 'positive'];

    protected $table = 'bw_customer_profiles';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['patch_test_on' => 'date'];
    }
}
