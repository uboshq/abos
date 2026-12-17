<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪১ — এই যন্ত্রাংশ এই ব্র্যান্ড/মডেলে লাগে (`model` ফাঁকা = ব্র্যান্ডের সব মডেলে)।
 */
class PartFit extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_part_fits';

    protected $fillable = ['company_id', 'product_id', 'brand', 'model', 'note', 'created_by'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * ⓘ এই কাজের যন্ত্রে লাগা যন্ত্রাংশ — মডেল মিলে যাওয়াগুলো আগে, তারপর ব্র্যান্ডের সবগুলোয় লাগা; বড়-ছোট হাতের অক্ষর মানে না।
     *
     * @return Collection<int, Product>
     */
    public static function forDevice(?string $brand, ?string $model, int $limit = 40): Collection
    {
        $brand = mb_strtolower(trim((string) $brand));
        if ($brand === '') {
            return collect();
        }
        $model = mb_strtolower(trim((string) $model));

        return self::query()->with('product')->whereRaw('LOWER(brand) = ?', [$brand])
            ->where(fn ($q) => $q->whereNull('model')->when($model !== '', fn ($w) => $w->orWhereRaw('LOWER(model) = ?', [$model])))
            ->get()->sortBy(fn (self $f) => $f->model === null ? 1 : 0)
            ->map(fn (self $f) => $f->product)->filter()->unique('id')->take($limit)->values();
    }
}
