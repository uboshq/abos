<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Audit\AuditEngine;
use App\Core\Services\Ownership;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Inventory\Models\PriceChange;
use App\Modules\Inventory\Models\PriceChangeLine;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ একসাথে বিক্রয় দাম বদল — অনুমোদনে (রিটেইল, কোঅর্ডিনেটর 12 Dec 2026: "একসাথে দাম বদলও যেন একই দাম-বসানোর সার্ভিস ডাকে")।
 *
 * ⓘ ধাপ: [[raise()]] কাগজ তোলে — প্রতিটা পণ্যের তখনকার দাম আর চাওয়া দাম; অনুমোদনের ছক চালু থাকলে অনুরোধ যায়, পণ্যের দাম এক পয়সাও
 * নড়ে না। শেষ অনুমোদনে [[applySigned()]] (শ্রোতা [[ApplyTheSignedPriceChange]]) প্রতিটা দাম [[SalesPriceSetter]] দিয়ে বসায় — তাই
 * অডিটে `price_changed` "আগের → নতুন (PCH-…)", ক্রয় কাউন্টারের হুবহু।
 * ⛔ কাগজ তোলার পরে কোনো পণ্যের দাম অন্য পথে বদলালে সেই সারি বসে না (`moved`) — অনুমোদনকারী যা পড়েছেন তার বাইরে কিছু নয়।
 * ⓘ ছক বন্ধ থাকলে কেবল মালিক সরাসরি বসাতে পারেন (সরবরাহকারীর সীমার একই নিয়ম, [[SupplierLimitRequests]])।
 */
final class PriceChanges
{
    public const MODULE = 'inventory';

    public const ACTION = 'price_change';

    /** একটা কাগজে সর্বোচ্চ সারি — অনুমোদনকারী সবটা পড়তে পারেন */
    public const MAX_LINES = 500;

    public function __construct(
        private readonly ApprovalEngine $approvals,
        private readonly Ownership $owners,
        private readonly SalesPriceSetter $prices,
    ) {}

    public function flowOn(): bool
    {
        return $this->approvals->requires(self::MODULE, self::ACTION, null, class_basename(PriceChange::class));
    }

    /**
     * @param  array<int|string, mixed>  $prices  পণ্যের id → নতুন বিক্রয় দাম
     */
    public function raise(array $prices, string $reason, User $by): PriceChange
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('inventory::price_change.need_reason')]);
        }

        $wanted = [];

        foreach ($prices as $id => $price) {
            $price = trim((string) $price);

            if (preg_match('/^[+]?(\d+(\.\d*)?|\.\d+)$/', $price) !== 1 || bccomp($price, '0', 4) <= 0) {
                throw ValidationException::withMessages(['prices.'.$id => __('inventory::price_change.bad_price')]);
            }

            $wanted[(int) $id] = bcadd($price, '0', 4);
        }

        if ($wanted === [] || count($wanted) > self::MAX_LINES) {
            throw ValidationException::withMessages(['prices' => __('inventory::price_change.lines', ['max' => self::MAX_LINES])]);
        }

        $companyId = (int) \App\Core\Support\CompanyContext::id();
        $flowOn = $this->flowOn();

        if (! $flowOn && ! $this->owners->isOwnerIn($by, $companyId)) {
            throw ValidationException::withMessages(['prices' => __('inventory::price_change.approvals_off')]);
        }

        return DB::transaction(function () use ($wanted, $reason, $by, $companyId, $flowOn): PriceChange {
            // ⓘ BelongsToCompany-র ছাঁকনিতে — অন্য কোম্পানির পণ্য এখানে আসেই না
            $products = Product::query()->whereKey(array_keys($wanted))->lockForUpdate()->get()->keyBy('id');

            if ($products->count() !== count($wanted)) {
                throw ValidationException::withMessages(['prices' => __('inventory::price_change.unknown_product')]);
            }

            $change = PriceChange::query()->create([
                'company_id' => $companyId,
                'branch_id' => \App\Core\Support\CompanyContext::branchId(),
                'reason' => mb_substr($reason, 0, 500),
                'status' => PriceChange::PENDING,
                'requested_by' => $by->id,
            ]);

            $changed = 0;

            foreach ($wanted as $id => $price) {
                $old = bcadd((string) ($products[$id]->sale_price ?? '0'), '0', 4);
                $changed += bccomp($old, $price, 4) !== 0 ? 1 : 0;
                $change->lines()->create(['product_id' => $id, 'old_price' => $old, 'new_price' => $price]);
            }

            if ($changed === 0) {
                throw ValidationException::withMessages(['prices' => __('inventory::price_change.nothing_changes')]);
            }

            if (! $flowOn) {
                $this->apply($change->fresh(['lines']), null);

                return $change->fresh(['lines']);
            }

            $approval = $this->approvals->request(
                document: $change,
                module: self::MODULE,
                action: self::ACTION,
                amount: null,
                reason: mb_substr(__('inventory::price_change.word', ['count' => $changed, 'reason' => $reason, 'no' => $change->number()]), 0, 500),
                userId: $by->id,
            );

            if ($approval === null) {
                throw ValidationException::withMessages(['prices' => __('inventory::price_change.approvals_off')]);
            }

            $change->forceFill(['approval_id' => $approval->id])->save();

            return $change->fresh(['lines']);
        });
    }

    /** ⭐ শেষ সিদ্ধান্ত — "হ্যাঁ" হলে দাম বসে, "না" হলে কাগজ "না" হয়ে থাকে; একই ঘটনা দুইবার এলে দ্বিতীয়বার কিছুই নয় */
    public function applySigned(Approval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $change = PriceChange::query()->withoutGlobalScopes()
                ->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)
                ->lockForUpdate()
                ->first();

            if ($change === null || $change->status !== PriceChange::PENDING) {
                return;
            }

            if ($approval->status === Approval::REJECTED) {
                $change->forceFill(['status' => PriceChange::REJECTED, 'decided_at' => now()])->save();

                return;
            }

            if ($approval->status === Approval::APPROVED) {
                $this->apply($change->load('lines'), (int) $approval->id);
            }
        });
    }

    /** প্রতিটা সারি — দাম কাগজ তোলার সময়ের মতোই থাকলে বসে ([[SalesPriceSetter]]), নইলে `moved` */
    private function apply(PriceChange $change, ?int $approvalId): void
    {
        $products = Product::query()->withoutGlobalScopes()
            ->where('company_id', $change->company_id)
            ->whereKey($change->lines->pluck('product_id'))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $applied = 0;
        $moved = 0;

        foreach ($change->lines as $line) {
            /** @var PriceChangeLine $line */
            $product = $products->get($line->product_id);

            if ($product === null || bccomp((string) ($product->sale_price ?? '0'), (string) $line->old_price, 4) !== 0) {
                $line->forceFill(['outcome' => PriceChangeLine::MOVED])->save();
                $moved++;

                continue;
            }

            $this->prices->apply($product, (string) $line->new_price, [], $change->number());
            $line->forceFill(['outcome' => PriceChangeLine::APPLIED])->save();
            $applied++;
        }

        $change->forceFill([
            'status' => PriceChange::APPLIED,
            'decided_at' => now(),
            'applied_at' => now(),
            'note' => $moved > 0 ? __('inventory::price_change.some_moved', ['count' => $moved]) : null,
        ])->save();

        app(AuditEngine::class)->recordAction($change, 'price_change_applied', __('inventory::price_change.audit', [
            'no' => $change->number(),
            'applied' => $applied,
            'moved' => $moved,
            'approval' => $approvalId === null ? '—' : '#'.$approvalId,
        ]));
    }
}
