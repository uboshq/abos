<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Core\Support\CompanyContext;
use App\Modules\Sales\Services\CounterFeatures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ ফার্মেসির ডাক্তার (মালিক, ১৮ ডিসেম্বর ২০২৬) — প্রেসক্রিপশনের ডাক্তারকে তালিকা থেকে বাছা, বারবার লিখতে হয় না।
 *
 * @property int $id
 * @property string $name
 * @property ?string $designation
 * @property ?string $specialty
 * @property ?string $bmdc_no
 * @property ?string $chamber
 * @property ?string $phone
 * @property bool $is_active
 */
class Doctor extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'sal_doctors';

    protected $fillable = ['company_id', 'name', 'designation', 'specialty', 'bmdc_no', 'chamber', 'phone', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** "নাম, পদবি" — পদবি না থাকলে কেবল নাম */
    public function label(): string
    {
        return $this->designation !== null && trim($this->designation) !== ''
            ? $this->name.', '.$this->designation
            : $this->name;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * ⭐ কাউন্টারের তালিকা — চালু ডাক্তার, নামে সাজানো; `find` = খোঁজার লেখা (নাম, পদবি, বিশেষজ্ঞতা, ফোন, BMDC — ছোট হাতে)।
     *
     * @return list<array{id: int, name: string, designation: string, specialty: string, phone: string, bmdc: string, find: string}>
     */
    public static function forCounter(): array
    {
        return self::query()->active()->orderBy('name')->get()
            ->map(fn (self $d): array => [
                'id' => (int) $d->id,
                'name' => $d->name,
                'designation' => (string) $d->designation,
                'specialty' => (string) $d->specialty,
                'phone' => (string) $d->phone,
                'bmdc' => (string) $d->bmdc_no,
                'find' => mb_strtolower(implode(' ', array_filter([$d->name, $d->designation, $d->specialty, $d->phone, $d->bmdc_no]))),
            ])->values()->all();
    }

    /** মেনুর সারি — কেবল ফার্মেসি-ধরনের দোকানে ([[CounterFeatures::isPharmacy()]]) */
    public static function shownInMenu(): bool
    {
        return rescue(fn (): bool => app(CounterFeatures::class)->isPharmacy(CompanyContext::branchId()), false, false);
    }
}
