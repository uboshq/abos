<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\Company;
use App\Models\User;

/**
 * ⭐ নতুন কোম্পানির শুরুর সাজ — ব্যবসার ধরন ধরে কোন মডিউল চালু (প্ল্যাটফর্ম পরিকল্পনা ১৩ ডিসেম্বর ২০২৬)।
 * ⓘ কোর মডিউলের নাম জানে না — সাজটা প্রশাসন মডিউল দেয় ([[\App\Modules\SystemAdmin\Support\PlatformModules]]); না থাকলে কিছুই বদলায় না।
 */
interface ShapesANewCompany
{
    /** @return int যতগুলো সুইচ বদলাল */
    public function preset(Company $company, string $businessType, ?User $by): int;
}
