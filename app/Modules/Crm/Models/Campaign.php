<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * একটা প্রচারণা — এক শাখা, এক ভাগ, এক পথ (SMS/ইমেইল), দরকারে দুই লেখা (A/B) ([[Campaigns]]).
 */
class Campaign extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_campaigns';

    protected $fillable = ['company_id', 'branch_id', 'document_no', 'name', 'segment_id', 'road', 'subject', 'body', 'body_b', 'ab_share', 'ab_winner', 'send_at', 'status', 'planned', 'approved_by', 'approved_at', 'started_at', 'finished_at', 'cancel_reason', 'created_by'];

    protected function casts(): array
    {
        return ['ab_share' => 'integer', 'planned' => 'integer', 'send_at' => 'datetime', 'approved_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
