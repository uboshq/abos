<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ফর্মে একবারের জমা — লিড হলো, আগের লিডে জুড়ল, নাকি স্প্যাম/সীমা পেরোনো বলে রাখা।
 */
class WebFormEntry extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_web_form_entries';

    public $timestamps = false;

    protected $fillable = ['company_id', 'form_id', 'landing_page_id', 'payload', 'utm', 'ip_hash', 'status', 'lead_id', 'at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'utm' => 'array', 'at' => 'datetime'];
    }
}
