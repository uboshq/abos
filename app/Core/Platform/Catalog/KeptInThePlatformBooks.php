<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

use App\Models\Company;

/**
 * ⓘ ক্যাটালগের সারির অডিট প্ল্যাটফর্মের নিজের কোম্পানির খাতায় — চলতি কোম্পানির নয় (কর্মী কোনো গ্রাহকের কোম্পানিতে বসে
 *   বদলালে সেখানে উঠত); প্ল্যাটফর্মের কোম্পানি না থাকলে লেখা হয় না ([[PlatformPlan::auditCompanyId()]]-এর যমজ)।
 */
trait KeptInThePlatformBooks
{
    public function auditCompanyId(): ?int
    {
        $id = Company::query()->where('platform_status', 'vendor')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** ⓘ ক্যাটালগের সারি কোনো শাখার নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }
}
