<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ বিউটি শাখার হোটেল-PMS সংযোগ (পরিকল্পনার সারি 95; [[\App\Modules\Beauty\Pms\RoomCharges]]) — শাখাপ্রতি একটা, ডিফল্ট বন্ধ।
 *
 * @property bool $enabled
 * @property string $driver manual|http
 */
class PmsLink extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const MANUAL = 'manual';

    public const HTTP = 'http';

    public const DRIVERS = [self::MANUAL, self::HTTP];

    protected $table = 'bw_pms_links';

    protected $guarded = ['id', 'public_id', 'company_id'];

    /** ⛔ গোপন চাবি পাতায়, JSON-এ বা অডিটে কখনো নয় */
    protected $hidden = ['secret', 'callback_token'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'secret' => 'encrypted'];
    }

    public function auditIgnores(): array
    {
        return ['secret', 'callback_token'];
    }

    public function nameWithPoint(): string
    {
        return 'PMS · '.(string) \App\Models\Branch::query()->whereKey($this->branch_id)->value('name_en');
    }

    /**
     * The hotel (a customer) the spa bills go to. Company wall (and dealer wall), no branch wall.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'hotel_customer_id');
    }
}
