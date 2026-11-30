<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ভাউচারের একটা সারি — একটা খাত, আর ডেবিট বা ক্রেডিট।
 *
 * BelongsToCompany নেই ইচ্ছাকৃতভাবে: সারিটা কখনো নিজে থেকে খোঁজা হয় না,
 * সবসময় তার ভাউচারের মধ্য দিয়ে। ভাউচারটাই স্কোপে বাঁধা, তাই সারিও।
 * এখানে আবার স্কোপ বসালে প্রতিটা join-এ একটা অতিরিক্ত শর্ত যোগ হত।
 */
class VoucherLine extends Model
{
    use BelongsToCompanyThroughParent;
    use HasFactory;
    use HasPublicId;
    use IsAudited;

    /*
     * `reconciliation_id` ইচ্ছা করে এখানে নেই।
     *
     * টিক-চিহ্নটা কখনো ফর্ম থেকে আসে না, আসে কেবল BankReconciliationService
     * থেকে — যেখানে তারিখ ও অবস্থার পাহারা বসানো আছে। fillable-এ রাখলে
     * একটা ভাউচার সংরক্ষণের অনুরোধই নিজের লাইনটা "ব্যাংকে দেখা গেছে"
     * বলে দাবি করতে পারত, আর মিলকরণের পুরো মানেটাই মিথ্যা হয়ে যেত।
     */
    protected $fillable = [
        'voucher_id', 'account_id', 'party_type', 'party_id', 'cost_center_id',
        'debit', 'credit', 'narration', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:4',
            'credit' => 'decimal:4',
            'sort_order' => 'integer',
        ];
    }

    /**
     * এই সারির কাগজ — আর তার `company_id`-ই এটাকে বাঁধে।
     *
     * ⓘ পুরো কারণটা [[BelongsToCompanyThroughParent]]-এ।
     */
    protected function companyParent(): string
    {
        return 'voucher';
    }

    /** @return BelongsTo<Voucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * কোন মিলকরণে এই সারিতে টিক পড়েছে — null মানে ব্যাংক এখনো দেখেনি।
     *
     * @return BelongsTo<BankReconciliation, $this>
     */
    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class, 'reconciliation_id');
    }

    /** ব্যাংক এখনো যেগুলো দেখেনি। @param  Builder<self>  $query */
    public function scopeUnreconciled(Builder $query): Builder
    {
        return $query->whereNull('reconciliation_id');
    }

    /** এই সারিতে টাকার অঙ্ক — যেদিকেই থাকুক। */
    public function amount(): string
    {
        return bccomp((string) $this->debit, '0', 4) > 0
            ? (string) $this->debit
            : (string) $this->credit;
    }
}
