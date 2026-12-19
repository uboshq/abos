<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ একটা ক্লাস (পরিকল্পনা §13 সারি ১০) — কর্মী আর রুম ধরা থাকে ঘর-বুকিংয়ে ($appointment_id), আসন $seats-টা।
 * প্রতিটা আসন অতিথির নিজের বুকিং (bw_appointments.class_session_id) — [[\App\Modules\Beauty\Booking\ClassSeats]]।
 */
class ClassSession extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const OPEN = 'open';

    public const CANCELLED = 'cancelled';

    protected $table = 'bw_class_sessions';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected $casts = ['seats' => 'integer', 'price' => 'decimal:4'];
}
