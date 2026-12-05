<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\EntryService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ এক এন্ট্রির পাঠানো তথ্য — ফোন, বাইরের API আর Excel, তিন দরজার একই পাহারা (নমুনা v4-এর পর্দা ১৯, ২১, ২২; মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ওয়েবের পর্দার ([[EntryController]]) একই নিয়ম: ডিস্ট্রিবিউটর, SR, রুট আর দোকান এই কোম্পানির (কোম্পানির ছাঁকা মডেল — অন্য কোম্পানির
 *   id/কোড মানে "নেই"); দোকান আর রুট একই ডিস্ট্রিবিউটরের। টাকার হিসাব সার্ভারেই ([[EntryService::save()]] → EntryCalculator) —
 *   পাঠানো টাকা নয়, পরিমাণ × দর।
 * ⓘ বাইরের দরজা id জানে না, কোড জানে — তাই দুটোই নেয়: `distributor_id` বা `distributor` (কোড), `product_id` বা `product` (কোড)।
 * ⛔ দর না পাঠালে পণ্যের নিজের দর (সেকেন্ডারি/ডেলিভারি/ফেরত = বিক্রয়দর TP, প্রাইমারি = ক্রয়দর DP) — পর্দার একই উৎস।
 */
final class EntryPayload
{
    /**
     * @param  array<string, mixed>  $in
     * @param  int|null  $onlyDistributor  বাইরের চাবি একটা ডিস্ট্রিবিউটরের হলে — অন্যেরটা "নেই"
     * @return array<string, mixed> [[EntryService::save()]]-এর তথ্য
     *
     * @throws ValidationException
     */
    public function resolve(array $in, string $source, ?int $onlyDistributor = null): array
    {
        $v = Validator::make($in, [
            'kind' => ['required', Rule::in(Entry::KINDS)],
            'mode' => ['nullable', Rule::in(Entry::MODES)],
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'distributor_id' => ['nullable', 'integer', 'required_without:distributor'],
            'distributor' => ['nullable', 'string', 'max:32', 'required_without:distributor_id'],
            'sr_member_id' => ['nullable', 'integer'],
            'sr' => ['nullable', 'string', 'max:32'],
            'route_id' => ['nullable', 'integer'],
            'outlet_id' => ['nullable', 'integer'],
            'outlet' => ['nullable', 'string', 'max:32'],
            'reference' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:1000'],
            'outlet_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'method' => ['nullable', Rule::in(EntryService::METHODS)],
            'bank_name' => ['nullable', 'string', 'max:64'],
            'gross' => ['nullable', 'numeric', 'min:0'],
            'return' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'lines' => ['nullable', 'array', 'max:300'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.product' => ['nullable', 'string', 'max:64'],
            'lines.*.qty' => ['required', 'numeric', 'min:0'],
            'lines.*.qty_returned' => ['nullable', 'numeric', 'min:0'],
            'lines.*.qty_free' => ['nullable', 'numeric', 'min:0'],
            'lines.*.qty_reached' => ['nullable', 'numeric', 'min:0'],
            'lines.*.rate' => ['nullable', 'numeric', 'min:0'],
            'lines.*.reason' => ['nullable', 'string', 'max:12'],
            'lines.*.outlet_id' => ['nullable', 'integer'],
        ]);
        $v->validate();

        $kind = (string) $in['kind'];
        $mode = (string) ($in['mode'] ?? (empty($in['lines']) ? 'value' : 'product'));

        $distributor = $this->find(Distributor::query()->where('is_active', true), $in['distributor_id'] ?? null, $in['distributor'] ?? null, 'distributor');
        if ($onlyDistributor !== null && (int) $distributor->id !== $onlyDistributor) {
            throw ValidationException::withMessages(['distributor' => __('sales_intel::connect.not_your_distributor')]);
        }

        $sr = ($in['sr_member_id'] ?? $in['sr'] ?? null) !== null
            ? $this->find(TeamMember::query()->where('position', 'sr'), $in['sr_member_id'] ?? null, $in['sr'] ?? null, 'sr')
            : null;
        $route = isset($in['route_id'])
            ? SalesRoute::query()->where('distributor_id', $distributor->id)->find((int) $in['route_id'])
                ?? throw ValidationException::withMessages(['route_id' => __('sales_intel::connect.not_found', ['what' => 'route'])])
            : null;
        $outlet = ($in['outlet_id'] ?? $in['outlet'] ?? null) !== null
            ? $this->find(Outlet::query()->where('distributor_id', $distributor->id), $in['outlet_id'] ?? null, $in['outlet'] ?? null, 'outlet')
            : null;

        $lines = [];
        foreach (array_values((array) ($in['lines'] ?? [])) as $i => $l) {
            if (bccomp((string) $l['qty'], '0', 3) <= 0 && bccomp((string) ($l['qty_returned'] ?? '0'), '0', 3) <= 0) {
                continue;
            }
            $product = $this->product($l, $i);
            $lines[] = [
                'product_id' => $product->id,
                'outlet_id' => isset($l['outlet_id']) ? (Outlet::query()->where('distributor_id', $distributor->id)->find((int) $l['outlet_id'])?->id
                    ?? throw ValidationException::withMessages(["lines.{$i}.outlet_id" => __('sales_intel::connect.not_found', ['what' => 'outlet'])])) : null,
                'qty' => (string) $l['qty'],
                'qty_returned' => (string) ($l['qty_returned'] ?? '0'),
                'qty_free' => (string) ($l['qty_free'] ?? '0'),
                'qty_reached' => isset($l['qty_reached']) ? (string) $l['qty_reached'] : null,
                'reason' => $l['reason'] ?? null,
                'rate' => isset($l['rate']) ? (string) $l['rate'] : (string) ($kind === 'primary' ? $product->purchase_price : $product->sale_price),
            ];
        }

        return [
            'kind' => $kind,
            'mode' => $mode,
            'entry_date' => (string) $in['entry_date'],
            'distributor_id' => $distributor->id,
            'sr_member_id' => $sr?->id,
            'route_id' => $route?->id,
            'outlet_id' => $outlet?->id,
            'source' => $source,
            'reference' => $in['reference'] ?? null,
            'note' => $in['note'] ?? null,
            'outlet_count' => isset($in['outlet_count']) ? (int) $in['outlet_count'] : null,
            'method' => $in['method'] ?? null,
            'bank_name' => $in['bank_name'] ?? null,
            'gross' => isset($in['gross']) ? (string) $in['gross'] : null,
            'return' => isset($in['return']) ? (string) $in['return'] : null,
            'discount' => isset($in['discount']) ? (string) $in['discount'] : null,
            'lines' => $lines,
        ];
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  \Illuminate\Database\Eloquent\Builder<T>  $query
     * @return T
     */
    private function find($query, mixed $id, mixed $code, string $what)
    {
        $found = $id !== null ? $query->find((int) $id) : $query->where('code', (string) $code)->first();

        return $found ?? throw ValidationException::withMessages([$what => __('sales_intel::connect.not_found', ['what' => $what])]);
    }

    /** @param  array<string, mixed>  $line */
    private function product(array $line, int $i): Product
    {
        $found = isset($line['product_id'])
            ? Product::query()->find((int) $line['product_id'])
            : (isset($line['product']) ? Product::query()->where('code', (string) $line['product'])->first() : null);

        return $found ?? throw ValidationException::withMessages(["lines.{$i}.product" => __('sales_intel::connect.not_found', ['what' => 'product'])]);
    }
}
