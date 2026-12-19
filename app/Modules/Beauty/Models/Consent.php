<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একজন গ্রাহকের একটা সম্মতি — পাঠানো (লিংক) → পূরণ ও সই (নমুনা ট্যাব ৮)।
 *
 * ⛔ উত্তর আর সই স্বাস্থ্যের তথ্য: এনক্রিপ্ট করা, `$hidden` (তালিকা/JSON-এ যায় না), দেখা কেবল `beauty.consent.view_sensitive`-এ
 *   আর প্রতিটা দেখা অডিটে ([[\App\Modules\Beauty\Http\Controllers\ConsentController::show()]])।
 */
class Consent extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use \App\Core\Concerns\ScopedToUserDealers;
    use ScopedToUserBranch;

    protected $table = 'bw_consents';

    protected $fillable = [
        'company_id', 'branch_id', 'form_id', 'version', 'questions', 'customer_id', 'appointment_id', 'queue_ticket_id',
        'signer_name', 'phone', 'token_hash', 'expires_at', 'answers', 'signature', 'photo_consent', 'sent_at', 'signed_at', 'created_by',
    ];

    protected $hidden = ['answers', 'signature', 'token_hash'];

    protected function casts(): array
    {
        return [
            'questions' => 'array',
            'answers' => 'encrypted:array',
            'signature' => 'encrypted',
            'photo_consent' => 'boolean',
            'sent_at' => 'datetime',
            'signed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** ⛔ স্বাস্থ্যের উত্তর, সই আর লিংকের চাবি অডিটের সারিতে যায় না — কেবল "সই হলো" (signed_at) যায় */
    public function auditIgnores(): array
    {
        return ['answers', 'signature', 'token_hash'];
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    /** @return BelongsTo<ConsentForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(ConsentForm::class, 'form_id');
    }
}
