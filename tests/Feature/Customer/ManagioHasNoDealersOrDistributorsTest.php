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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⛔ Managio is a shop's product (owner, 20 Dec 2026): no dealer screens, and no channel partner kind (distributor, stockist,
 *   sub-distributor, sub-stockist, sub-dealer, micro distributor, franchisee) ever shows - not in the menu, the customer form or
 *   the report filter - even where the company's list has them on. B2C and the four B2B kinds (wholesaler and retailer included)
 *   stay. ABOS/Adi keep all of them. "All customers" is always in the menu.
 */
final class ManagioHasNoDealersOrDistributorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_managio_hides_the_channel_kinds_abos_keeps_them(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        PartyType::query()->whereIn('code', array_keys(PartyKinds::CUSTOMER))->update(['is_active' => true]);

        config(['abos.edition' => 'abos']);
        PartyKinds::forget();
        $this->assertSame([], PartyKinds::offInThisEdition());
        foreach (PartyKinds::channelCodes() as $code) {
            $this->assertTrue(PartyKinds::isOn($code), "⛔ {$code} missing in ABOS");
            $this->assertTrue(PartyType::query()->shownHere()->where('code', $code)->exists(), "⛔ {$code} not offered in ABOS");
        }

        // ⓘ এডিশন নয়, কোম্পানির ব্যবসার পরিবার (মালিক, ২২ ডিসেম্বর ২০২৬: এক সফটওয়্যার; e75fe8221) — দোকান হলে চ্যানেলের ধরন নেই
        DB::table('companies')->where('id', $company->id)->update(['business_type' => 'grocery', 'business_kinds' => null]);
        app()->forgetInstance('party-kinds.shop.'.$company->id);
        PartyKinds::forget();
        $this->assertCount(7, PartyKinds::channelCodes());
        foreach (PartyKinds::channelCodes() as $code) {
            $this->assertFalse(PartyKinds::isOn($code), "⛔ {$code} still in the Managio menu");
            $this->assertFalse(PartyType::query()->shownHere()->where('code', $code)->exists(), "⛔ {$code} still offered in Managio");
        }
        foreach (['CONSUMER', 'CORP', 'WHOLEBUY', 'WHOLE', 'RETAIL'] as $code) {
            $this->assertTrue(PartyKinds::isOn($code), "⛔ {$code} must stay in Managio");
        }
    }

    public function test_all_customers_is_always_there_and_the_channel_list_follows_the_dealer_screens(): void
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
        $this->assertArrayNotHasKey('shown_when', $all, '⛔ "All customers" must show in every edition');
        $channel = $rows->firstWhere('label', 'customer::menu.channel_list');
        $this->assertNotNull($channel, '⛔ no "All channel partners" row');
        $this->assertSame(['segment' => PartyKinds::CHANNEL], $channel['route_params']);
        $this->assertSame([DealerScreens::class, 'on', []], $channel['shown_when']);
        $this->assertSame('সব গ্রাহক', __('customer::menu.all_list', [], 'bn'));
    }
}
