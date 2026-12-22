<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * ⭐ প্রক্রিয়ার মাঝে এক পরিদর্শন — আদেশের এক ধাপে, ছক ধরে, পরিদর্শক যা মাপলেন ([[InProcessChecks]]; প্রোডাকশন স্যুট,
 *   ২৩ ডিসেম্বর ২০২৬)। রায় নিজে থেকে: একটা মাপও সীমার বাইরে = ফেল।
 * ⓘ আদেশের মতোই শাখার কাগজ। মোছা বা বদলানো নেই — ভুল হলে নতুন পরিদর্শন; শেষটাই ধাপের রায়।
 *
 * @property Carbon $checked_on
 */
class InProcessCheck extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    public const NUMBER_SERIES = 'IPQ';

    public const PASS = 'pass';

    public const FAIL = 'fail';

    protected $table = 'prd_inprocess_checks';

    protected $fillable = ['company_id', 'branch_id', 'document_no', 'order_id', 'bom_step_id', 'step_sort', 'step_name', 'spec_id',
        'checked_on', 'result', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['checked_on' => 'date', 'step_sort' => 'integer'];
    }

    /** @return BelongsTo<ProductionOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'order_id');
    }

    /** @return BelongsTo<QcSpec, $this> */
    public function spec(): BelongsTo
    {
        return $this->belongsTo(QcSpec::class, 'spec_id');
    }

    /** @return HasMany<InProcessCheckValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(InProcessCheckValue::class, 'check_id')->orderBy('id');
    }

    public function passed(): bool
    {
        return $this->result === self::PASS;
    }
}
