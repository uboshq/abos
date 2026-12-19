<?php

declare(strict_types=1);

namespace App\Modules\Sales\Demo;

use App\Core\Services\SettingsService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;

/**
 * The counter's cash customer for a DEMO company (CO, 19 Dec 2026): a demo run on Star Line stopped at the first paid bill
 *   with "no cash customer set" - the company had never picked one on its Control Panel.
 *
 * Keeps a cash customer that is already set and still there. Otherwise finds one by name (Walk-in, the Bangla name, or the
 *   "Cash Customer" the old demo seeder made), and only when there is none makes it through [[CustomerService::create()]]
 *   - the same path as the customer form - then writes `sales.walkin_customer_id`.
 *
 * Only the demo seeders call this; their command guards the company ([[\App\Console\Commands\Concerns\PicksADemoCompany]]).
 */
final class WalkInCustomer
{
    public const NAME_EN = 'Walk-in customer';

    public const NAME_BN = 'সাধারণ গ্রাহক';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly CustomerService $customers,
    ) {}

    public function ensure(): Customer
    {
        $id = (int) $this->settings->get('sales.walkin_customer_id', 0);
        $set = $id > 0 ? Customer::query()->find($id) : null;
        if ($set !== null) {
            return $set;
        }

        $customer = Customer::query()
            ->where(fn ($q) => $q->whereIn('name_en', [self::NAME_EN, 'Walk-in', 'Cash Customer'])->orWhere('name_bn', self::NAME_BN))
            ->orderBy('id')
            ->first()
            ?? $this->customers->create([
                'name_en' => self::NAME_EN,
                'name_bn' => self::NAME_BN,
                'credit_limit' => 0,
                'credit_days' => 0,
            ]);

        $this->settings->set('sales.walkin_customer_id', $customer->id);

        return $customer;
    }
}
