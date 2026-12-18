<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * অভিযোগ ↔ বিক্রয়-ফেরতের জোড় ([[TicketReturns]])। ফেরতের কাগজ Sales-এর নিজের।
 */
class TicketReturn extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_ticket_returns';

    protected $fillable = ['company_id', 'ticket_id', 'sales_return_id', 'linked_by'];
}
