<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;

/**
 * ⭐ বিউটি অন্য মডিউল বন্ধ থাকলেও চলে (CO, ১৯ ডিসেম্বর ২০২৬): কোনো কোম্পানিতে HR, POS বা Commerce বন্ধ থাকতে পারে।
 * ⓘ ক্লাসগুলো সবসময় লোড থাকে (বাঁধন সুইচ মানে না), তাই বন্ধ মডিউলে ৫০০ হয় না — কিন্তু বন্ধ মডিউলের তথ্য দেখানো বা তার নিয়ম মানাও
 *   ঠিক নয়। এখানে একটাই প্রশ্ন: মডিউলটা এই কোম্পানি/শাখায় চালু কি না — মেনু আর দরজার একই উত্তর ([[MenuSwitches::moduleIsOn()]])।
 */
final class OtherModules
{
    public static function on(string $code): bool
    {
        $module = app(ModuleRegistry::class)->get($code);

        return $module !== null && app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module);
    }
}
