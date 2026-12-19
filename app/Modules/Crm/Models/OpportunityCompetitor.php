<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * সুযোগে একজন প্রতিযোগী, আর তাঁর দাম জানা থাকলে।
 */
class OpportunityCompetitor extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_opportunity_competitors';

    protected $fillable = ['company_id', 'opportunity_id', 'competitor', 'their_price', 'note'];

    protected function casts(): array
    {
        return ['their_price' => 'decimal:4'];
    }
}
