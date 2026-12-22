<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\User;
use App\Modules\Sales\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ⭐ দোকান যাচাই — মাঠে একটা দোকানে একবার যাওয়া, আর যা জানা গেল (মালিক, ২১ ডিসেম্বর ২০২৬; [[ShopVisits]])।
 *
 * ⓘ প্রশ্নগুলো কোম্পানির নিজের প্লেবুক থেকে ([[Playbook]]) — উত্তর `answers`-এ, প্রশ্নের id ধরে। দোকান = লিড (গ্রাহক নয়),
 *   ফোন নম্বর ধরে খোঁজা/নতুন। পরের সাক্ষাৎ CRM-এর কাজ হয়ে বসে (`followup_activity_id`)।
 */
class ShopVisit extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use SoftDeletes;

    public const INTEREST = ['hot', 'warm', 'cold'];

    public const SOURCES = ['field', 'paper'];

    /** ছবির ধরন — দোকানের ছবি আর কাগজে ভরা ফর্মের ছবি আলাদা ([[AttachmentEngine]]) */
    public const PHOTO_SHOP = 'crm_shop_visit';

    public const PHOTO_PAPER = 'crm_shop_visit_paper';

    public const DECIDES = ['same', 'owner', 'partner'];

    public const NEXT_STEPS = ['revisit', 'phone_demo', 'setup'];

    /** কাগজের ফর্মের প্রস্তাবের ঘর — যেটা টিক দেওয়া হলো */
    public const PACKAGES = ['one_branch', 'multi_branch', 'retail_wholesale', 'exchange', 'barcode_printer', 'receipt_printer', 'old_data', 'online_shop'];

    protected $table = 'crm_shop_visits';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'lead_id', 'playbook_id', 'surveyed_by', 'visited_at', 'source', 'near_reason', 'score',
        'shop_name', 'owner_name', 'phone', 'whatsapp', 'address', 'web_page', 'spoke_with', 'decides',
        'lat', 'lng', 'gps_accuracy_m', 'answers', 'own_words',
        'package', 'users_count', 'offered_price', 'setup_fee', 'proposal_note',
        'interest', 'leaflet_given', 'demo_shown', 'next_step', 'next_visit_at', 'best_call_time', 'objections', 'followup_activity_id',
        'consent', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'visited_at' => 'datetime',
            'next_visit_at' => 'datetime',
            'answers' => 'array',
            'package' => 'array',
            'offered_price' => 'decimal:4',
            'setup_fee' => 'decimal:4',
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'leaflet_given' => 'boolean',
            'demo_shown' => 'boolean',
            'consent' => 'boolean',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function surveyor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'surveyed_by');
    }

    /** @return BelongsTo<Playbook, $this> */
    public function playbook(): BelongsTo
    {
        return $this->belongsTo(Playbook::class);
    }

    /** তালিকা আর খোঁজে নাম — "DJ-0001 · দোকানের নাম" */
    public function nameWithPoint(): string
    {
        return $this->document_no.' · '.$this->shop_name;
    }
}
