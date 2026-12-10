<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\Drillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * একটা এন্ট্রি — প্রাইমারি, সেকেন্ডারি (IMS), ডেলিভারি, ফেরত বা আদায় (পরিকল্পনা §৪; মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ `mode` product = সারি থেকে টাকা; value = শুধু মোট টাকা, সারি নেই ([[EntryCalculator]])।
 * ⛔ রিপোর্টে কেবল `approved` গোনা হয় (পরিকল্পনা §১)।
 *
 * @property int $id
 * @property int $company_id
 * @property string $kind
 * @property string $mode
 * @property \Illuminate\Support\Carbon $entry_date
 * @property int $distributor_id
 * @property int|null $sr_member_id
 * @property int|null $route_id
 * @property int|null $outlet_id
 * @property string $source
 * @property string|null $reference
 * @property string $status
 * @property string $gross_amount
 * @property string $return_amount
 * @property string $discount_amount
 * @property string $net_amount
 * @property int|null $outlet_count
 * @property string|null $note
 *
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property \Illuminate\Support\Carbon|null $decided_at
 */
class Entry extends Model implements Drillable
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    public const KINDS = ['primary', 'secondary', 'delivery', 'return', 'collection'];

    public const MODES = ['product', 'value'];

    public const SOURCES = ['sr', 'distributor', 'office', 'abos'];

    public const STATUSES = ['draft', 'submitted', 'returned', 'rejected', 'approved'];

    protected $table = 'si_entries';

    /** ⓘ রিপোর্টের টাকার ঘর থেকে এন্ট্রি খোলা ([[SalesIntelReports]], `drill.source`) — Architecture: প্রতিটা টাকার অঙ্ক উৎসে খোলে */
    public static function drillSourceType(): string
    {
        return 'si_entry';
    }

    public function drillDocumentNo(): string
    {
        return filled($this->reference) ? (string) $this->reference : 'SI-'.$this->id;
    }

    public function drillLabel(): string
    {
        return (string) __('sales_intel::message.entry_kind.'.$this->kind);
    }

    public function drillRoute(): array
    {
        return ['sales_intel.entries.edit', ['entry' => $this->id]];
    }

    protected $fillable = ['kind', 'mode', 'entry_date', 'distributor_id', 'sr_member_id', 'route_id', 'outlet_id', 'source', 'reference', 'outlet_count', 'note'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'gross_amount' => 'decimal:4', 'return_amount' => 'decimal:4', 'discount_amount' => 'decimal:4', 'net_amount' => 'decimal:4',
            'outlet_count' => 'integer',
            'submitted_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    /** @return HasMany<EntryLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(EntryLine::class)->orderBy('line_no');
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<TeamMember, $this> */
    public function sr(): BelongsTo
    {
        return $this->belongsTo(TeamMember::class, 'sr_member_id');
    }

    /** খসড়া বা সংশোধনে ফেরত — কেবল তখনই লেখা বদলায় */
    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }
}
