<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\CodeMap;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কোড মেলানোর খাতা — বাইরের সফটওয়্যারের অচেনা কোড তোলা, প্রস্তাব বানানো, মানুষের পাকা করা
 *    (নমুনা v6-এর পর্দা ২৫; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রস্তাব কেবল হুবহু মিলে, আর ঠিক একজন মিললে: ফোন (অঙ্কগুলো এক), বারকোড, নইলে নাম (বড়-ছোট হাতের অক্ষর বাদে)।
 *    দুজন মিললে প্রস্তাব নেই — "হাতে বাছুন" (পর্দার "দুজন তানভীর" সারি)।
 * ⛔ প্রস্তাব নিজে কিছু পাকা করে না। পাকা করেন `sales_intel.settings.manage`-এর মানুষ, কে কবে — ইতিহাসে।
 */
final class CodeBook
{
    /**
     * অচেনা কোডগুলো তালিকায় তোলা (আগে থেকে থাকলে নতুন সংকেত যোগ), প্রস্তাবসহ।
     *
     * @param  list<array{kind: string, code: string, name: ?string, phone: ?string, barcode: ?string}>  $missing
     */
    public function remember(ApiKey $key, array $missing): void
    {
        foreach ($missing as $m) {
            $row = CodeMap::query()->firstOrNew(['api_key_id' => $key->id, 'kind' => $m['kind'], 'their_code' => $m['code']]);
            if ($row->isMapped()) {
                continue;
            }
            $row->fill([
                'hint_name' => $m['name'] ?? $row->hint_name,
                'hint_phone' => $m['phone'] ?? $row->hint_phone,
                'hint_barcode' => $m['barcode'] ?? $row->hint_barcode,
            ]);
            [$suggested, $by] = $this->suggest($key, $row);
            $row->forceFill(['suggested_id' => $suggested, 'suggested_by' => $by]);
            if (! $row->exists) {
                $row->forceFill(['created_by' => $key->getAttribute('created_by')]);
            }
            $row->save();
        }
    }

    /**
     * মানুষের পাকা করা — আমাদের সারিটা সত্যিই এই কোম্পানির আর ঠিক রকমের কি না, আবার দেখে।
     *
     * @throws ValidationException
     */
    public function map(CodeMap $row, int $ourId, int $by): void
    {
        $target = $this->candidates($row->key, $row->kind)->find($ourId);
        if ($target === null) {
            throw ValidationException::withMessages(['our_id' => __('sales_intel::connect.not_found', ['what' => $row->kind])]);
        }
        $row->forceFill(['our_id' => $target->getKey(), 'mapped_at' => now(), 'mapped_by' => $by, 'updated_by' => $by])->save();
    }

    /**
     * যে সারিগুলোর মধ্যে বাছা যায় — চাবি একটা ডিস্ট্রিবিউটরের হলে দোকান কেবল তাঁর।
     *
     * @return Builder<Model>
     */
    public function candidates(ApiKey $key, string $kind): Builder
    {
        /** @var Builder<Model> $q */
        $q = match ($kind) {
            'distributor' => Distributor::query()->where('is_active', true)
                ->when($key->distributor_id !== null, fn ($w) => $w->whereKey($key->distributor_id)),
            'sr' => TeamMember::query()->where('position', 'sr')->where('is_active', true),
            'outlet' => Outlet::query()->where('is_active', true)
                ->when($key->distributor_id !== null, fn ($w) => $w->where('distributor_id', $key->distributor_id)),
            'product' => Product::query(),
            default => throw new \InvalidArgumentException("unknown code kind {$kind}"),
        };

        return $q;
    }

    /** @return array{0: ?int, 1: ?string} */
    private function suggest(ApiKey $key, CodeMap $row): array
    {
        $phone = self::digits($row->hint_phone);
        if ($phone !== '' && in_array($row->kind, ['distributor', 'sr', 'outlet'], true)) {
            $tail = substr($phone, -10);
            $hits = $this->candidates($key, $row->kind)->where('phone', 'like', '%'.substr($tail, -4))->get()
                ->filter(fn (Model $m) => str_ends_with(self::digits((string) $m->getAttribute('phone')), $tail));
            if ($hits->count() === 1) {
                return [(int) $hits->first()->getKey(), 'phone'];
            }
        }

        if ($row->kind === 'product') {
            foreach (array_filter([$row->hint_barcode, $row->their_code]) as $barcode) {
                $hits = Product::query()->where('barcode', $barcode)->limit(2)->get();
                if ($hits->count() === 1) {
                    return [(int) $hits->first()->getKey(), 'barcode'];
                }
            }
        }

        $name = trim((string) $row->hint_name);
        if ($name !== '') {
            $column = $row->kind === 'product' ? 'name_en' : 'name';
            $hits = $this->candidates($key, $row->kind)->whereRaw('lower('.$column.') = ?', [mb_strtolower($name)])->limit(2)->get();
            if ($hits->count() === 1) {
                return [(int) $hits->first()->getKey(), 'name'];
            }
        }

        return [null, null];
    }

    /** কেবল অঙ্ক — "01711-450921", "+8801711450921" একই ফোন */
    public static function digits(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }
}
