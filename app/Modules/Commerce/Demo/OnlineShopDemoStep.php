<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Services\SettingsService;

/**
 * ⭐ The online side of the e-commerce demo business (CO, 20 Dec 2026) - `database/demo/ecommerce.php` 'extras'. The common
 *   part (goods, suppliers, buying and selling, costs, day close) runs from the file; here the online shop's own: a live shop
 *   with listings and a price list, a hub, a rider and a delivery zone, online orders in every state, a flash sale, then the
 *   shop's set-up screens and the buyer-side screens.
 * ⓘ Same path as commerce:demo ([[CommerceDemoSeeder]], [[CommerceDemoExtras]], [[CommerceDemoBuyers]]), with the demo
 *   businesses' 010 numbers; no SMS or mail goes out; a second run adds nothing (each part's MARK).
 */
final class OnlineShopDemoStep implements DemoStep
{
    public function run(DemoRun $run): void
    {
        // ⓘ the kind "ecommerce" switches Commerce on ([[\App\Core\Contracts\SetsUpABusinessKind]]); a file run without it says so
        if (! (bool) app(SettingsService::class)->get('commerce.enabled')) {
            $run->note('online shop skipped: Commerce is off for this company');

            return;
        }

        $shop = app(CommerceDemoSeeder::class)->usePhonePrefix('010')->run($run->company, $run->user);
        if ($shop['done']) {
            $run->count('online listings', (int) $shop['listings']);
            $run->count('online orders', (int) $shop['orders']);
            if ((int) ($shop['stuck'] ?? 0) > 0) {
                $run->note(sprintf('online: %d order(s) stopped before their planned state (a step this company refuses)', (int) $shop['stuck']));
            }
            if ((int) $shop['held'] > 0) {
                $run->note(sprintf('online: %d order(s) wait for a signature this company asks for', (int) $shop['held']));
            }
        }
        foreach (['shop' => app(CommerceDemoExtras::class)->run(), 'buyers' => app(CommerceDemoBuyers::class)->usePhonePrefix('010')->run()] as $part => $result) {
            foreach ((array) $result['made'] as $what => $n) {
                $run->count('online '.$part.' '.$what, (int) $n);
            }
        }
    }
}
