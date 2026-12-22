<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Support\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ⭐ BOM বদলের প্রস্তাব (ECO) — একটা নতুন সংস্করণের কাগজ: কেন, কবে থেকে, কে চাইলেন, কে সই করলেন ([[BomChanges]];
 *   প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬)।
 *
 * @property Carbon|null $effective_from
 * @property Carbon|null $decided_at
 */
class BomChange extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const NUMBER_SERIES = 'ECO';

    public const DRAFT = 'draft';

    public const WAITING = 'waiting';

    public const APPLIED = 'applied';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $table = 'prd_bom_changes';

    protected $fillable = ['company_id', 'document_no', 'bom_id', 'from_bom_id', 'effective_from', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Bom, $this> */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id')->withTrashed();
    }

    /** @return BelongsTo<Bom, $this> */
    public function fromBom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'from_bom_id')->withTrashed();
    }

    /** ⓘ কোম্পানির মাস্টারের কাগজ — শাখার নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }

    /**
     * ⭐ সইদাতা যা দেখেন — কোন সংস্করণ থেকে কোনটায়, কবে থেকে, কেন, আর নতুন সংস্করণের প্রতিটা সারি পুরনোর পাশে
     *   (না দেখে সই নয় — [[ShowsItselfForSigning]])।
     */
    public function signingSheet(): array
    {
        $this->loadMissing(['bom.lines.product', 'fromBom.lines.product']);
        $old = $this->fromBom !== null ? $this->fromBom->lines->keyBy('product_id') : collect();
        $num = fn ($v) => $v === null ? '—' : rtrim(rtrim((string) $v, '0'), '.');
        $rows = [];
        foreach ($this->bom !== null ? $this->bom->lines : [] as $line) {
            $before = $old->get($line->product_id);
            $rows[] = ['item' => (string) $line->product?->name(), 'kind' => (string) __('production::field.kind_'.$line->kind),
                'before' => $before === null ? '—' : $num($before->qty), 'after' => $num($line->qty)];
        }
        foreach ($old as $productId => $line) {
            if ($this->bom?->lines->firstWhere('product_id', $productId) === null) {
                $rows[] = ['item' => (string) $line->product?->name(), 'kind' => (string) __('production::field.kind_'.$line->kind), 'before' => $num($line->qty), 'after' => '—'];
            }
        }

        return [
            'facts' => array_values(array_filter([
                ['label' => (string) __('production::doc.bom_change'), 'value' => (string) $this->document_no],
                ['label' => (string) __('production::field.eco_versions'), 'value' => (string) $this->bom?->code.' v'.$this->fromBom?->version.' → v'.$this->bom?->version],
                ['label' => (string) __('production::field.effective_from'), 'value' => $this->effective_from ? DateFormat::format($this->effective_from) : ''],
                ['label' => (string) __('production::field.eco_reason'), 'value' => (string) $this->reason],
            ], fn (array $f) => $f['value'] !== '')),
            'columns' => [
                ['key' => 'item', 'label' => (string) __('production::field.line_product')],
                ['key' => 'kind', 'label' => (string) __('production::field.kind')],
                ['key' => 'before', 'label' => 'v'.$this->fromBom?->version, 'numeric' => true],
                ['key' => 'after', 'label' => 'v'.$this->bom?->version, 'numeric' => true],
            ],
            'rows' => $rows,
        ];
    }

    /** ⓘ এখনো বদলানো যায় — খসড়া বা ফেরানো (আবার পাঠানো চলে) */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::DRAFT, self::REJECTED], true);
    }
}
