<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ গ্রাহকের মতামত — ১–৫ তারা আর একটা কথা, বিল ধরে (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 */
class Feedback extends Model
{
    use \App\Core\Concerns\ScopedToUserDealers;
    use IsAudited;
    use BelongsToCompany;
    use HasPublicId;
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;

    protected $table = 'pos_feedback';

    protected $fillable = ['company_id', 'branch_id', 'invoice_id', 'customer_id', 'rating', 'comment', 'created_by'];

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
