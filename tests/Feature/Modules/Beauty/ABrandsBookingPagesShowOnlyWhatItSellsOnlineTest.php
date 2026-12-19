<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServicePrice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital D1: a brand's public booking pages — the brand slug picks the company; only active brands, only Beauty-on
 * companies; a branch of another brand is not found; only online-bookable services with the most specific price; clinical
 * services come as a request only (owner decision 19 Dec); only online-visible professionals of that branch.
 */
final class ABrandsBookingPagesShowOnlyWhatItSellsOnlineTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    private Branch $branch;

    private Branch $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        $this->other = Branch::query()->where('company_id', $company->id)->whereKeyNot($this->branch->id)->orderBy('id')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $this->brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'accent' => '#b4235a', 'active' => true]);
        $second = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Second Brand', 'booking_slug' => 'second', 'active' => true]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $this->brand->id]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->other->id, 'brand_id' => $second->id]);

        $cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'LSR', 'name_en' => 'Laser session', 'duration_min' => 30, 'price' => '5000', 'online_bookable' => true, 'clinical' => true]);
        Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'DESK', 'name_en' => 'Desk only massage', 'duration_min' => 60, 'price' => '2000', 'online_bookable' => false]);
        Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'OLD', 'name_en' => 'Retired wax', 'duration_min' => 20, 'price' => '500', 'online_bookable' => true, 'active' => false]);

        // most specific price wins: brand 1100 < branch 1150 < brand+branch 1200; a future price is not yet valid
        foreach ([[$this->brand->id, null, '1100', null], [null, $this->branch->id, '1150', null], [$this->brand->id, $this->branch->id, '1200', null],
            [$this->brand->id, $this->branch->id, '9999', now()->addMonth()->toDateString()]] as [$brandId, $branchId, $price, $from]) {
            ServicePrice::query()->forceCreate(['company_id' => $company->id, 'service_id' => $cut->id, 'brand_id' => $brandId, 'branch_id' => $branchId, 'price' => $price, 'valid_from' => $from]);
        }

        Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Hidden Rumana', 'home_branch_id' => $this->branch->id, 'online_visible' => false]);
        Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Other Tania', 'home_branch_id' => $this->other->id, 'online_visible' => true]);
    }

    public function test_the_brand_page_lists_its_own_branches_and_the_branch_page_its_online_services(): void
    {
        $this->get(route('beauty.public.book', 'glow'))->assertOk()
            ->assertSee('data-branch="'.$this->branch->public_id.'"', false)
            ->assertDontSee('data-branch="'.$this->other->public_id.'"', false)
            ->assertSee('<style data-brand-accent', false);

        $page = $this->get(route('beauty.public.book.branch', ['glow', $this->branch->public_id]))->assertOk();
        $page->assertSee('Hair cut')->assertSee('1,200.00')->assertDontSee('9,999.00')
            ->assertSee('Laser session')->assertSee('data-request-only', false)
            ->assertDontSee('Desk only massage')->assertDontSee('Retired wax')
            ->assertSee('Nadia')->assertDontSee('Hidden Rumana')->assertDontSee('Other Tania');
        $this->assertSame(1, substr_count((string) $page->getContent(), 'data-request-only'));
    }

    public function test_wrong_brand_wrong_branch_inactive_brand_or_beauty_off_is_not_found(): void
    {
        $this->get(route('beauty.public.book', 'nobody'))->assertNotFound();
        $this->get('/book/Glow!')->assertNotFound();
        // another brand's branch is not this brand's
        $this->get(route('beauty.public.book.branch', ['glow', $this->other->public_id]))->assertNotFound();
        $this->get(route('beauty.public.book.branch', ['glow', 'not-a-uuid']))->assertNotFound();

        $this->brand->forceFill(['active' => false])->save();
        $this->get(route('beauty.public.book', 'glow'))->assertNotFound();

        $this->brand->forceFill(['active' => true, 'accent' => 'red;} body{display:none'])->save();
        $this->get(route('beauty.public.book', 'glow'))->assertOk()->assertDontSee('data-brand-accent', false);

        app(SettingsService::class)->set('beauty.enabled', false);
        $this->get(route('beauty.public.book', 'glow'))->assertNotFound();
    }
}
