<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** একবার দেখা — কোটেশনের লিংক বা ভাগ করা PDF; কখন, কত সেকেন্ড ([[DocViews]])। IP কেবল sha256। */
class DocView extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_doc_views';

    protected $fillable = ['company_id', 'quote_link_id', 'shared_doc_id', 'viewed_at', 'seconds', 'last_beat_at', 'ip_hash', 'agent'];

    protected $hidden = ['ip_hash'];

    protected $casts = ['viewed_at' => 'datetime', 'last_beat_at' => 'datetime', 'seconds' => 'integer'];
}
