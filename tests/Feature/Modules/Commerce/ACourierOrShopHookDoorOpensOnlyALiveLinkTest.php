<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\MarketplaceLink;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Commerce\TokenDoors\CourierHookDoor;
use App\Modules\Commerce\TokenDoors\MarketplaceHookDoor;
use App\Modules\Commerce\TokenDoors\PaymentReturnDoor;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * The proof of [[CourierHookDoor]] and [[MarketplaceHookDoor]] (20 Dec 2026): a courier's or an outside shop's news address
 * opens only for a hook token of a real account or link - an unknown token, and any token of a company with Commerce off,
 * are 404 before the controller reads a byte. [[PaymentReturnDoor]] too: a gateway return for a transaction nobody started is 404.
 */
final class ACourierOrShopHookDoorOpensOnlyALiveLinkTest extends TestCase
{
    use HasABankLeaf;
    use HasBranchCustomers;
    use RefreshDatabase;

    private Company $company;

    private string $courierToken;

    private string $shopToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        $this->commerce(true);

        $method = PaymentMethod::query()->create(['code' => 'HKCOD', 'name_en' => 'Hook COD', 'kind' => 'mfs', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $this->courierToken = str_repeat('c', 40);
        CourierAccount::query()->create(['courier' => 'steadfast', 'payment_method_id' => $method->id, 'sandbox' => false,
            'is_active' => true, 'hook_token' => $this->courierToken, 'credentials' => ['api_key' => 'k', 'secret_key' => 's']]);

        $list = PriceList::query()->create(['code' => 'THOOK', 'name_en' => 'Hook', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'HOOK', 'name_en' => 'Hook shop', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shopToken = str_repeat('m', 40);
        MarketplaceLink::query()->create(['company_id' => $this->company->id, 'storefront_id' => $shop->id,
            'customer_id' => $this->branchCustomers((int) $branch->id, 1)[0]->id, 'kind' => 'shopify', 'name' => 'Hook Shopify',
            'hook_token' => $this->shopToken, 'is_active' => true, 'push_stock' => false,
            'credentials' => ['shop_domain' => 'hook.myshopify.com', 'admin_token' => 'x', 'webhook_secret' => 'whsec', 'location_id' => '1']]);
    }

    public function test_only_a_real_hook_token_of_an_open_company_gets_in(): void
    {
        $this->assertNotNull(app(CourierHookDoor::class)->open($this->courierToken));
        $this->assertNotNull(app(MarketplaceHookDoor::class)->open($this->shopToken));
        $this->assertNull(app(CourierHookDoor::class)->open($this->shopToken), 'a shop link is no courier account');
        $this->assertNull(app(MarketplaceHookDoor::class)->open($this->courierToken), 'a courier account is no shop link');

        $unknown = str_repeat('z', 40);
        $this->postJson(route('api.commerce.courier.hook', ['courier' => 'steadfast', 'token' => $unknown]), [])->assertNotFound();
        $this->postJson(route('api.commerce.marketplace.hook', $unknown), [])->assertNotFound();

        $this->commerce(false);
        $this->postJson(route('api.commerce.courier.hook', ['courier' => 'steadfast', 'token' => $this->courierToken]), [])->assertStatus(404);
        $this->postJson(route('api.commerce.marketplace.hook', $this->shopToken), [])->assertStatus(404);
    }

    public function test_a_gateway_return_for_an_unknown_transaction_is_404(): void
    {
        $unknown = 'C000000AAAAAAAAAAAAAA';
        $this->assertNull(app(PaymentReturnDoor::class)->open($unknown));
        $this->post(route('api.commerce.pay.return', $unknown), ['status' => 'VALID'])->assertNotFound();
        $this->get(route('api.commerce.pay.return', $unknown))->assertStatus(404);
    }

    /** A guest call clears the company context, so the switch is set for the company again. */
    private function commerce(bool $on): void
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(SettingsService::class)->set('commerce.enabled', $on);
    }
}
