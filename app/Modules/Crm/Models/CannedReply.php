<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * তৈরি উত্তর — "/" দিয়ে ডাকা ছোট নাম, {name} {ticket} {agent} বসে যায়। মালিক না থাকলে সবার, থাকলে শুধু তাঁর।
 */
class CannedReply extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_canned_replies';

    protected $fillable = ['company_id', 'shortcut', 'title', 'body', 'category', 'owner_user_id', 'is_active', 'uses'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'uses' => 'integer'];
    }
}
