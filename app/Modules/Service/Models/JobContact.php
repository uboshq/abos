<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১৩২ — গ্রাহকের সাথে একবারের যোগাযোগ: কীভাবে, কী হলো, টীকা, আবার কবে। */
class JobContact extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const CHANNELS = ['call', 'sms', 'whatsapp', 'in_person'];

    public const OUTCOMES = ['no_answer', 'agreed', 'declined', 'call_back', 'left_message', 'informed'];

    protected $table = 'svc_job_contacts';

    protected $fillable = ['company_id', 'job_card_id', 'channel', 'outcome', 'note', 'next_at', 'created_by'];

    protected function casts(): array
    {
        return ['next_at' => 'datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
