<?php

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Customer\Support\DealerScreens;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Support\PartyKinds;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ Managio is a shop's product (owner, 20 Dec 2026): no dealer screens, and the distributor, wholesaler and retailer
 *   kinds never show - not in the menu, the customer form or the report filter - even where the company's list has them on.
 *   ABOS/Adi keep all of them. With the dealer screens off the same list stays reachable as "All customers".
 */
final class ManagioHasNoDealersOrDistributorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_managio_hides_the_three_kinds_abos_keeps_them(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        PartyType::query()->whereIn('code', array_keys(PartyKinds::CUSTOMER))->update(['is_active' => true]);

        config(['abos.edition' => 'abos']);
        PartyKinds::forget();
        $this->assertSame([], PartyKinds::offInThisEdition());
        $this->assertTrue(PartyKinds::isOn('DISTRIB'));
        $this->assertTrue(PartyType::query()->shownHere()->where('code', 'DISTRIB')->exists());

        config(['abos.edition' => 'managio']);
        PartyKinds::forget();
        foreach (['DISTRIB', 'WHOLE', 'RETAIL'] as $code) {
            $this->assertFalse(PartyKinds::isOn($code), "⛔ {$code} still in the Managio menu");
            $this->assertFalse(PartyType::query()->shownHere()->where('code', $code)->exists(), "⛔ {$code} still offered in Managio");
        }
        foreach (['CONSUMER', 'CORP', 'WHOLEBUY'] as $code) {
            $this->assertTrue(PartyKinds::isOn($code), "⛔ {$code} must stay in Managio");
        }
    }

    public function test_with_the_dealer_screens_off_the_list_is_all_customers(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        app(SettingsService::class)->set(DealerScreens::SETTING, false);
        app(SettingsService::class)->flush();
        $this->assertTrue(DealerScreens::off());

        $rows = collect((require base_path('app/Modules/Customer/module.php'))['menu']['master']);
        $all = $rows->firstWhere('label', 'customer::menu.all_list');
        $this->assertNotNull($all, '⛔ no "All customers" row');
        $this->assertSame('customer.index', $all['route']);
        $this->assertSame([DealerScreens::class, 'off', []], $all['shown_when']);
        $this->assertSame([DealerScreens::class, 'on', []], $rows->firstWhere('label', 'customer::menu.dealer_list')['shown_when']);
        $this->assertSame('সব গ্রাহক', __('customer::menu.all_list', [], 'bn'));
    }
}
