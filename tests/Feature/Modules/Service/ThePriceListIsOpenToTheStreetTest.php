<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\PriceItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৩৭: মেরামতের দামের খোলা তালিকা ([[PublicPriceController]]).
 *
 * ⓘ যা ধরে: সেটিং বন্ধ হলে 404; চালু হলে লগইন ছাড়া চালু সারি আর মজুরি দেখায়, বন্ধ সারি নয়; খোঁজা চলে।
 */
final class ThePriceListIsOpenToTheStreetTest extends TestCase
{
    use RefreshDatabase;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->code = strtolower((string) $company->code);
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
        PriceItem::query()->create(['brand' => 'Samsung', 'model' => 'A15', 'name' => 'Screen change', 'labour_price' => '650', 'warranty_days' => 30, 'is_active' => true]);
        PriceItem::query()->create(['brand' => 'Nokia', 'model' => 'C21', 'name' => 'Battery change', 'labour_price' => '300', 'is_active' => true]);
        PriceItem::query()->create(['brand' => 'Old', 'model' => 'X1', 'name' => 'Retired job', 'labour_price' => '999', 'is_active' => false]);
        CompanyContext::clear();
    }

    public function test_closed_until_the_shop_opens_it(): void
    {
        $this->get(route('service.prices.public', ['company' => $this->code]))->assertNotFound();
    }

    public function test_open_it_shows_active_prices_and_finds(): void
    {
        CompanyContext::set(Company::query()->where('code', 'TDEPOT')->value('id'));
        app(SettingsService::class)->set('service.price_list_public', true);
        CompanyContext::clear();

        $this->get(route('service.prices.public', ['company' => $this->code]))->assertOk()
            ->assertSee('Screen change')->assertSee('Battery change')->assertDontSee('Retired job');
        $this->get(route('service.prices.public', ['company' => $this->code, 'q' => 'nokia']))->assertOk()
            ->assertSee('Battery change')->assertDontSee('Screen change');
        $this->get(route('service.prices.public', ['company' => 'no-such-shop']))->assertNotFound();
    }

    /** ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): `?q[]=x` আগে `(string)` অ্যারে থেকে ৫০০ দিত — এখন খালি খোঁজ, পুরো তালিকা */
    public function test_a_list_in_the_search_box_is_an_empty_search_not_a_500(): void
    {
        CompanyContext::set(Company::query()->where('code', 'TDEPOT')->value('id'));
        app(SettingsService::class)->set('service.price_list_public', true);
        CompanyContext::clear();

        $this->get('/repair/prices/'.$this->code.'?q[]=nokia')->assertOk()
            ->assertSee('Screen change')->assertSee('Battery change')->assertDontSee('Retired job');
    }
}
