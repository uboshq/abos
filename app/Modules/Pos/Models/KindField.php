<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * একটা ধরনের বিলের সারিতে একটা ঘর — যেমন দরজার "খোলার দিক" (ডানে/বামে, বাধ্যতামূলক), মোবাইলের IMEI।
 * ধরন: text · number · choice · date · serial · measure।
 */
class KindField extends Model
{
    use HasPublicId;
    use IsAudited;
    public const TYPES = ['text', 'number', 'choice', 'date', 'serial', 'measure'];

    protected $table = 'pos_kind_fields';

    protected $fillable = [
        'company_id', 'business_kind_id', 'key', 'label_bn', 'label_en', 'type', 'required',
        'unit', 'choices', 'alt_key', 'on_receipt', 'sort',
    ];

    protected function casts(): array
    {
        return ['required' => 'boolean', 'on_receipt' => 'boolean', 'choices' => 'array', 'sort' => 'integer'];
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(BusinessKind::class, 'business_kind_id');
    }

    public function label(): string
    {
        return app()->getLocale() === 'bn' ? $this->label_bn : $this->label_en;
    }
}
