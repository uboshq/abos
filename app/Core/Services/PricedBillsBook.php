<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;

/**
 * ⭐ সব মডিউলের [[BillPricedElsewhere]] (module.php-র `priced_bills`) একসাথে — মডিউলের ক্রমে, প্রথম যে উত্তর দেয় সেটাই।
 *
 * ⓘ আগে একটাই বাঁধন ছিল (বিউটি); রেস্টুরেন্টও নিজের দামে বিল রাখে, আর যে মডিউল শেষে বাঁধত সেই জিতত (Tab2, Abos CO, 19 Dec 2026)।
 * ⓘ কেবল এই কোম্পানিতে চালু আর লাইসেন্স-থাকা মডিউল জিজ্ঞাসিত হয় ([[InboundReplyBook]]-এর একই পথ); কোর কোনো মডিউলের নাম জানে না।
 */
final class PricedBillsBook implements BillPricedElsewhere
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function owner(int $salesInvoiceId): ?string
    {
        foreach ($this->members() as $member) {
            $owner = $member->owner($salesInvoiceId);
            if ($owner !== null) {
                return $owner;
            }
        }

        return null;
    }

    public function pricedLine(int $productId, string $rate): ?string
    {
        foreach ($this->members() as $member) {
            $reason = $member->pricedLine($productId, $rate);
            if ($reason !== null) {
                return $reason;
            }
        }

        return null;
    }

    public function paidBefore(int $salesInvoiceId): array
    {
        $ids = [];
        foreach ($this->members() as $member) {
            $ids = [...$ids, ...$member->paidBefore($salesInvoiceId)];
        }

        return array_values(array_unique($ids));
    }

    /** @return iterable<BillPricedElsewhere> */
    private function members(): iterable
    {
        foreach ($this->modules->all() as $module) {
            if ($module->pricedBills === [] || ! $this->switches->moduleIsOn($this->settings, $module) || ! app(LicensedModules::class)->covers($module->code)) {
                continue;
            }
            foreach ($module->pricedBills as $class) {
                $member = app($class);
                if ($member instanceof BillPricedElsewhere) {
                    yield $member;
                }
            }
        }
    }
}
