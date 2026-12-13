<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\ShapesANewCompany;
use App\Models\Company;
use App\Models\User;

/** ⓘ প্রশাসন মডিউল সাজ না দিলে নতুন কোম্পানি সব মডিউল চালু নিয়ে খোলে ([[ShapesANewCompany]]) */
final class NoShapingOfANewCompany implements ShapesANewCompany
{
    public function preset(Company $company, string $businessType, ?User $by): int
    {
        return 0;
    }
}
