<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Core\Support\ViewedBranch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিলের ভাগ — পণ্যের ভাগ (category) ধরে যোগফল, তার নিচে করযোগ্য মূল্য, ভ্যাট আর ভ্যাট-মুক্ত
 *   (Abos CO, ১৮ ডিসেম্বর ২০২৬ — মালিকের অ্যাপোলো তালিকার ১১; সব দোকানের, `category_split` সুইচ)।
 *
 * ⛔ ভ্যাট নিজে নতুন করে গোনা হয় না — দুই জায়গায় দুই অঙ্ক হলে বিপদ:
 *   - ছাপা রসিদে: বিলের সারিতে **রাখা** অঙ্ক (`amount`, `tax`) — বিল যা বলে, ঠিক তাই।
 *   - কাউন্টারের পর্দায় (বিল পাকার আগে): বিল বসানোর সেই একই হিসাব [[CalculatesSalesLines::lineFigures()]], পণ্যের ভ্যাট
 *     ([[Tax::amountOn()]]) আর `sales.vat_enabled` সহ — [[SalesInvoiceService]] যেটা ডাকে।
 * ⓘ করযোগ্য = ভ্যাট-ধরা সারির (মোট − ভ্যাট); দামের ভিতরের ভ্যাট হলে মোটটাই দাম, বাইরের হলে দাম + ভ্যাট — দুই ক্ষেত্রেই
 *   মোট − ভ্যাট = করযোগ্য। ভ্যাট-মুক্ত = ভ্যাট শূন্য এমন সারির মোট।
 * ⓘ ভাগ নেই এমন পণ্য "অন্যান্য"-তে। বড় ভাগ আগে।
 * ⓘ সুইচ বন্ধ → null, পর্দা আর রসিদে কিছুই আসে না।
 */
final class BillSplit
{
    use CalculatesSalesLines;

    public function __construct(
        private readonly CounterFeatures $features,
        private readonly SettingsService $settings,
    ) {}

    public function on(?int $branchId): bool
    {
        return $this->features->on('category_split', $branchId);
    }

    /**
     * @return array{groups: list<array{name: string, amount: string}>, taxable: string, vat: string, exempt: string, vat_on: bool}|null
     */
    public function forInvoice(SalesInvoice $invoice): ?array
    {
        if (! $this->on($invoice->branch_id !== null ? (int) $invoice->branch_id : null)) {
            return null;
        }

        $rows = $invoice->lines()->with('product.categoryRow')->get()
            ->map(fn (SalesInvoiceLine $line): array => [
                'category' => (string) ($line->product?->categoryRow?->name() ?? ''),
                'amount' => (string) $line->amount,
                'tax' => (string) $line->tax,
            ]);

        return $this->sum($rows);
    }

    /**
     * ⭐ ভ্যাটের হার ধরে ভাগ — প্রতিটা হারে করযোগ্য মূল্য আর ভ্যাট (মূসক ৬.৩-এর হার ধরে সারাংশ; রিটেলের রসিদ, ২৫ ডিসেম্বর ২০২৬)।
     *
     * ⛔ ভ্যাট নতুন করে গোনা নয় — বিলের সারিতে রাখা `tax` আর `amount` থেকেই; হার = ভ্যাট ÷ (মোট − ভ্যাট), এক দশমিকে (১৫, ৭.৫, ৫ …)।
     * ⓘ ভাগের সুইচ লাগে না — ভ্যাট চালু (`sales.vat_enabled`) আর অন্তত একটা ভ্যাট-ধরা সারি থাকলেই; নাহলে null। বড় হার আগে।
     *
     * @return list<array{rate: string, taxable: string, vat: string}>|null
     */
    public function vatRates(SalesInvoice $invoice): ?array
    {
        if (! (bool) $this->settings->get('sales.vat_enabled', false)) {
            return null;
        }

        $rates = [];

        foreach ($invoice->lines()->get(['amount', 'tax']) as $line) {
            $tax = (string) $line->tax;
            $taxable = bcsub((string) $line->amount, $tax, 4);

            if (bccomp($tax, '0', 4) === 0 || bccomp($taxable, '0', 4) <= 0) {
                continue;
            }

            $rate = Money::round(bcdiv(bcmul($tax, '100', 6), $taxable, 6), 1);
            $rates[$rate] ??= ['taxable' => '0', 'vat' => '0'];
            $rates[$rate]['taxable'] = bcadd($rates[$rate]['taxable'], $taxable, 4);
            $rates[$rate]['vat'] = bcadd($rates[$rate]['vat'], $tax, 4);
        }

        if ($rates === []) {
            return null;
        }

        uksort($rates, fn ($a, $b): int => bccomp((string) $b, (string) $a, 1));

        return array_map(fn ($rate): array => [
            'rate' => rtrim(rtrim((string) $rate, '0'), '.'),
            'taxable' => Money::round($rates[$rate]['taxable'], 2),
            'vat' => Money::round($rates[$rate]['vat'], 2),
        ], array_keys($rates));
    }

