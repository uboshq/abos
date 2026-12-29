<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ ড্যামেজ পাসের একটা সারি — এক পার্টি, এক অঙ্ক; পোস্টে তার নিজের ক্রেডিট নোট (`note_id`, `note_no`) ([[DamagePass]])।
 */
class DamagePassLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserDealers;

    protected $table = 'acc_damage_pass_lines';

    protected $fillable = [
        'company_id', 'damage_pass_id', 'line_no', 'customer_id', 'product_id', 'qty', 'amount', 'remark', 'note_id', 'note_no',
    ];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'qty' => 'decimal:4',
            'amount' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<DamagePass, $this> */
    public function pass(): BelongsTo
    {
        return $this->belongsTo(DamagePass::class, 'damage_pass_id');
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }
}
