<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ⭐ ফাঁক ১৫৬ — ই-বর্জ্যের এক চালান: রিসাইক্লার, সনদ নং, ওজন, দিন; সঙ্গে "ফেলে দেওয়া" যন্ত্রাংশের সারিগুলো। */
class EwasteLot extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;

    protected $table = 'svc_ewaste_lots';

    protected $fillable = ['company_id', 'branch_id', 'recycler', 'certificate_no', 'weight_kg', 'handed_on', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['handed_on' => 'date', 'weight_kg' => 'decimal:3'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class, 'ewaste_lot_id');
    }
}
