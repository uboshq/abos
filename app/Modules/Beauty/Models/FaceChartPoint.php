<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — ক্লিনিক্যালের মুখের চার্টের এক জায়গা (সারি 97; [[\App\Core\Engines\VisitRecord\VisitRecordEngine::chart()]])।
 * ⛔ নোট স্বাস্থ্যের তথ্য: এনক্রিপ্ট করা, `$hidden`, অডিটের সারিতে যায় না।
 */
class FaceChartPoint extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_face_chart_points';

    protected $fillable = ['appointment_line_id', 'zone', 'product_id', 'batch_id', 'amount', 'unit', 'note', 'created_by'];

    protected $hidden = ['note'];

    protected function casts(): array
    {
        return ['note' => 'encrypted', 'amount' => 'decimal:3'];
    }

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['note'];
    }
}
