<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Contracts\Drillable;
use App\Core\Support\DocumentStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * ⭐ ড্যামেজ পাসের তালিকা (DMP-…) — মালিক, ২৫ ডিসেম্বর ২০২৬ ([[DamagePassService]])।
 *
 * ⓘ কোম্পানির পাস করা এক মাসের ড্যামেজ, অনেক পার্টির — এন্ট্রি একসাথে, পোস্টিং প্রতিটা পার্টির নিজের ক্রেডিট নোটে।
 * ⓘ নিজে খাতায় কিছু বসায় না; খাতায় বসে সারির নোটগুলো (CN-…)।
 *
 * @property Carbon $trx_date
 */
class DamagePass extends Model implements Drillable
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use ScopedToUserDealers;
    use SoftDeletes;

    public const DOC_TYPE = 'DMP';

    protected $table = 'acc_damage_passes';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'claim_month', 'pass_ref', 'pass_date', 'trx_date', 'line_count', 'total',
        'narration', 'status', 'confirmed_by', 'confirmed_at', 'cancel_reason', 'cancelled_by', 'cancelled_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'pass_date' => 'date',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'line_count' => 'integer',
            'total' => 'decimal:4',
        ];
    }

    /**
     * ⓘ সারির নিজের ডিলার-দেয়াল এখানে তোলা: পাতাটা খোলে কেবল যাঁর নাগালে তালিকার সব ডিলার, আর পোস্ট সব সারি না দেখলে অর্ধেক
     * নোট বানিয়ে "পোস্ট হয়েছে" বলত।
     *
     * @return HasMany<DamagePassLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(DamagePassLine::class, 'damage_pass_id')
            ->withoutGlobalScope(DamagePassLine::DEALER_WALL)->orderBy('line_no');
    }

    /**
     * ⛔ ডিলারের দেয়াল — এক কাগজে অনেক ডিলারের টাকা, তাই দেখা যায় কেবল সব সারির ডিলার নিজের হলে ([[ScopedToUserDealers]])।
     *
     * @param  Builder<static>  $builder
     */
    public function applyDealerWall(Builder $builder, QueryBuilder $dealerIds): void
    {
        $builder->where('acc_damage_passes.line_count', '=', fn (QueryBuilder $q) => $q->selectRaw('count(*)')
            ->from('acc_damage_pass_lines')
            ->whereColumn('acc_damage_pass_lines.company_id', 'acc_damage_passes.company_id')
            ->whereColumn('acc_damage_pass_lines.damage_pass_id', 'acc_damage_passes.id')
            ->whereIn('acc_damage_pass_lines.customer_id', $dealerIds));
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::DRAFT;
    }

    public function isConfirmed(): bool
    {
        return $this->status === DocumentStatus::CONFIRMED;
    }

    public function isCancelled(): bool
    {
        return $this->status === DocumentStatus::CANCELLED;
    }

    public static function drillSourceType(): string
    {
        return 'damage_pass';
    }

    public function drillDocumentNo(): string
    {
        return (string) $this->document_no;
    }

    public function drillLabel(): string
    {
        return (string) $this->document_no;
    }

    public function drillRoute(): array
    {
        return ['accounts.damage_pass.show', ['pass' => $this->id]];
    }
}
