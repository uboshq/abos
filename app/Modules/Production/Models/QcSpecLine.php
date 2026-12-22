<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ ছকের এক মাপকাঠি — সংখ্যা (একক, নিচের/উপরের সীমা; একটা সীমা খালি = সেদিকে খোলা) বা হ্যাঁ/না (ঠিক আছে কি না)।
 */
class QcSpecLine extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    public const NUMBER = 'number';

    public const CHECK = 'check';

    public const KINDS = [self::NUMBER, self::CHECK];

    protected $table = 'prd_qc_spec_lines';

    protected $fillable = ['spec_id', 'name', 'kind', 'unit', 'min_value', 'max_value', 'sort'];

    protected function casts(): array
    {
        return ['min_value' => 'decimal:4', 'max_value' => 'decimal:4', 'sort' => 'integer'];
    }

    protected function companyParent(): string
    {
        return 'spec';
    }

    /** @return BelongsTo<QcSpec, $this> */
    public function spec(): BelongsTo
    {
        return $this->belongsTo(QcSpec::class, 'spec_id');
    }

    /** ⭐ এই মাপ সীমার ভিতরে কি না — সংখ্যায় দুই সীমা (খালি = খোলা), হ্যাঁ/না-তে "হ্যাঁ" */
    public function passes(?string $value, ?bool $ok): bool
    {
        if ($this->kind === self::CHECK) {
            return $ok === true;
        }
        if ($value === null || ! is_numeric($value)) {
            return false;
        }

        return ($this->min_value === null || bccomp($value, (string) $this->min_value, 4) >= 0)
            && ($this->max_value === null || bccomp($value, (string) $this->max_value, 4) <= 0);
    }

    /** ⓘ পাতায় সীমা — "১২–১৪ %", "≥ ৫ g", "≤ ৩" */
    public function range(): string
    {
        if ($this->kind === self::CHECK) {
            return '✓';
        }
        $n = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
        $unit = $this->unit ? ' '.$this->unit : '';

        return match (true) {
            $this->min_value !== null && $this->max_value !== null => $n($this->min_value).'–'.$n($this->max_value).$unit,
            $this->min_value !== null => '≥ '.$n($this->min_value).$unit,
            $this->max_value !== null => '≤ '.$n($this->max_value).$unit,
            default => '—',
        };
    }

    public function auditCompanyId(): ?int
    {
        $id = $this->spec?->company_id;

        return $id === null ? null : (int) $id;
    }

    public function auditBranchId(): ?int
    {
        return null;
    }
}
