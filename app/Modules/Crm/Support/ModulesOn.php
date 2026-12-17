<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;

/**
 * অন্য মডিউল এই কোম্পানি আর শাখায় চালু কি না — মেনু আর দরজার একই উত্তর ([[MenuSwitches::moduleIsOn()]]:
 * লাইসেন্স, কোম্পানির সুইচ, শাখার সারি)।
 *
 * ⭐ CRM আলাদা পণ্য (মালিক, ১৬ ডিসেম্বর ২০২৬): কোড সব সংস্করণেই বুট হয়, তাই বিক্রি বা পয়েন্টের ইঞ্জিন সবসময় আছে।
 * কিন্তু বন্ধ মডিউলের জিনিস CRM দেখায় না, আর সেদিকে কোনো পথও দেয় না।
 */
final class ModulesOn
{
    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function on(string $code): bool
    {
        $module = $this->registry->get($code);

        return $module !== null && $this->switches->moduleIsOn($this->settings, $module);
    }

    /**
     * ⭐ লগইন ছাড়া খোলা দরজা (ফর্ম, চ্যাট, কোটের লিংক, শেয়ার করা কাগজ …) — প্রসঙ্গের কোম্পানি চালু, শাখা চালু, আর CRM চালু।
     *
     * ⛔ Service Mgt-এর রিভিউ (১৯ ডিসেম্বর ২০২৬): api-র গোষ্ঠীতে `picks_its_company` কাজ করে না (পাহারা কেবল web-এ),
     *   তাই প্ল্যাটফর্মে স্থগিত বা বন্ধ কোম্পানির ফর্ম আর চ্যাট উত্তর নিত। এখন প্রতিটা অতিথি দরজা কোম্পানি চিনে এখানে জিজ্ঞেস করে।
     */
    public function guestDoorOpen(): bool
    {
        $companyId = CompanyContext::id();
        if ($companyId === null || ! Company::query()->withoutGlobalScopes()->whereKey($companyId)->where('is_active', true)->exists()) {
            return false;
        }
        $branchId = CompanyContext::branchId();
        if ($branchId !== null && ! Branch::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereKey($branchId)->where('is_active', true)->exists()) {
            return false;
        }

        return $this->on('crm');
    }
}
