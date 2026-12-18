<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ধাপ => পূর্বাভাসের শ্রেণি (pipeline / best_case / commit / omitted); না লিখলে সম্ভাবনা দেখে ঠিক হয়।
 */
class ForecastCategory extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_forecast_categories';

    protected $fillable = ['company_id', 'stage_id', 'category'];
}
