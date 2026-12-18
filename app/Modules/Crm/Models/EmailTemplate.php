<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ১:১ মেইলের তৈরি লেখা — {name} {agent} {company} {deal} বসে ([[SalesEmails]])। */
class EmailTemplate extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_email_templates';

    protected $fillable = ['company_id', 'owner_user_id', 'name', 'subject', 'body', 'uses', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean', 'uses' => 'integer'];
}
