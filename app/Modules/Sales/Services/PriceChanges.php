<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Audit\AuditEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\SalesPriceSetter;
use App\Modules\Sales\Models\PriceChange;
use App\Modules\Sales\Models\PriceChangeLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ দাম বদলের কাগজ — একসাথে অনেক পণ্যের বিক্রয়-দাম, অনুমোদন পেরিয়ে (মালিকের "ওকে", নমুনা `দাম-বদল-নমুনা.html`,
 *   ১২ ডিসেম্বর ২০২৬)।
 *
 * ── যা হয় ─────────────────────────────────────────────────────────────
 * ১. কাগজ যায় অনুমোদনে (`sales.price_change`); **অনুমোদনের আগে কোনো দাম বদলায় না** — কাউন্টারে আগের দামেই বিক্রি।
 * ২. অনুমোদন পড়লে প্রতিটা পণ্যের নতুন দাম বসে দাম বসানোর একমাত্র দরজা [[SalesPriceSetter::apply()]] দিয়ে — ক্রয় বিল,
 *    সরাসরি ক্রয় আর মাল গ্রহণ যেটা দিয়ে বসায়। তাই পণ্যের অডিটে `price_changed` "আগের → নতুন (PCH-…)", আর কাগজের
 *    অডিটে `price_change_applied` (কতটা বসল, কতটা বাদ)।
 *    ⓘ 13 Dec 2026: Inventory-র আলাদা দাম-বদলের কাগজ (inv_price_changes) এখানে এক করা হলো — একই কাজের দুই কাঠামো নয়।
 * ৩. ⛔ মাঝে কোনো পণ্যের দাম অন্য পথে বদলালে সেই সারি বসে না — `skipped`, কারণসহ। নইলে পুরনো কাগজ নতুন সিদ্ধান্তের
 *    উপর চুপচাপ পুরনো দাম বসিয়ে দিত।
 * ⓘ সইয়ের ছক বন্ধ থাকলে (কোম্পানির নিজের সুইচ) কাগজ জমার মুহূর্তেই বসে — সই বন্ধ মানে সই ছাড়া, যেমন বাকি সব কাগজে।
 * ⓘ টাকা নড়ে না, খাতায় কিছু বসে না — কেবল তালিকার দাম।
 */
final class PriceChanges
{
    public const MODULE = 'sales';

    public const ACTION = 'price_change';

    public function __construct(
        private readonly ApprovalEngine $approvals,
        private readonly NumberSeriesEngine $numbers,
        private readonly SalesPriceSetter $prices,
        private readonly AuditEngine $audit,
    ) {}

    /** ⓘ "কে অনুমোদন দেবেন" — পাতার "এরপর কী হবে"-র জন্য; ছক বন্ধ থাকলে null */
    public function signer(): ?string
    {
        return $this->approvals->firstSigner(self::MODULE, self::ACTION, null, class_basename(PriceChange::class))['who'] ?? null;
    }

