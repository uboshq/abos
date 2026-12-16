<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * জ্ঞানভাণ্ডারের লেখা — ভেতরের বা গ্রাহকের জন্য ([[Knowledge]])। status: draft, published, retired।
 */
class KbArticle extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_kb_articles';

    protected $fillable = ['company_id', 'title', 'category', 'body', 'status', 'for_customers', 'views', 'helpful', 'not_helpful', 'published_at', 'created_by'];

    protected function casts(): array
    {
        return ['for_customers' => 'boolean', 'views' => 'integer', 'helpful' => 'integer', 'not_helpful' => 'integer', 'published_at' => 'datetime'];
    }
}