    /**
     * কাউন্টারের কার্ট — বিল পাকার আগে, বিল বসানোর একই হিসাবে।
     *
     * @param  list<array<string, mixed>>  $lines  product_id, qty, rate, discount (অফার/কুপনসহ সারির ছাড়)
     * @return array{groups: list<array{name: string, amount: string}>, taxable: string, vat: string, exempt: string, vat_on: bool}|null
     */
    public function preview(array $lines): ?array
    {
        if (! $this->on(ViewedBranch::one())) {
            return null;
        }

        return $this->sum($this->cartRows($lines));
    }

    /**
     * ⭐ কেবল করযোগ্য মূল্য আর ভ্যাট — ভাগের সুইচ বন্ধ থাকলেও (নমুনা v2 s1-এর ডানের "করযোগ্য মূল্য · ভ্যাট (অন্তর্ভুক্ত)" ঘর)।
     * ⓘ ভাগ (groups) ফাঁকা, তাই ভাগের ঘর দেখা যায় না; অঙ্ক বিল বসানোর একই হিসাবে ([[preview()]])।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{groups: list<array{name: string, amount: string}>, taxable: string, vat: string, exempt: string, vat_on: bool}
     */
    public function taxes(array $lines): array
    {
        return ['groups' => []] + $this->sum($this->cartRows($lines));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return Collection<int, array{category: string, amount: string, tax: string}>
     */
    private function cartRows(array $lines): Collection
    {
        $products = Product::query()->with(['categoryRow', 'tax'])
            ->whereIn('id', collect($lines)->pluck('product_id')->filter()->map(fn ($id): int => (int) $id)->unique())
            ->get()->keyBy('id');

        $rows = collect();

        foreach ($lines as $line) {
            $product = $products->get((int) ($line['product_id'] ?? 0));

            if (! $product instanceof Product || ! is_numeric($line['qty'] ?? null) || ! is_numeric($line['rate'] ?? null)) {
                continue;
            }

            try {
                $figures = $this->lineFigures((string) $line['qty'], (string) $line['rate'], $line['discount'] ?? '0', null, $product->tax);
            } catch (ValidationException) {
                continue; // ⓘ ছাড় সারির চেয়ে বেশি — বিল পাকার সময় সার্ভার নিজেই থামাবে; এখানে কেবল দেখানো বাদ
            }

            $rows->push([
                'category' => (string) ($product->categoryRow?->name() ?? ''),
                'amount' => $figures['amount'],
                'tax' => $figures['tax'],
            ]);
        }

        return $rows;
    }

    /**
     * @param  Collection<int, array{category: string, amount: string, tax: string}>  $rows
     * @return array{groups: list<array{name: string, amount: string}>, taxable: string, vat: string, exempt: string, vat_on: bool}
     */
    private function sum(Collection $rows): array
    {
        $other = (string) __('sales::counter.split_other');
        $groups = [];
        $taxable = '0';
        $vat = '0';
        $exempt = '0';

        foreach ($rows as $row) {
            $name = $row['category'] !== '' ? $row['category'] : $other;
            $groups[$name] = bcadd($groups[$name] ?? '0', $row['amount'], 4);

            if (bccomp($row['tax'], '0', 4) !== 0) {
                $vat = bcadd($vat, $row['tax'], 4);
                $taxable = bcadd($taxable, bcsub($row['amount'], $row['tax'], 4), 4);
            } else {
                $exempt = bcadd($exempt, $row['amount'], 4);
            }
        }

        uksort($groups, fn (string $a, string $b): int => bccomp($groups[$b], $groups[$a], 4) ?: strcmp($a, $b));

        return [
            'groups' => array_map(fn (string $name): array => ['name' => $name, 'amount' => Money::round($groups[$name], 2)], array_keys($groups)),
            'taxable' => Money::round($taxable, 2),
            'vat' => Money::round($vat, 2),
            'exempt' => Money::round($exempt, 2),
            'vat_on' => (bool) $this->settings->get('sales.vat_enabled', false),
        ];
    }
}
