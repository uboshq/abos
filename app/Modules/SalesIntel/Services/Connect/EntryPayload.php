<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\CodeMap;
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
 *
 * ⭐ বাইরের চাবি দিয়ে এলে (`$key`) — তাদের নিজের কোড আগে আমাদের কোডে খোঁজা, না পেলে সেই চাবির মেলানো তালিকায়
 *    ([[CodeMap]]; নমুনা v6-এর পর্দা ২৫, মালিক ৭ ডিসেম্বর ২০২৬)। তারপরও যা চেনা গেল না, সব একসাথে [[CodesNotMapped]] —
 *    ⛔ প্রথম অচেনায় থেমে যাওয়া নয়: ডিপো একবারেই জানে কোন কোডগুলো মেলাতে হবে, আর এন্ট্রিটা পুরো অপেক্ষায় থাকে।
 * ⓘ ফোন আর ওয়েব (`$key` নেই) আগের মতোই: অচেনা কোড = ভুল (422) — সেখানে মানুষ নিজেই তালিকা থেকে বাছেন।
 */
final class EntryPayload
{
    /**
     * @param  array<string, mixed>  $in
     * @param  int|null  $onlyDistributor  বাইরের চাবি একটা ডিস্ট্রিবিউটরের হলে — অন্যেরটা "নেই"
     * @param  ApiKey|null  $key  বাইরের চাবি — থাকলে তাদের কোড মেলানো তালিকাতেও খোঁজা হয়
     * @return array<string, mixed> [[EntryService::save()]]-এর তথ্য
     *
     * @throws ValidationException
     * @throws CodesNotMapped
     */
    public function resolve(array $in, string $source, ?int $onlyDistributor = null, ?ApiKey $key = null): array
    {
        $this->key = $key;
        $this->missing = [];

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
            // ⓘ মেলানোর প্রস্তাবের জন্য — তাদের নাম/ফোন/বারকোড (কেবল বাইরের চাবিতে কাজে লাগে)
            'distributor_name' => ['nullable', 'string', 'max:120'],
            'distributor_phone' => ['nullable', 'string', 'max:32'],
            'sr_name' => ['nullable', 'string', 'max:120'],
            'sr_phone' => ['nullable', 'string', 'max:32'],
            'outlet_name' => ['nullable', 'string', 'max:120'],
            'outlet_phone' => ['nullable', 'string', 'max:32'],
            'lines.*.product_name' => ['nullable', 'string', 'max:120'],
            'lines.*.barcode' => ['nullable', 'string', 'max:64'],
        ]);
        $v->validate();

        // ⭐ ডিপোর দেওয়া সীমা (নমুনা v6-এর পর্দা ২৪; মালিক, ৭ ডিসেম্বর ২০২৬) — "কবে থেকে"-র আগের দিনের খাতা ডিপো দেয়নি
        if ($key?->data_from !== null && $key->data_from->gt(\Illuminate\Support\Carbon::parse((string) $in['entry_date']))) {
            throw ValidationException::withMessages(['entry_date' => __('sales_intel::connect.before_data_from', ['date' => $key->data_from->format('d-m-Y')])]);
        }

        $kind = (string) $in['kind'];
        $mode = (string) ($in['mode'] ?? (empty($in['lines']) ? 'value' : 'product'));

        $distributor = $this->find(Distributor::query()->where('is_active', true), $in['distributor_id'] ?? null, $in['distributor'] ?? null, 'distributor',
            ['name' => $in['distributor_name'] ?? null, 'phone' => $in['distributor_phone'] ?? null]);
        if ($distributor !== null && $onlyDistributor !== null && (int) $distributor->id !== $onlyDistributor) {
            throw ValidationException::withMessages(['distributor' => __('sales_intel::connect.not_your_distributor')]);
        }

        $sr = ($in['sr_member_id'] ?? $in['sr'] ?? null) !== null
            ? $this->find(TeamMember::query()->where('position', 'sr'), $in['sr_member_id'] ?? null, $in['sr'] ?? null, 'sr',
                ['name' => $in['sr_name'] ?? null, 'phone' => $in['sr_phone'] ?? null])
            : null;
        $route = isset($in['route_id']) && $distributor !== null
            ? SalesRoute::query()->where('distributor_id', $distributor->id)->find((int) $in['route_id'])
                ?? throw ValidationException::withMessages(['route_id' => __('sales_intel::connect.not_found', ['what' => 'route'])])
            : null;
        // ⓘ ডিস্ট্রিবিউটর চেনা না গেলে দোকান কার, যাচাই করা যায় না — দোকানের কোড তখনও খোঁজা হয় (অচেনা হলে তালিকায় ওঠে);
        //   ঢোকার সময় ([[WaitingEntries::retry()]]) পুরো যাচাই আবার চলে, তখন ডিস্ট্রিবিউটর চেনা থাকে।
        $outlets = Outlet::query()->when($distributor !== null, fn ($q) => $q->where('distributor_id', $distributor->id));
        $outlet = ($in['outlet_id'] ?? $in['outlet'] ?? null) !== null
            ? $this->find($outlets, $in['outlet_id'] ?? null, $in['outlet'] ?? null, 'outlet',
                ['name' => $in['outlet_name'] ?? null, 'phone' => $in['outlet_phone'] ?? null])
            : null;

        $lines = [];
        foreach (array_values((array) ($in['lines'] ?? [])) as $i => $l) {
            if (bccomp((string) $l['qty'], '0', 3) <= 0 && bccomp((string) ($l['qty_returned'] ?? '0'), '0', 3) <= 0) {
                continue;
            }
            $product = $this->product($l, $i);
            // ⓘ "কেবল এই ব্র্যান্ড" — ডিপো অন্য কোম্পানির মালও বেচে; সেই খাতা এই চাবিতে আসার কথা নয়
            if ($product !== null && ! empty($key->brand_ids) && ! in_array((int) $product->brand_id, array_map('intval', (array) $key->brand_ids), true)) {
                throw ValidationException::withMessages(["lines.{$i}.product" => __('sales_intel::connect.brand_not_allowed', ['code' => $product->code])]);
            }
            if ($product === null || $distributor === null) {
                continue;
            }
            $lines[] = [
                'product_id' => $product->id,
                'outlet_id' => isset($l['outlet_id']) ? (Outlet::query()->where('distributor_id', $distributor->id)->find((int) $l['outlet_id'])->id
                    ?? throw ValidationException::withMessages(["lines.{$i}.outlet_id" => __('sales_intel::connect.not_found', ['what' => 'outlet'])])) : null,
                'qty' => (string) $l['qty'],
                'qty_returned' => (string) ($l['qty_returned'] ?? '0'),
                'qty_free' => (string) ($l['qty_free'] ?? '0'),
                'qty_reached' => isset($l['qty_reached']) ? (string) $l['qty_reached'] : null,
                'reason' => $l['reason'] ?? null,
                'rate' => isset($l['rate']) ? (string) $l['rate'] : (string) ($kind === 'primary' ? $product->purchase_price : $product->sale_price),
            ];
        }

        if ($this->stillMissing() !== []) {
            throw new CodesNotMapped(array_values($this->stillMissing()));
        }
        // ⓘ এখানে এলে সব চেনা — উপরের `continue`/null কেবল অচেনা থাকাকালীন
        assert($distributor !== null);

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
     * ⭐ ডিপোর মজুদ (পরিকল্পনার গ-৫) — এন্ট্রির একই কোড মেলানো, একই সীমা (ডিপো, "কবে থেকে", ব্র্যান্ড)।
     *
     * @param  array<string, mixed>  $in  distributor, as_of, lines[{product, qty, product_name?, barcode?}]
     * @return array{distributor_id: int, as_of: string, lines: array<int, string>} পণ্যের id → পরিমাণ (একই পণ্য দুবার এলে যোগ)
     *
     * @throws ValidationException
     * @throws CodesNotMapped
     */
    public function resolveStock(array $in, ?int $onlyDistributor, ApiKey $key): array
    {
        $this->key = $key;
        $this->missing = [];

        Validator::make($in, [
            'as_of' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'distributor' => ['required', 'string', 'max:32'],
            'distributor_name' => ['nullable', 'string', 'max:120'],
            'distributor_phone' => ['nullable', 'string', 'max:32'],
            'lines' => ['required', 'array', 'min:1', 'max:2000'],
            'lines.*.product' => ['required', 'string', 'max:64'],
            // ⓘ কেবল অঙ্ক আর একটা দশমিক বিন্দু — 1e3-এর মতো লেখা "numeric" পেরোয় কিন্তু bcmath-এ ভাঙে
            'lines.*.qty' => ['required', 'numeric', 'min:0', 'max:999999999', 'regex:/^\d*\.?\d+$/'],
            'lines.*.product_name' => ['nullable', 'string', 'max:120'],
            'lines.*.barcode' => ['nullable', 'string', 'max:64'],
        ])->validate();

        if ($key->data_from !== null && $key->data_from->gt(\Illuminate\Support\Carbon::parse((string) $in['as_of']))) {
            throw ValidationException::withMessages(['as_of' => __('sales_intel::connect.before_data_from', ['date' => $key->data_from->format('d-m-Y')])]);
        }

        $distributor = $this->find(Distributor::query()->where('is_active', true), null, $in['distributor'], 'distributor',
            ['name' => $in['distributor_name'] ?? null, 'phone' => $in['distributor_phone'] ?? null]);
        if ($distributor !== null && $onlyDistributor !== null && (int) $distributor->id !== $onlyDistributor) {
            throw ValidationException::withMessages(['distributor' => __('sales_intel::connect.not_your_distributor')]);
        }

        $lines = [];
        foreach (array_values((array) $in['lines']) as $i => $l) {
            $product = $this->product($l, $i);
            if ($product !== null && ! empty($key->brand_ids) && ! in_array((int) $product->brand_id, array_map('intval', (array) $key->brand_ids), true)) {
                throw ValidationException::withMessages(["lines.{$i}.product" => __('sales_intel::connect.brand_not_allowed', ['code' => $product->code])]);
            }
            if ($product !== null) {
                // ⓘ টাকা নয়, পরিমাণ — তবু float নয়: লেখা থেকে bcmath-এ যোগ
                $lines[(int) $product->id] = bcadd($lines[(int) $product->id] ?? '0', (string) $l['qty'], 3);
            }
        }

        if ($this->stillMissing() !== []) {
            throw new CodesNotMapped(array_values($this->stillMissing()));
        }
        assert($distributor !== null);

        return ['distributor_id' => (int) $distributor->id, 'as_of' => (string) $in['as_of'], 'lines' => $lines];
    }

    /** বাইরের চাবি — কেবল এই এক ডাকের জন্য */
    private ?ApiKey $key = null;

    /** @var array<string, array{kind: string, code: string, name: ?string, phone: ?string, barcode: ?string}> চেনা হয়নি এমন কোড, kind:code ধরে একবার */
    private array $missing = [];

    /**
     * ⓘ অচেনা কোড — [[product()]]-এর ডাকে ভরে; সরাসরি `$this->missing !== []` লিখলে PHPStan শুরুর `= []` ধরে "সবসময় মিথ্যা" বলত
     *
     * @return array<string, array{kind: string, code: string, name: ?string, phone: ?string, barcode: ?string}>
     */
    private function stillMissing(): array
    {
        return $this->missing;
    }

    /**
     * id দিলে কেবল আমাদের id (বাইরের দরজা id জানে না — আমাদের নিজের পর্দার জন্য)। কোড দিলে আগে আমাদের কোড,
     * তারপর এই চাবির মেলানো তালিকা। তারপরও না পেলে: চাবি থাকলে অচেনা-তালিকায় তুলে null, না থাকলে ভুল (422)।
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  \Illuminate\Database\Eloquent\Builder<T>  $query
     * @param  array{name?: ?string, phone?: ?string, barcode?: ?string}  $hint
     * @return T|null
     */
    private function find($query, mixed $id, mixed $code, string $what, array $hint = [])
    {
        if ($id !== null) {
            return $query->find((int) $id)
                ?? throw ValidationException::withMessages([$what => __('sales_intel::connect.not_found', ['what' => $what])]);
        }

        $found = (clone $query)->where('code', (string) $code)->first()
            ?? $this->mapped($query, $what, (string) $code);

        return $found ?? $this->unknown($what, (string) $code, $hint);
    }

    /** @param  array<string, mixed>  $line */
    private function product(array $line, int $i): ?Product
    {
        if (isset($line['product_id'])) {
            return Product::query()->find((int) $line['product_id'])
                ?? throw ValidationException::withMessages(["lines.{$i}.product" => __('sales_intel::connect.not_found', ['what' => 'product'])]);
        }
        if (! isset($line['product'])) {
            throw ValidationException::withMessages(["lines.{$i}.product" => __('sales_intel::connect.not_found', ['what' => 'product'])]);
        }

        $code = (string) $line['product'];
        $found = Product::query()->where('code', $code)->first() ?? $this->mapped(Product::query(), 'product', $code);

        return $found ?? $this->unknown('product', $code,
            ['name' => $line['product_name'] ?? null, 'barcode' => $line['barcode'] ?? null], "lines.{$i}.product");
    }

    /**
     * এই চাবির মেলানো তালিকায় কোডটা পাকা করা থাকলে আমাদের সেই সারি — একই পাহারার ভিতরে (`$query`-র শর্ত মেনে)।
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  \Illuminate\Database\Eloquent\Builder<T>  $query
     * @return T|null
     */
    private function mapped($query, string $kind, string $code)
    {
        if ($this->key === null) {
            return null;
        }
        $ourId = CodeMap::query()->where('api_key_id', $this->key->id)->where('kind', $kind)
            ->where('their_code', $code)->whereNotNull('our_id')->value('our_id');

        return $ourId === null ? null : (clone $query)->find((int) $ourId);
    }

    /**
     * @param  array{name?: ?string, phone?: ?string, barcode?: ?string}  $hint
     * @return null — বাইরের চাবিতে অচেনা কোড তালিকায় ওঠে; চাবি ছাড়া ভুল
     *
     * @throws ValidationException
     */
    private function unknown(string $kind, string $code, array $hint, ?string $field = null): null
    {
        if ($this->key === null) {
            throw ValidationException::withMessages([$field ?? $kind => __('sales_intel::connect.not_found', ['what' => $kind])]);
        }
        $this->missing[$kind.':'.$code] ??= [
            'kind' => $kind, 'code' => $code,
            'name' => $hint['name'] ?? null, 'phone' => $hint['phone'] ?? null, 'barcode' => $hint['barcode'] ?? null,
        ];

        return null;
    }
}
