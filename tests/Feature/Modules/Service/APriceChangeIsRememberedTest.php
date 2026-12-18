<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\PriceItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৪৯: দামের তালিকার দাম বদলের ইতিহাস (অডিটের খাতা থেকে)।
 *
 * ⓘ যা ধরে: দাম বদলালে আগে আর পরে দুটোই দেখায়; নামের বদল এই পাতায় নয়।
 */
final class APriceChangeIsRememberedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_labour_price_change_shows_before_and_after(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('service.enabled', true); // ⓘ sv23: মডিউল নিজে থেকে বন্ধ — পর্দা ৪০৪ দিত
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $item = PriceItem::query()->create(['device_type' => 'phone', 'brand' => 'HistBrand', 'model' => 'H1', 'name' => 'Screen change', 'labour_price' => '1500', 'is_active' => true]);
        $item->update(['labour_price' => '1750']);
        $item->update(['name' => 'Screen change (renamed)']);

        $page = $this->get(route('service.price.history'))->assertOk()->assertSee('data-price-history', false);
        $page->assertSee('HistBrand')->assertSee(\App\Core\Support\Money::format('1500'))->assertSee(\App\Core\Support\Money::format('1750'));
        $this->get(route('service.price.index'))->assertOk()->assertSee(route('service.price.history'), false);
    }
}
