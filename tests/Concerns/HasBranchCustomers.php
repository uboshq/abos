<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;

/**
 * ⓘ ডেমো বীজে শাখার চালু গ্রাহক কম বা একেবারে নেই হতে পারে — যা আছে নিই, বাকিটা গ্রাহকের নিজের পথে
 *   ([[CustomerService::create()]]: কোড সিরিজ, ফোনের পাহারা, খাতা) বানাই।
 *   (cm19, 17 Dec 2026: শাখার দুজন ধরে নেওয়া পরীক্ষা "Undefined array key 0"।)
 */
trait HasBranchCustomers
{
    /** @return list<Customer> */
    protected function branchCustomers(int $branchId, int $count): array
    {
        $have = Customer::query()->where('branch_id', $branchId)->where('is_active', true)->orderBy('id')->limit($count)->get()->all();

        for ($i = count($have); $i < $count; $i++) {
            $have[] = app(CustomerService::class)->create([
                'name_en' => 'Web Test Buyer '.($i + 1), 'name_bn' => 'Web Test Buyer '.($i + 1),
                'phone' => '0171990'.str_pad((string) ($branchId % 100), 2, '0', STR_PAD_LEFT).str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'branch_id' => $branchId, 'opening_balance' => '0', 'allow_duplicate' => true,
            ]);
        }

        return $have;
    }
}
