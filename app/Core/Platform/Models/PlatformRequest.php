<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ⭐ গ্রাহকের অনুরোধ বা নিজে নিবন্ধন — মালিক, ১৩ ডিসেম্বর ২০২৬: তিন পথেই কোম্পানি আসবে।
 * ⓘ অনুরোধ (`request`) অনুমোদনের অপেক্ষায় থাকে; নিজে নিবন্ধন (`signup`) সাথে সাথে ট্রায়ালে খোলে, সারিটা থাকে কোথা থেকে এল তার প্রমাণ।
 *
 * @property int $id
 * @property string $source
 * @property string $status
 * @property string $business_name
 * @property string $business_type
 * @property int|null $platform_plan_id
 * @property string $contact_name
 * @property string $mobile
 * @property string|null $email
 * @property string|null $district
 * @property string|null $note
 * @property int|null $company_id
 * @property Carbon|null $created_at
 */
final class PlatformRequest extends Model
{
    use HasPublicId;
    use IsAudited;

    protected $table = 'platform_requests';

    protected $fillable = ['source', 'status', 'business_name', 'business_type', 'platform_plan_id', 'contact_name', 'mobile', 'email',
        'district', 'note', 'ip', 'company_id', 'decided_by', 'decided_at', 'decision_note'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<PlatformPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlatformPlan::class, 'platform_plan_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** ⓘ অডিট প্ল্যাটফর্মের নিজের কোম্পানির খাতায় — চলতি কোম্পানির নয় (কর্মী কোনো গ্রাহকের কোম্পানিতে বসে বদলালে সেখানে উঠত); প্ল্যাটফর্মের কোম্পানি না থাকলে লেখা হয় না */
    public function auditCompanyId(): ?int
    {
        $id = Company::query()->where('platform_status', 'vendor')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** ⓘ প্ল্যাটফর্মের সারি কোনো শাখার নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }
}
