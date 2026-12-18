<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;

/**
 * ⓘ ডেমো বীজে কোনো ব্যাংকের হিসাব (1102-এর নিচের পাতা) নেই — চার্টে কেবল দল। গেটওয়ে/কুরিয়ারের পেমেন্ট পদ্ধতির
 *   একটা ব্যাংক লাগে: থাকলে প্রথমটা, নইলে এই কোম্পানিতে একটা বানানো (কাউন্টারের কিস্তির পরীক্ষার একই পথ)।
 *   (cm19, 17 Dec 2026: 1102-এর নিচে খোঁজা firstOrFail → ModelNotFoundException Account।)
 */
trait HasABankLeaf
{
    protected function aBankLeaf(string $suffix = 'WEB'): Account
    {
        $parent = StandardChart::find(StandardChart::BANK);

        return Account::query()->where('parent_id', $parent->id)->where('is_group', false)->orderBy('id')->first()
            ?? Account::query()->create([
                'company_id' => CompanyContext::id(), 'code' => '1102-'.$suffix, 'name_en' => 'Web bank', 'name_bn' => 'Web bank',
                'parent_id' => $parent->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
                'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
            ]);
    }
}
