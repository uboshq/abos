<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ সম্মতি ফর্মের ছাঁচ — "হেয়ার কালার": প্রশ্নগুলো (হ্যাঁ/না), ছবির সম্মতির প্রশ্ন, সংস্করণ (নমুনা ট্যাব ৮)।
 * ⓘ প্রশ্ন: list<{key, text, required}>; বদলায় কেবল [[\App\Modules\Beauty\Services\ConsentDesk::saveForm()]] (সংস্করণ বাড়ে)।
 */
class ConsentForm extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_consent_forms';

    protected $fillable = ['company_id', 'name', 'version', 'questions', 'photo_question', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['questions' => 'array', 'photo_question' => 'boolean', 'is_active' => 'boolean'];
    }
}
