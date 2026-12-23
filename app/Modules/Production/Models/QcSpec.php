<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ পণ্যের মাপকাঠির ছক (inspection plan) — একটা পণ্যের যে মাপগুলো মেঝেতে দেখা হয়: ওজন, আর্দ্রতা, রং… প্রতিটার একক আর
 *   সীমা, বা হ্যাঁ/না ([[QcSpecLine]]; প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬)। BOM-এর ধাপে বসালে সেটা পরিদর্শন-বিন্দু।
 * ⓘ মোছা নেই, বন্ধ আছে — পুরনো পরিদর্শন এই ছকের নাম ধরে রাখে।
 */
class QcSpec extends Model
{
    use BelongsToCompany;
    use HasActiveState;
    use HasPublicId;
    use IsAudited;

    protected $table = 'prd_qc_specs';

    protected $fillable = ['company_id', 'product_id', 'code', 'name', 'is_active', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<QcSpecLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QcSpecLine::class, 'spec_id')->orderBy('sort')->orderBy('id');
    }

    /** ⓘ কোম্পানির মাস্টার — শাখার নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }

    public function nameWithPoint(): string
    {
        return $this->code.' · '.$this->name;
    }
}
