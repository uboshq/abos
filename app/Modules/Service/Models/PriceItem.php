<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ S5 — সেবার দামের তালিকার এক সারি (পরিকল্পনার অংশ ১০)।
 * ⓘ মজুরি এখানে; যন্ত্রাংশ মজুদের পণ্য (দাম তার বিক্রয়মূল্য থেকে, প্রস্তাবের সময়)। ব্র্যান্ড/মডেল খালি = সব যন্ত্রে।
 */
class PriceItem extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_price_items';

    protected $fillable = ['company_id', 'device_type', 'brand', 'model', 'name', 'fault', 'labour_price', 'part_product_id',
        'minutes', 'warranty_days', 'steps', 'is_active', 'commission', 'kit', 'created_by'];

    protected function casts(): array
    {
        return ['kit' => 'array', 'commission' => 'decimal:4', 'labour_price' => 'decimal:4', 'minutes' => 'integer', 'warranty_days' => 'integer', 'is_active' => 'boolean'];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'part_product_id');
    }

    /** ⓘ এই যন্ত্রে যা খাটে: একই ব্র্যান্ড/মডেল, অথবা খালি (সব যন্ত্র); মডেলের নিজেরটা আগে */
    public function scopeFor(Builder $q, JobCard $job): Builder
    {
        $brand = trim((string) $job->brand);
        $model = trim((string) $job->model);

        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('device_type')->orWhere('device_type', $job->device_type))
            ->where(fn ($w) => $w->whereNull('brand')->orWhere('brand', $brand))
            ->where(fn ($w) => $w->whereNull('model')->orWhere('model', $model))
            ->orderByRaw('model is null')->orderByRaw('brand is null')->orderBy('name');
    }

    /**
     * ⭐ ফাঁক ৯৪ — এই কাজের সব যন্ত্রাংশ: মূলটা (১টা) আর কিটের বাকিগুলো সংখ্যাসহ; চালু নয় বা সেবা-পণ্য হলে বাদ।
     *
     * @return list<array{product: Product, qty: string}>
     */
    public function partLines(): array
    {
        $out = [];
        if ($this->part !== null) {
            $out[] = ['product' => $this->part, 'qty' => '1'];
        }
        $kit = collect((array) ($this->kit ?? []))->filter(fn ($k) => is_array($k) && isset($k['product_id'], $k['qty']));
        if ($kit->isNotEmpty()) {
            $products = Product::query()->whereKey($kit->pluck('product_id')->all())->get()->keyBy('id');
            foreach ($kit as $k) {
                $p = $products->get((int) $k['product_id']);
                if ($p !== null && ! $p->isService()) {
                    $out[] = ['product' => $p, 'qty' => (string) $k['qty']];
                }
            }
        }

        return $out;
    }

    /** ⓘ ফর্মের জন্য কিট লেখায়: প্রতি লাইনে "কোড সংখ্যা" */
    public function kitText(): string
    {
        $kit = collect((array) ($this->kit ?? []));
        if ($kit->isEmpty()) {
            return '';
        }
        $codes = Product::query()->whereKey($kit->pluck('product_id')->all())->pluck('code', 'id');

        return $kit->map(fn ($k) => ($codes[(int) ($k['product_id'] ?? 0)] ?? '?').' '.rtrim(rtrim((string) ($k['qty'] ?? '1'), '0'), '.'))->implode("\n");
    }

    public function label(): string
    {
        return trim(implode(' ', array_filter([$this->brand, $this->model]))).($this->brand || $this->model ? ' — ' : '').$this->name;
    }
}
