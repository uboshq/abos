<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৯ — রেকর্ডের একটা নিয়ম ([[RecordRuleBook]])।
 * ⓘ গ্লোবাল শাখা-স্কোপ নয়, ইচ্ছাকৃত: হেডারে অন্য শাখা বাছা থাকলেও লিডের নিজের শাখার নিয়ম খাটতে হবে। তালিকায় inViewedBranch()।
 */
class RecordRule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;

    protected $table = 'crm_record_rules';

    protected $fillable = ['company_id', 'branch_id', 'object', 'field', 'rule', 'value', 'when_field', 'when_value', 'message', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
