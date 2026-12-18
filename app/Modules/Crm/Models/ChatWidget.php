<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ওয়েবসাইটের চ্যাট-উইজেট — টোকেনই দরজা, বার্তা নামে নিজের শাখার ইনবক্সে ([[LiveChat]])। */
class ChatWidget extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'crm_chat_widgets';

    protected $fillable = ['company_id', 'branch_id', 'name', 'token', 'origins', 'greeting', 'hourly_cap', 'is_active', 'created_by',
        /* ⭐ তৃতীয় ফাঁক ১৪ — নিয়মের বট ([[ChatBot]]) */
        'bot_on', 'open_from', 'open_to', 'open_days', 'away_text', 'bot_kb', 'bot_asks_phone',
        /* ⭐ তৃতীয় ফাঁক ১৮ — পাতা-দেখা, সম্মতিতে ([[SiteTracker]]) */
        'track_on', 'track_consent_text'];

    protected $casts = ['is_active' => 'boolean', 'hourly_cap' => 'integer', 'bot_on' => 'boolean', 'bot_kb' => 'boolean', 'bot_asks_phone' => 'boolean', 'open_days' => 'array', 'track_on' => 'boolean'];

    /** @return list<string> */
    public function originList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->origins) ?: [])));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
