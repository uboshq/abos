<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একটা পিসের একটা নম্বর — সিরিয়াল, IMEI-১, IMEI-২ বা MAC (মালিক, ১১ ডিসেম্বর ২০২৬; গ্যাজেট কাউন্টার)।
 *
 * ⛔ ইউনিক শর্তটা (কোম্পানি, নম্বর) — ধরন বাদ দিয়ে। ⓘ এক ফোনের IMEI-১ আর আরেক ফোনের IMEI-২ একই হলে সেটা খাতার ভুল বা
 *   নকল নম্বর, আর দুইটাই ধরা দরকার। কোম্পানির বাইরে মেলানো হয় না — দুই কোম্পানির খাতা আলাদা।
 */
class SerialIdentifier extends Model
{
    use BelongsToCompany;
    use HasPublicId;

    /* ⓘ নম্বর বদলানো মানে ফোনের পরিচয় বদলানো — চোরাই বা নকল নম্বরের খোঁজে কে কবে বসাল জানা দরকার */
    use IsAudited;

    protected $table = 'inv_serial_identifiers';

    public const SERIAL = 'SERIAL';

    public const IMEI1 = 'IMEI1';

    public const IMEI2 = 'IMEI2';

    public const MAC = 'MAC';

    /** @var list<string> */
    public const KINDS = [self::SERIAL, self::IMEI1, self::IMEI2, self::MAC];

    protected $fillable = ['company_id', 'serial_number_id', 'kind', 'value'];

    /** @return BelongsTo<SerialNumber, $this> */
    public function piece(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class, 'serial_number_id');
    }

    /** ⓘ খোঁজা আর রাখা একই চেহারায় — বড় হরফ, দুই পাশের ফাঁকা বাদ */
    public static function normalise(string $value): string
    {
        return mb_strtoupper(trim($value));
    }
}
