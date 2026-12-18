<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ ফাঁক ২৬৫ — বসানো যন্ত্রের একবার সরানো বা হাতবদল */
class EquipmentMove extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_equipment_moves';

    protected $fillable = ['company_id', 'equipment_id', 'moved_on', 'from_customer', 'from_phone', 'from_location', 'to_customer', 'to_phone', 'to_location', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['moved_on' => 'date'];
    }
}
