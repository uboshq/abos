<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি B2 — একটা খালি ঘরের খবর একজন অপেক্ষার মানুষকে ([[WaitlistEngine::slotFreed()]]); একই ঘরে একজনকে একবারই।
 */
class WaitlistOffer extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_waitlist_offers';

    protected $guarded = ['id', 'public_id', 'company_id'];

    // ⓘ সময়গুলো UTC-র ঘড়িতে জমা (বুকিংয়ের মতো) — cast নেই, পড়ার সময় 'UTC' ধরে পার্স
}
