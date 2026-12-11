<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ পুরনো যন্ত্রের গ্রেড — কোম্পানির নিজের সারি, enum নয় (মালিক, ১১ ডিসেম্বর ২০২৬; NEXUS-এর একই নিয়ম)।
 *
 * ⓘ কেনার সময় যন্ত্রটা একটা গ্রেড পায়; QC-তে গ্রেড নামতে পারে ([[SerialNumberService::passQc()]])। দাম-গাইড
 *   (মডেল × গ্রেড) এই সারির উপর দাঁড়াবে।
 */
class UsedGrade extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'inv_used_grades';

    /**
     * ⓘ শুরুর চারটা — নতুন কোম্পানিতে [[ensureFor()]] বসায়; মাইগ্রেশনে একই তালিকা হাতে লেখা।
     *
     * @var list<array{code: string, name_bn: string, name_en: string, sort: int}>
     */
    public const DEFAULTS = [
        ['code' => 'A', 'name_bn' => 'প্রায় নতুন', 'name_en' => 'Like new', 'sort' => 1],
        ['code' => 'B', 'name_bn' => 'ভালো', 'name_en' => 'Good', 'sort' => 2],
        ['code' => 'C', 'name_bn' => 'চলনসই', 'name_en' => 'Fair', 'sort' => 3],
        ['code' => 'D', 'name_bn' => 'যন্ত্রাংশের জন্য', 'name_en' => 'For parts', 'sort' => 4],
    ];

    protected $fillable = ['company_id', 'code', 'name_bn', 'name_en', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function name(): string
    {
        /* ⓘ বাংলা নাম ঐচ্ছিক — না থাকলে ইংরেজিটা */
        return app()->getLocale() === 'bn' && filled($this->name_bn) ? $this->name_bn : $this->name_en;
    }

    /**
     * ⓘ এই কোম্পানির গ্রেড না থাকলে শুরুর চারটা বসাও — মাইগ্রেশনের পরে খোলা কোম্পানির জন্য। ⚠️ একটাও থাকলে কিছু
     *   করে না: দোকান যা মুছেছে তা ফিরিয়ে আনা হয় না।
     */
    public static function ensureFor(?int $companyId = null): void
    {
        $companyId ??= CompanyContext::id();

        if ($companyId === null || static::query()->withoutGlobalScopes()->where('company_id', $companyId)->exists()) {
            return;
        }

        foreach (self::DEFAULTS as $grade) {
            static::query()->create($grade + ['company_id' => $companyId, 'is_active' => true]);
        }
    }
}
