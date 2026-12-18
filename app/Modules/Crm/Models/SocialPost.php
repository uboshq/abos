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
 * কোম্পানির ফেসবুক পেজে একটা পোস্ট ([[SocialPosts]]) — সইকারী লেখাটা হুবহু দেখে সই দেন।
 */
class SocialPost extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;
    /* ⛔ শাখার দেয়াল — অন্য শাখার পোস্ট পর্দার কোনো পথে খোলে না */
    use ScopedToUserBranch;

    protected $table = 'crm_social_posts';

    protected $fillable = ['company_id', 'branch_id', 'network', 'message', 'link', 'publish_at', 'status', 'external_id', 'error', 'tries', 'approved_by', 'approved_at', 'published_at', 'created_by'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'approved_at' => 'datetime', 'published_at' => 'datetime', 'tries' => 'integer'];
    }

    public function drillDocumentNo(): string
    {
        return 'SP-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function drillLabel(): string
    {
        return __('crm::social.paper_title');
    }

    /** ⭐ সইকারী যা দেখে সই দেবেন — পেজে ঠিক কী যাবে, কখন ([[ShowsItselfForSigning]]) */
    public function signingSheet(): array
    {
        $facts = [
            ['label' => __('crm::social.network'), 'value' => __('crm::social.networks.' . ($this->network ?: 'facebook'))],
            ['label' => __('crm::social.when'), 'value' => (string) ($this->publish_at?->format('d M Y, H:i') ?? __('crm::social.asap'))],
            ['label' => __('crm::social.message'), 'value' => (string) $this->message],
            ['label' => __('crm::social.link'), 'value' => (string) ($this->link ?? '')],
        ];

        return ['facts' => array_values(array_filter($facts, fn (array $f) => trim((string) $f['value']) !== '')), 'columns' => [], 'rows' => []];
    }
}
