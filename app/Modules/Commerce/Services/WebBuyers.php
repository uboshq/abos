<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\DuplicateGuard;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use Illuminate\Validation\ValidationException;

/**
 * ওয়েবের ক্রেতা → গ্রাহক — D2-২ (18 Dec 2026)।
 *
 * ⛔ এক ইঞ্জিন: নতুন গ্রাহক [[CustomerService::create()]] দিয়ে — কোড সিরিজ, ফোনের নকল-পাহারা, খাতার খোলা ব্যালেন্স সব ওখানে।
 * ⛔ মালিক, ১২ ডিসেম্বর ২০২৬: একই মানুষ প্রতি শাখায় আলাদা গ্রাহক — তাই খোঁজা কেবল দোকানের শাখায়, অন্য শাখার মিল ধরা হয় না।
 * ⓘ চেনা হয় ফোনে (শেষ ৯ অঙ্ক, [[DuplicateGuard::normalisePhone()]])। নাম মিললে আটকায় না — একই নামে অনেক মানুষ, ফোনই আলাদা করে।
 */
final class WebBuyers
{
    public function __construct(private readonly CustomerService $customers) {}

    /** ⓘ দোকানের শাখায় এই ফোনের গ্রাহক (প্রথমটা) — চেকআউট আর লগইন ([[BuyerLogins]]) একই খোঁজে */
    public function known(Storefront $shop, string $phone): ?Customer
    {
        $needle = DuplicateGuard::normalisePhone($phone);

        if (strlen($needle) < 9) {
            return null;
        }

        return Customer::query()
            ->where('branch_id', $shop->branch_id)
            // ⛔ SQL-এ শেষ 4 অঙ্ক, পুরো মিল PHP-তে — "01719-000111" ধরনে রাখা ফোনে শেষ 9 অঙ্কের LIKE মেলে না
            ->where('phone', 'like', '%'.substr($needle, -4))
            ->orderBy('id')
            ->get()
            ->first(fn (Customer $c) => DuplicateGuard::normalisePhone($c->phone) === $needle);
    }

    public function forPhone(Storefront $shop, string $name, string $phone): Customer
    {
        $needle = DuplicateGuard::normalisePhone($phone);

        if (strlen($needle) < 9) {
            throw ValidationException::withMessages(['phone' => __('commerce::checkout.refuse.phone')]);
        }

        $known = $this->known($shop, $phone);

        if ($known !== null) {
            if (! (bool) $known->is_active) {
                throw ValidationException::withMessages(['phone' => __('commerce::checkout.refuse.inactive')]);
            }

            return $known;
        }

        $name = trim($name);

        return $this->customers->create([
            'name_en' => $name,
            // ⓘ কোম্পানিতে বাংলা নাম বাধ্যতামূলক হলে — ক্রেতা যে নাম লিখেছেন সেটাই
            'name_bn' => $name,
            'phone' => $phone,
            'branch_id' => $shop->branch_id,
            'opening_balance' => '0',
            // ⓘ নামের মিল নরম সংকেত — ওয়েবের ক্রেতাকে "আগে থেকে আছে?" জিজ্ঞেস করার কেউ নেই; ফোনের পাহারা তবু থাকে
            'allow_duplicate' => true,
        ]);
    }
}
