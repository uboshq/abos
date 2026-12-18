<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** ⭐ ফাঁক ২৩৪ — মডেলের সার্ভিস বুলেটিন: ব্র্যান্ড (ফাঁকা = সব) আর মডেলের অংশ মিললে কাজের পাতায় দেখা যায়। */
class Bulletin extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_bulletins';

    protected $fillable = ['company_id', 'brand', 'model_match', 'title', 'body', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return Collection<int, self> কাজের যন্ত্রের সাথে মেলা চালু বুলেটিন (বড়-ছোট হাতের অক্ষর এক) */
    public static function forJob(JobCard $job): Collection
    {
        $model = mb_strtolower(trim((string) $job->model));
        $brand = mb_strtolower(trim((string) $job->brand));
        if ($model === '') {
            return new Collection;
        }

        return self::query()->where('is_active', true)->latest('id')->limit(200)->get()
            ->filter(fn (self $b) => str_contains($model, mb_strtolower(trim($b->model_match)))
                && ($b->brand === null || $b->brand === '' || mb_strtolower(trim($b->brand)) === $brand))
            ->take(5)->values();
    }
}
