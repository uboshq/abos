<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;

/**
 * ⓘ লগইনের পরীক্ষার মানুষটা একটা কোম্পানির কর্মী — আসল জীবনে যেমন।
 *
 * ⛔ কোম্পানিহীন মানুষ কোনো পাতাই পান না ([[ResolveCompanyContext]], ৪০৩ "কোনো কোম্পানি নেই") — তাই "আমার ডিভাইস", দুই ধাপ,
 *   আঙুল/মুখ যোগ করা বা নিষ্ক্রিয়তার মিনিট মাপতে হলে মানুষটাকে আগে কোম্পানিতে বসাতে হয়। ⓘ পাহারাটা ঢিলা নয় —
 *   পরীক্ষাই আসল মানুষের মতো হলো (৮ ডিসেম্বর ২০২৬, fe/login-v2-এর পুরো রানের লাল)।
 */
trait WorksInACompany
{
    protected function putInACompany(User $user, string $code = 'LGN'): Company
    {
        $company = Company::query()->create(['code' => $code, 'name_en' => 'Login Test Traders']);
        $branch = Branch::query()->create(['company_id' => $company->id, 'code' => 'MAIN', 'name_en' => 'Main', 'is_default' => true]);

        $user->companies()->attach($company->id, ['is_active' => true]);
        $user->forceFill(['current_company_id' => $company->id, 'current_branch_id' => $branch->id])->save();
        CompanyContext::set($company->id, $branch->id);

        return $company;
    }
}
