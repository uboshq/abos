<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Beauty\Services\Digital\PayLinks;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Sales\Services\InvoicePayLinks;
use Illuminate\Console\Command;

/**
 * Online payments that never got their final answer are asked about again at the gateway (31 Dec 2026): the shop's
 * ([[OnlinePayments::recheckDue()]]), the salon's pay links ([[PayLinks::recheckDue()]]) and the sales bills' ([[InvoicePayLinks::recheckDue()]]). Money found is booked by the
 * same road as a return or an IPN, once. A company without gateway keys or with the module off is not touched.
 */
final class PaymentsRecheck extends Command
{
    protected $signature = 'payments:recheck';

    protected $description = 'Ask the payment gateways again about online payments whose buyer never came back';

    public function handle(ModuleRegistry $modules, MenuSwitches $switches): int
    {
        $asked = 0;
        $paid = 0;

        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($modules, $switches, &$asked, &$paid): void {
                foreach (['commerce' => OnlinePayments::class, 'beauty' => PayLinks::class, 'sales' => InvoicePayLinks::class] as $code => $service) {
                    $module = $modules->get($code);

                    if ($module === null || ! $switches->moduleIsOn(app(SettingsService::class), $module)) {
                        continue;
                    }

                    [$a, $p] = app($service)->recheckDue();
                    $asked += $a;
                    $paid += $p;
                }
            });
        }

        $this->info("asked: {$asked}, paid: {$paid}");

        return self::SUCCESS;
    }
}
