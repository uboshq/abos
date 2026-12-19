<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * প্রচারণার মেইলের একটা ক্লিক ([[CampaignTracking]]) — শুধু যোগ হয়, বদলায় না।
 */
class CampaignClick extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_campaign_clicks';

    public $timestamps = false;

    protected $fillable = ['company_id', 'campaign_id', 'send_id', 'link_no', 'url', 'at'];

    protected function casts(): array
    {
        return ['link_no' => 'integer', 'at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('A click is never edited.');
        });
    }
}
