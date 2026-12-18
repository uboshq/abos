<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Licence\LicenceReader;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\User;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Crm\Services\CustomerTimeline;
use App\Modules\Crm\Services\TierPlacement;
use App\Modules\Crm\Services\WonDeals;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Services\SalesQuotationService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ শুধু CRM (মালিক, ১৬ ডিসেম্বর ২০২৬: CRM আলাদা পণ্য — শুধু CRM, CRM+কমার্স, পুরো ABOS)।
 *
 * ⓘ লাইসেন্সে 'crm' সংস্করণ: CRM আর গ্রাহক খোলা, বিক্রি-পয়েন্ট-মজুদ-হিসাব বন্ধ। কোড সব সংস্করণেই বুট হয়, তাই মাপা হয়:
 * CRM-এর কোনো সারি বন্ধ মডিউলের ঠিকানায় যায় না; টাইমলাইন বন্ধ মডিউলের কাগজ দেখায় না; স্তর কাউকে মিথ্যা নামায় না;
 * আর জেতা চুক্তি CRM-এর খাতায় থাকে, বিক্রি চালু হলে একবারই আদেশ হয়।
 */
final class CrmStandsAloneWhenSalesSleepsTest extends TestCase
{
    use RefreshDatabase;

    private string $secretKey;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        config(['abos.licence.public_key' => base64_encode(sodium_crypto_sign_publickey($pair))]);
    }

    protected function tearDown(): void
    {
        File::delete(storage_path('app/'.LicenceReader::PATH));
        parent::tearDown();
    }

    public function test_the_crm_edition_opens_crm_and_customers_and_closes_sales_points_stock_and_books(): void
    {
        $this->crmOnly();
        foreach (['crm' => true, 'customer' => true, 'system_admin' => true, 'sales' => false, 'promotion' => false, 'inventory' => false, 'accounts' => false] as $code => $on) {
            $this->assertSame($on, $this->isOn($code), "{$code} should be ".($on ? 'on' : 'off').' in the CRM edition');
        }
    }

    public function test_no_crm_menu_line_and_no_crm_address_leads_to_a_closed_module(): void
    {
        $this->crmOnly();
        $door = app(RefuseSwitchedOffScreens::class);
        $crm = app(ModuleRegistry::class)->get('crm');
        $this->assertNotNull($crm);

        $lines = 0;
        foreach ($crm->menu as $group => $items) {
            foreach ($items as $item) {
                $lines++;
                $shown = app(MenuSwitches::class)->itemIsOn(app(SettingsService::class), $crm, (string) $group, $item);
                if ($shown) {
                    $this->assertFalse($door->refuses($item['route']), "CRM menu line {$item['route']} is shown but its address is closed");
                }
            }
        }
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (str_starts_with($name, 'crm.')) {
                $this->assertFalse($door->refuses($name), "CRM address {$name} is closed in the CRM edition");
            }
        }
        $this->assertGreaterThanOrEqual(0, $lines);
    }

    public function test_the_timeline_hides_the_bills_of_a_closed_sales_module_and_the_tiers_move_nobody(): void
    {
        $customer = Customer::query()->orderBy('id')->firstOrFail();
        SalesInvoice::create([
            'company_id' => $this->company->id, 'branch_id' => $customer->branch_id ?? $this->company->defaultBranch()?->id,
            'financial_year_id' => FinancialYear::query()->where('is_current', true)->firstOrFail()->id,
            'document_no' => 'CRM-A-1', 'customer_id' => $customer->id, 'trx_date' => now()->subDay()->toDateString(),
            'subtotal' => '5000', 'total' => '5000', 'status' => 'confirmed',
        ]);
        $this->assertContains('CRM-A-1', app(CustomerTimeline::class)->for($customer)->pluck('documentNo')->all());

        $this->crmOnly();
        $this->assertNotContains('CRM-A-1', app(CustomerTimeline::class)->for($customer)->pluck('documentNo')->all());
        $this->assertSame(0, app(TierPlacement::class)->placeAll());
        $this->assertFalse(app(TierPlacement::class)->placeOne($customer));
    }

    public function test_a_won_deal_waits_in_crm_while_sales_sleeps_and_becomes_one_order_when_sales_wakes(): void
    {
        $quotation = $this->acceptedQuotation();
        $this->crmOnly();

        $deal = app(WonDeals::class)->win($quotation);
        $this->assertSame('waiting', $deal->status);
        $this->assertNull($deal->sales_order_id);
        $this->assertSame(0, SalesOrder::query()->where('sales_quotation_id', $quotation->id)->count());
        $this->assertSame(0, app(WonDeals::class)->handOver($this->company->id));
        $this->assertSame($deal->id, app(WonDeals::class)->win($quotation->fresh())->id, 'winning twice made a second deal');

        $this->fullAbos();
        $this->assertSame(1, app(WonDeals::class)->handOver($this->company->id));
        $this->assertSame(0, app(WonDeals::class)->handOver($this->company->id));
        app(WonDeals::class)->win($quotation->fresh());

        $orders = SalesOrder::query()->where('sales_quotation_id', $quotation->id)->pluck('id')->all();
        $this->assertCount(1, $orders, 'the won deal became more than one order');
        $this->assertSame('ordered', $deal->fresh()->status);
        $this->assertSame((int) $orders[0], (int) $deal->fresh()->sales_order_id);
        $this->assertSame(1, WonDeal::acrossDealers()->count());
    }

    public function test_a_quotation_ordered_from_the_sales_screen_meanwhile_is_joined_not_ordered_again(): void
    {
        $quotation = $this->acceptedQuotation();
        $this->crmOnly();
        $deal = app(WonDeals::class)->win($quotation);

        $this->fullAbos();
        $order = app(SalesQuotationService::class)->convert($quotation->fresh());
        $this->assertSame(1, app(WonDeals::class)->handOver($this->company->id));
        $this->assertSame((int) $order->id, (int) $deal->fresh()->sales_order_id);
        $this->assertSame(1, SalesOrder::query()->where('sales_quotation_id', $quotation->id)->count());
    }

    public function test_with_sales_on_a_won_quotation_is_an_order_at_once(): void
    {
        $deal = app(WonDeals::class)->win($this->acceptedQuotation());
        $this->assertSame('ordered', $deal->status);
        $this->assertNotNull($deal->sales_order_id);
    }

    private function acceptedQuotation(): SalesQuotation
    {
        $this->actingAs(User::query()->where('email', 'sales@abos.test')->firstOrFail());
        $product = Product::query()->orderBy('id')->firstOrFail();
        $rate = bccomp((string) $product->sale_price, '0', 4) > 0 ? bcadd((string) $product->sale_price, '0', 4) : '100.0000';
        $service = app(SalesQuotationService::class);
        $draft = $service->create([
            'customer_id' => Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail()->id,
            'trx_date' => now()->toDateString(), 'valid_until' => now()->addDays(10)->toDateString(), 'header_discount' => '0',
        ], [['product_id' => $product->id, 'qty' => '3', 'rate' => $rate]]);

        return $service->accept($service->markSent($service->submit($draft)));
    }

    private function isOn(string $code): bool
    {
        $module = app(ModuleRegistry::class)->get($code);
        $this->assertNotNull($module, $code);

        return app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module);
    }

    private function crmOnly(): void
    {
        config(['abos.licence.enforced' => true]);
        $claims = json_encode(['edition' => 'crm', 'buyer' => 'পরীক্ষার ক্রেতা', 'issued_to' => 'test.abos', 'companies' => 0],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        File::put(storage_path('app/'.LicenceReader::PATH), json_encode([
            'claims' => $claims,
            'signature' => base64_encode(sodium_crypto_sign_detached((string) $claims, $this->secretKey)),
        ]));
        app(LicenceReader::class)->forget();
    }

    private function fullAbos(): void
    {
        config(['abos.licence.enforced' => false]);
        app(LicenceReader::class)->forget();
    }
}
