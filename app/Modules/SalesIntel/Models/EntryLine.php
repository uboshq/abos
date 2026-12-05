<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * এন্ট্রির একটা পণ্যের সারি — পরিমাণ পিসে; `amount` = (qty − qty_returned) × rate ([[EntryCalculator]])।
 * ⓘ ফ্রি (স্কিম) মাল টাকায় গোনা হয় না।
 * ⓘ কোম্পানির বাঁধন মাথার এন্ট্রি দিয়ে — সারি নিজে কোম্পানি রাখে না, মাথা ছাড়া খোলা যায় না।
 *
 * @property int $id
 * @property int $entry_id
 * @property int $product_id
 * @property int|null $outlet_id
 * @property string $rate
 * @property string $qty
 * @property string|null $qty_reached
 * @property string|null $reason
 * @property string $qty_returned
 * @property string $qty_free
 * @property string $amount
 * @property int $line_no
 */
class EntryLine extends Model
{
    // ⓘ বিলের সারির একই তিন: কোম্পানি মাথার এন্ট্রি দিয়ে, বাইরের id, আর প্রতিটা বদল নিরীক্ষায় (Architecture-এর পাহারা)
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    public $timestamps = false;

    protected function companyParent(): string
    {
        return 'entry';
    }

    /** ⓘ নিরীক্ষার সারি মাথার এন্ট্রির কোম্পানির খাতায় ([[VoucherAllocation]]-এর একই নিয়ম) */
    public function auditCompanyId(): ?int
    {
        return $this->entry?->company_id === null ? null : (int) $this->entry->company_id;
    }

    /** ⓘ সেলস ইন্টেলিজেন্সের এন্ট্রি গোটা কোম্পানির, শাখার নয় — তাই শাখা নেই */
    public function auditBranchId(): ?int
    {
        return null;
    }

    protected $table = 'si_entry_lines';

    protected $fillable = ['product_id', 'outlet_id', 'rate', 'qty', 'qty_reached', 'qty_returned', 'qty_free', 'reason', 'amount', 'line_no'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:4', 'qty' => 'decimal:3', 'qty_reached' => 'decimal:3', 'qty_returned' => 'decimal:3', 'qty_free' => 'decimal:3', 'amount' => 'decimal:4', 'line_no' => 'integer'];
    }

    /** ⓘ অডিট-সারি কার খাতায় — মাথার এন্ট্রির কোম্পানিতে (সারির নিজের কোম্পানি-ঘর নেই; [[DeliveryOrderLine]]-এর একই নিয়ম) */
    public function auditCompanyId(): ?int
    {
        return $this->entry?->company_id;
    }

    /** ⓘ এন্ট্রির শাখা নেই — ডিস্ট্রিবিউটরের হিসাব এলাকার গাছ ধরে, ABOS-এর শাখা ধরে নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
