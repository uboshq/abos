<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** নিজের বানানো CRM রিপোর্ট — জিনিস, কলাম, ছাঁকনি, ভাগ ([[ReportBuilder]])। দেখার দেয়াল চালানোর মানুষের, বানানোর মানুষের নয়। */
class SavedReport extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_saved_reports';

    protected $fillable = ['company_id', 'owner_user_id', 'name', 'object', 'settings', 'is_shared'];

    protected $casts = ['settings' => 'array', 'is_shared' => 'boolean'];
}
