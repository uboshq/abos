<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * কোটেশনে অনলাইনে উত্তরের লিংক ([[QuoteLinks]])। ⛔ টোকেন কেবল হ্যাশে।
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $branch_id
 * @property int $quotation_id
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $opened_at
 * @property \Illuminate\Support\Carbon|null $answered_at
 * @property string|null $answer
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class QuoteLink extends Model
{
    use BelongsToCompany;
    use ScopedToUserBranch;
    use HasPublicId;
    use IsAudited;

    /** ⓘ গোপন বা যন্ত্রের হিসাবের ঘর অডিটে যায় না — চাবি/হ্যাশ ছায়ায় থাকলে ফাঁস, আর সময়-ছাপ প্রতিবার বদলায় */
    public function auditIgnores(): array
    {
        return ['token_hash', 'signer_ip_hash'];
    }

    protected $table = 'crm_quote_links';

    protected $fillable = ['company_id', 'branch_id', 'quotation_id', 'token_hash', 'sent_by_road', 'sent_to', 'expires_at', 'opened_at', 'answered_at', 'answer', 'signer_name', 'signer_ip_hash', 'answer_note', 'revoked_at', 'created_by'];

    protected $hidden = ['token_hash', 'signer_ip_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'opened_at' => 'datetime', 'answered_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** চালু: ফেরানো নয়, উত্তর নেই, মেয়াদ আছে */
    public function isLive(): bool
    {
        return $this->revoked_at === null && $this->answered_at === null && $this->expires_at->isFuture();
    }
}
