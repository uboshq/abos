<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** ⭐ প্ল্যাটফর্মের ঘোষণা — সব কোম্পানির পর্দার মাথায় (খবর, রক্ষণাবেক্ষণ, নতুন সংস্করণ) */
final class PlatformAnnouncement extends Model
{
    use \App\Core\Concerns\IsAudited;

    public const KINDS = ['news', 'maintenance', 'release'];

    public const LEVELS = ['info', 'warning', 'danger'];

    protected $fillable = ['kind', 'level', 'title', 'body', 'version', 'platform_plan_id', 'starts_at', 'ends_at', 'created_by', 'withdrawn_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /** ⓘ এই মুহূর্তে চালু, এই কোম্পানির প্ল্যানের জন্য */
    public static function liveFor(?Company $company): Builder
    {
        return self::query()->whereNull('withdrawn_at')->where('starts_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($q) => $q->whereNull('platform_plan_id')->orWhere('platform_plan_id', $company?->platform_plan_id))
            ->latest('starts_at');
    }
}
