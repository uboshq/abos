<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * একজন গ্রাহকের গায়ে একটা চিহ্ন। দেওয়া আর সরানো দুটোই অডিটে থাকে।
 *
 * @property int $customer_id
 * @property int $mark_id
 */
class CustomerMark extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    /* ⓘ বিক্রয়কর্মী কেবল নিজের ডিলারের সারি দেখেন (⛔১৬) */
    use ScopedToUserDealers;

    protected $table = 'crm_customer_marks';

    protected $fillable = ['company_id', 'customer_id', 'mark_id', 'marked_by'];

    /** @return BelongsTo<Mark, $this> */
    public function mark(): BelongsTo
    {
        return $this->belongsTo(Mark::class);
    }
}
