<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/** ⭐ CRM তৃতীয় ফাঁক ১৮ — একটা পাতা-দেখা ([[SiteTracker]]); দর্শক আর উইজেট ধরে ঘণ্টার সীমা আছে, তাই অডিটের ভার মাপা */
class SiteView extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use ScopedToUserBranch;

    /** ⓘ কেবল যোগ হয় — বদলের সময় রাখার কিছু নেই */
    public const UPDATED_AT = null;

    protected $table = 'crm_site_views';

    protected $fillable = ['company_id', 'branch_id', 'visitor_id', 'path', 'title', 'referrer', 'at'];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }

    /**
     * ⛔ একটা পাতা-দেখা বদলায় না — কেবল যোগ হয় ([[SiteTracker::beat()]]) আর মোছে ("ভুলে যাও", ১৮০ দিন); তাই অডিটের বাইরে
     * (CO, ২০ ডিসেম্বর ২০২৬; [[AnAppendOnlyLogCannotBeRewrittenTest]])। ⓘ মোছা খোলা — ব্যক্তিগত তথ্য সত্যিই মুছতে হয়।
     */
    protected static function booted(): void
    {
        static::updating(function (self $view): void {
            throw new \LogicException('⛔ পাতা-দেখার সারি বদলানো যায় না — #'.$view->id.'; কেবল যোগ হয় আর মোছে।');
        });
    }
}
