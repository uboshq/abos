<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Support\Imei;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;

/**
 * ⭐ ওয়ারেন্টি যাচাই, জমার সময়েই (পরিকল্পনার অংশ ২)।
 *
 * ⓘ IMEI/সিরিয়াল মজুদের খাতায় খোঁজা হয় ([[SerialIdentifier]] — IMEI ১, ২, সিরিয়াল, MAC সব এক জায়গায়)। পাওয়া গেলে আর বিক্রি
 *   হয়ে থাকলে যন্ত্রটা "নিজের বিক্রি"; না পেলে "বাইরের যন্ত্র"। নতুন হতে বিক্রিতে পণ্যের ওয়ারেন্টি = ব্র্যান্ডের, পুরোনো
 *   (ব্যবহৃত) হলে দোকানের নিজের ওয়ারেন্টি ([[SerialNumberService::issue()]] যেভাবে `warranty_to` লেখে)।
 * ⛔ পানি, খোলা, ভাঙা বা বাঁকা থাকলে ওয়ারেন্টি বাতিল — যন্ত্র তখন "টাকা নিয়ে সারাই" (আন্তর্জাতিক সাধারণ শর্ত)।
 * ⓘ নতুন কিছু লেখে না — কেবল পড়ে আর রায় দেয়।
 */
final class WarrantyCheck
{
    /**
     * @param  list<string>  $conditions  জমার সময়ের বাইরের অবস্থা ([[JobCard::CONDITIONS]])
     * @return array{piece: ?SerialNumber, own_sale: bool, sold_on: ?Carbon, warranty_kind: ?string, warranty_to: ?Carbon,
     *   under_warranty: bool, void: bool, void_reasons: list<string>, kind: string, kinds: list<string>, imei_valid: ?bool,
     *   brand: ?string, model: ?string, color: ?string, rework_of: ?JobCard, rework_void: bool}
     */
    public function check(?string $code, array $conditions = [], ?Carbon $on = null): array
    {
        $on ??= Carbon::today();
        $code = $code === null ? '' : SerialIdentifier::normalise($code);
        $piece = $code === '' ? null : $this->find($code);

        $ownSale = $piece !== null && $piece->status === SerialNumber::SOLD;
        $under = $ownSale && $piece->underWarranty($on);
        $reasons = array_values(array_intersect(JobCard::VOIDS_WARRANTY, $conditions));
        $void = $under && $reasons !== [];

        $kind = match (true) {
            ! $ownSale => JobCard::OUTSIDE,
            $under && ! $void => JobCard::OWN_REPAIR,
            default => JobCard::OWN_PAID,
        };

        // ⭐ ফাঁক ৭ — আমাদের আগের মেরামতের ওয়ারেন্টিতে ফেরত (একই IMEI/সিরিয়াল, হস্তান্তর হয়েছে, মেরামতের ওয়ারেন্টি আজও চলছে)।
        //   ⓘ তখন সারাই আমাদের খরচে — নিজেরা সারাই; একই সমস্যা না হলে মানুষ টাকার কাজ বাছতে পারেন। ⛔ পানি/খোলা/ভাঙা থাকলে
        //   এই ওয়ারেন্টিও বাতিল (কারখানার ওয়ারেন্টির একই শর্ত)।
        $rework = $code === '' ? null : $this->lastRepair($code, $on);
        $reworkReasons = $rework === null ? [] : $reasons;
        $kinds = $kind === JobCard::OWN_REPAIR ? [JobCard::OWN_REPAIR, JobCard::OWN_RMA] : [$kind];
        if ($rework !== null && $reworkReasons === [] && $kind !== JobCard::OWN_REPAIR) {
            $kinds = [JobCard::OWN_REPAIR, $kind];
            $kind = JobCard::OWN_REPAIR;
        }

        return [
            'piece' => $piece,
            'own_sale' => $ownSale,
            'sold_on' => $ownSale ? $piece->issued_on : null,
            'warranty_kind' => $ownSale && $piece->warranty_to !== null
                ? ($piece->item_condition === SerialNumber::USED ? JobCard::SHOP_WARRANTY : JobCard::BRAND_WARRANTY)
                : null,
            'warranty_to' => $ownSale ? $piece->warranty_to : null,
            'under_warranty' => $under,
            'void' => $void,
            'void_reasons' => $void ? $reasons : [],
            'kind' => $kind,
            // ⓘ মানুষ যা বাছতে পারেন: ওয়ারেন্টিতে থাকলে নিজেরা সারাই বা ব্র্যান্ডে পাঠাই; মেরামতের ওয়ারেন্টিতে ফেরতে নিজেরা বা টাকার কাজ
            'kinds' => $kinds,
            'rework_of' => $rework,
            'rework_void' => $rework !== null && $reworkReasons !== [],
            'imei_valid' => preg_match('/^\d{15}$/', $code) === 1 ? Imei::valid($code) : null,
            'brand' => $piece?->product?->brandRow?->name_en ?? (is_string($piece?->product?->brand) ? $piece->product->brand : null),
            'model' => $piece?->product?->name('en'),
            'color' => $piece?->color,
        ];
    }

    /**
     * ⓘ এই যন্ত্রের শেষ হস্তান্তর হওয়া কাজ, যার মেরামতের ওয়ারেন্টি আজও চলছে। ⓘ শাখার দেয়াল ছাড়া — অন্য শাখায় সারানো যন্ত্রও
     *   ওয়ারেন্টিতে আসে; কোম্পানির দেয়াল থাকে।
     */
    private function lastRepair(string $code, Carbon $on): ?JobCard
    {
        return JobCard::query()->withoutGlobalScope('user-branch')
            ->where('status', JobCard::DELIVERED)->whereDate('repair_warranty_to', '>=', $on->toDateString())
            ->where(fn ($q) => $q->where('imei1', $code)->orWhere('imei2', $code)->orWhere('serial_no', $code))
            ->orderByDesc('delivered_at')->orderByDesc('id')->first();
    }

    private function find(string $code): ?SerialNumber
    {
        $id = SerialIdentifier::query()->where('value', $code)->orderByDesc('id')->value('serial_number_id');

        return $id === null ? null : SerialNumber::query()->with('product.brandRow')->find($id);
    }
}
