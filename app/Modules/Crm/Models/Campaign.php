<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\ShowsItselfForSigning;
use Illuminate\Database\Eloquent\Model;

/**
 * একটা প্রচারণা — এক শাখা, এক ভাগ, এক পথ (SMS/ইমেইল), দরকারে দুই লেখা (A/B) ([[Campaigns]]).
 */
class Campaign extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    /* ⛔ শাখার দেয়াল — অন্য শাখার প্রচারণা পর্দার কোনো পথে খোলে না ([[CampaignController]]) */
    use ScopedToUserBranch;

    protected $table = 'crm_campaigns';

    protected $fillable = ['company_id', 'branch_id', 'document_no', 'name', 'segment_id', 'road', 'subject', 'body', 'body_b', 'ab_share', 'ab_winner', 'track', 'send_at', 'status', 'planned', 'approved_by', 'approved_at', 'started_at', 'finished_at', 'cancel_reason', 'created_by'];

    protected function casts(): array
    {
        return ['track' => 'boolean', 'ab_share' => 'integer', 'planned' => 'integer', 'send_at' => 'datetime', 'approved_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** ⓘ সইয়ের ইনবক্সে কাগজের নম্বর */
    public function drillDocumentNo(): string
    {
        return (string) $this->document_no;
    }

    public function drillLabel(): string
    {
        return __('crm::campaign.paper_title');
    }

    /** ⭐ সইকারী যা দেখে পাঠাবেন — কাকে, কোন পথে, কত জনকে, কী লেখা ([[ShowsItselfForSigning]]) */
    public function signingSheet(): array
    {
        $segment = Segment::query()->whereKey($this->segment_id)->value('name');
        $facts = [
            ['label' => __('crm::campaign.name'), 'value' => (string) $this->name],
            ['label' => __('crm::campaign.road'), 'value' => (string) __('crm::campaign.roads.'.$this->road)],
            ['label' => __('crm::campaign.segment'), 'value' => (string) ($segment ?? '')],
            ['label' => __('crm::campaign.planned'), 'value' => (string) ($this->planned ?? '')],
            ['label' => __('crm::campaign.send_at'), 'value' => (string) ($this->send_at?->format('d M Y, H:i') ?? __('crm::campaign.asap'))],
            ['label' => __('crm::campaign.subject'), 'value' => (string) ($this->subject ?? '')],
            ['label' => __('crm::campaign.body'), 'value' => (string) $this->body],
            ['label' => __('crm::campaign.body_b'), 'value' => $this->body_b !== null ? $this->body_b.' ('.$this->ab_share.'%)' : ''],
        ];

        return ['facts' => array_values(array_filter($facts, fn (array $f) => trim((string) $f['value']) !== '')), 'columns' => [], 'rows' => []];
    }
}
