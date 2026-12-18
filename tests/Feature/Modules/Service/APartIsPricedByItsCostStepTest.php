<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Services\PartsMarkup;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১১৫: যন্ত্রাংশের দামের ধাপ (pricing matrix)।
 *
 * ⓘ যা ধরে: বন্ধ থাকলে বিক্রয়মূল্য; কেনা দাম ধরে সঠিক ধাপ (সীমায় সমান = সেই ধাপ); "*" না থাকলে ওপরে বিক্রয়মূল্য;
 *   কেনা দাম শূন্য = বিক্রয়মূল্য; গোল ওপরের দিকে; লেখার ক্রম যা-ই হোক ধাপ ছোট থেকে বড়।
 */
final class APartIsPricedByItsCostStepTest extends TestCase
{
    use RefreshDatabase;

    private Product $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->part = Product::query()->firstOrFail();
        $this->part->forceFill(['sale_price' => '999', 'purchase_price' => '400'])->save();
    }

    public function test_off_means_the_sale_price(): void
    {
        app(SettingsService::class)->set('service.parts_markup', '');
        $this->assertSame(0, bccomp(app(PartsMarkup::class)->price($this->part->fresh()), '999', 4));
    }

    public function test_the_cost_step_sets_the_price(): void
    {
        // ⓘ ক্রম উল্টো লেখা — তবু ছোট সীমা আগে
        app(SettingsService::class)->set('service.parts_markup', "*:25\n2000:40\n500:60\nbad line");
        $m = app(PartsMarkup::class);
        $this->assertSame(0, bccomp($m->price($this->part->fresh()), '640', 4), '৪০০ কেনা → +৬০%');

        $this->part->forceFill(['purchase_price' => '500'])->save();
        $this->assertSame(0, bccomp($m->price($this->part->fresh()), '800', 4), 'সীমায় সমান হলে সেই ধাপ।');

        $this->part->forceFill(['purchase_price' => '1000'])->save();
        $this->assertSame(0, bccomp($m->price($this->part->fresh()), '1400', 4));

        $this->part->forceFill(['purchase_price' => '4000'])->save();
        $this->assertSame(0, bccomp($m->price($this->part->fresh()), '5000', 4));

        $this->part->forceFill(['purchase_price' => '0'])->save();
        $this->assertSame(0, bccomp($m->price($this->part->fresh()), '999', 4), '⛔ কেনা দাম শূন্যে হার বসে ফ্রি হলো।');
    }

    public function test_no_star_leaves_the_top_at_sale_price_and_rounding_goes_up(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.parts_markup', "500:33");
        $this->part->forceFill(['purchase_price' => '3000'])->save();
        $this->assertSame(0, bccomp(app(PartsMarkup::class)->price($this->part->fresh()), '999', 4));

        $settings->set('service.parts_markup_round', 10);
        $this->part->forceFill(['purchase_price' => '301'])->save();
        // ৩০১ × ১.৩৩ = ৪০০.৩৩ → ৪১০
        $this->assertSame(0, bccomp(app(PartsMarkup::class)->price($this->part->fresh()), '410', 4));
    }
}
