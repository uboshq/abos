<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;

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
}
