<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Services\PartyMessages;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ ফাঁক ১২৪ — গ্রাহকের সতর্কতা, ফোন ধরে (একই মানুষ যে শাখাতেই আসুন)। নম্বর [[PartyMessages::phone()]]-এর রূপে
 *   (01712… আর +8801712… একই); চেনা মোবাইল না হলে অঙ্কগুলোই।
 */
class CustomerFlag extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    public const KINDS = ['vip', 'bad_payer', 'difficult', 'callback'];

    /** ⓘ সাবধানের সতর্কতা লাল, বাকিগুলো তথ্য */
    public const WARNS = ['bad_payer', 'difficult'];

    protected $table = 'svc_customer_flags';

    protected $fillable = ['company_id', 'phone', 'kind', 'note', 'created_by'];

    public static function normal(?string $phone): string
    {
        return PartyMessages::phone($phone) ?? (string) preg_replace('/\\D+/', '', (string) $phone);
    }

    /** @return Collection<int, self> */
    public static function forPhone(?string $phone): Collection
    {
        $n = self::normal($phone);

        return $n === '' ? new Collection : static::query()->where('phone', $n)->orderBy('kind')->get();
    }

    public function tone(): string
    {
        return in_array($this->kind, self::WARNS, true) ? 'danger' : 'info';
    }
}
