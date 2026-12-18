<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\ExportRules;
use App\Core\Module\ModuleRegistry;
use Illuminate\Http\Request;

/**
 * ⭐ তালিকা-রপ্তানির সব মডিউলের নিয়মের খাতা ([[ExportRules]]; CRM চতুর্থ ফাঁক ৩০, abos-64-এর পর্যালোচনা ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রতিটা মডিউল নিজের নিয়ম `module.php`-র `export_rules`-এ ঘোষণা করে; এখানে মডিউলের ক্রমে একে একে জিজ্ঞেস, প্রথম
 *   অ-null উত্তরই খাটে। কোনো মডিউলের নিয়ম না থাকলে null — সাধারণ চাবি আর খাতা আগের মতো ([[ExportListing]])।
 * ⛔ কোর কোনো মডিউলের নাম জানে না — নামগুলো মডিউলের নিজের ফাইলের ডেটা।
 */
final class ExportRuleBook implements ExportRules
{
    public function __construct(private readonly ModuleRegistry $modules) {}

    public function for(Request $request): ?array
    {
        foreach ($this->modules->all() as $module) {
            foreach ($module->exportRules as $class) {
                $rule = app($class)->for($request);
                if ($rule !== null) {
                    return $rule;
                }
            }
        }

        return null;
    }
}