    /**
     * কাগজ তোলা।
     *
     * @param  list<array{product_id?: mixed, new_price?: mixed}>|array<int|string, mixed>  $lines
     */
    public function submit(array $lines, string $reason, User $by): PriceChange
    {
        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('sales::price_change.reason_needed')]);
        }

        if (mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => __('sales::price_change.reason_long')]);
        }

        $asked = $this->readLines($lines);

        if (count($asked) > PriceChange::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => __('sales::price_change.too_many', ['max' => PriceChange::MAX_LINES])]);
        }

        $products = Product::query()->whereKey(array_keys($asked))->get()->keyBy('id');
        $rows = [];

        foreach ($asked as $id => [$i, $price]) {
            $product = $products->get($id);

            if ($product === null || ! $product->is_active) {
                throw ValidationException::withMessages(["lines.{$i}.product_id" => __('sales::price_change.no_product')]);
            }

            // ⓘ একই দাম — বদল নয়, কাগজে ওঠে না
            if (bccomp((string) $product->sale_price, $price, 4) === 0) {
                continue;
            }

            $rows[] = [
                'product_id' => (int) $product->id,
                'cost' => $product->purchase_price === null ? null : bcadd((string) $product->purchase_price, '0', 4),
                'old_price' => bcadd((string) $product->sale_price, '0', 4),
                'new_price' => $price,
            ];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['lines' => __('sales::price_change.nothing_changes')]);
        }

        $flowOn = $this->approvals->requires(self::MODULE, self::ACTION, null, class_basename(PriceChange::class));

        return DB::transaction(function () use ($rows, $reason, $by, $flowOn) {
            $doc = PriceChange::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => CompanyContext::branchId(),
                'document_no' => $this->numbers->next(PriceChange::DOC_TYPE),
                'reason' => $reason,
                'status' => PriceChange::PENDING,
                'lines_count' => count($rows),
                'requested_by' => $by->id,
            ]);

            foreach ($rows as $row) {
                $doc->lines()->create($row + ['company_id' => $doc->company_id, 'status' => PriceChangeLine::WAITING]);
            }

            if (! $flowOn) {
                $this->apply($doc);

                return $doc->fresh(['lines']);
            }

            $approval = $this->approvals->request(
                document: $doc,
                module: self::MODULE,
                action: self::ACTION,
                amount: null,
                reason: __('sales::price_change.approval_word', ['no' => $doc->document_no, 'n' => count($rows), 'reason' => $reason]),
                userId: $by->id,
            );

            if ($approval === null) {
                // ⓘ ছক এইমাত্র বন্ধ হলো — সই ছাড়াই বসে, ছক বন্ধের নিয়মে
                $this->apply($doc);
            } else {
                $doc->forceFill(['approval_id' => $approval->id])->save();
            }

            return $doc->fresh(['lines']);
        });
    }

    /** ⓘ শেষ সই বা "না" পড়লে ([[ApplyTheSignedPriceChange]]) */
    public function applySigned(Approval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $doc = PriceChange::query()->withoutGlobalScopes()
                ->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)
                ->lockForUpdate()
                ->first();

            if ($doc === null || $doc->status !== PriceChange::PENDING) {
                return;
            }

            if ($approval->status === Approval::REJECTED) {
                $doc->forceFill(['status' => PriceChange::REJECTED, 'decided_at' => now()])->save();

                return;
            }

            if ($approval->status !== Approval::APPROVED) {
                return;
            }

            $this->apply($doc);
            $approval->markUsed();
        });
    }

    /**
     * নতুন দামগুলো বসানো — প্রতিটা পণ্যে তালা, আর কেবল যদি দাম কাগজ তোলার সময়েরটাই থাকে।
     */
    private function apply(PriceChange $doc): void
    {
        $skipped = 0;

        foreach ($doc->lines()->where('status', PriceChangeLine::WAITING)->get() as $line) {
            $product = Product::query()->withoutGlobalScopes()
                ->where('company_id', $doc->company_id)
                ->whereKey($line->product_id)
                ->lockForUpdate()
                ->first();

            $why = match (true) {
                $product === null || $product->trashed() || ! $product->is_active => __('sales::price_change.skip_gone'),
                bccomp((string) $product->sale_price, (string) $line->old_price, 4) !== 0 => __('sales::price_change.skip_moved', [
                    'now' => Money::format((string) $product->sale_price),
                ]),
                default => null,
            };

            if ($why !== null) {
                $skipped++;
                $line->forceFill(['status' => PriceChangeLine::SKIPPED, 'note' => mb_substr($why, 0, 255)])->save();

                continue;
            }

            $this->prices->apply($product, (string) $line->new_price, [], (string) $doc->document_no);
            $line->forceFill(['status' => PriceChangeLine::APPLIED])->save();
        }

        $doc->forceFill([
            'status' => $skipped === 0 ? PriceChange::APPLIED : PriceChange::PARTLY,
            'skipped_count' => $skipped,
            'decided_at' => now(),
            'applied_at' => now(),
        ])->save();

        $this->audit->recordAction($doc, 'price_change_applied', __('sales::price_change.audit', [
            'no' => (string) $doc->document_no,
            'applied' => $doc->lines()->where('status', PriceChangeLine::APPLIED)->count(),
            'skipped' => $skipped,
        ]));
    }

    /**
     * ফর্মের সারি → [পণ্য => [সারির ক্রম, দাম]] — একই পণ্য দুইবার নয়, দাম কমাসহ লেখা চলে ("২৪,৯৯৯")।
     *
     * @param  array<int|string, mixed>  $lines
     * @return array<int, array{0: int|string, 1: string}>
     */
    private function readLines(array $lines): array
    {
        $asked = [];

        foreach ($lines as $i => $line) {
            $id = (int) (is_array($line) ? ($line['product_id'] ?? 0) : 0);
            $raw = str_replace([',', ' ', '৳'], '', trim((string) (is_array($line) ? ($line['new_price'] ?? '') : '')));

            if ($id <= 0) {
                continue;
            }

            if (isset($asked[$id])) {
                throw ValidationException::withMessages(["lines.{$i}.product_id" => __('sales::price_change.twice')]);
            }

            if (preg_match('/^\d+(\.\d{1,4})?$/', $raw) !== 1 || bccomp($raw, '0', 4) <= 0) {
                throw ValidationException::withMessages(["lines.{$i}.new_price" => __('sales::price_change.not_a_price')]);
            }

            $asked[$id] = [$i, bcadd($raw, '0', 4)];
        }

        return $asked;
    }
}
