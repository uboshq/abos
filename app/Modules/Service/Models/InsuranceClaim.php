<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১৫৮ — বিমা দাবি (শুধু খাতা): জমা → অনুমোদিত/নাকচ → টাকা এল। নাকচ আর টাকা-এল শেষ ধাপ। */
class InsuranceClaim extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const STATES = ['filed', 'approved', 'rejected', 'paid'];

    /** ⓘ কোন ধাপ থেকে কোথায় যাওয়া যায় */
    public const NEXT = ['filed' => ['filed', 'approved', 'rejected'], 'approved' => ['approved', 'paid'], 'rejected' => [], 'paid' => []];

    protected $table = 'svc_insurance_claims';

    protected $fillable = ['company_id', 'job_card_id', 'insurer', 'policy_no', 'claim_no', 'state', 'claimed_amount', 'approved_amount', 'excess', 'filed_on', 'decided_on', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['filed_on' => 'date', 'decided_on' => 'date', 'claimed_amount' => 'decimal:4', 'approved_amount' => 'decimal:4', 'excess' => 'decimal:4'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function isFinal(): bool
    {
        return self::NEXT[$this->state] === [];
    }

    public function tone(): string
    {
        return match ($this->state) {
            'paid' => 'success', 'rejected' => 'danger', 'approved' => 'info', default => 'pending',
        };
    }
}
