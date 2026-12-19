<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Brand;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The brand screen ([[\App\Modules\Beauty\Http\Controllers\Masters\BrandController]]; demo walk, 19 Dec 2026): a brand could be picked on
 * a branch and every online page opened under one, but no screen made one - so no salon could ever open its booking page.
 *
 * - the owner makes a brand; its address is cut to small letters and must pass the public door's own rule, and be free in every company
 * - the list shows it with its row menu; taking it out of use closes /book/{slug} at once
 * - the menu has Brands and the Book Now links; another company's brand is a 404
 */
final class TheSalonMakesItsOwnBrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_a_brand_is_made_on_its_screen_with_a_checked_address_and_its_off_switch_closes_the_pages(): void
    {
        $this->get(route('beauty.brand.index'))->assertOk()->assertSee(__('beauty::master.brands.none'));
        $this->get(route('beauty.brand.create'))->assertOk()->assertSee('name="booking_slug"', false);

        $this->post(route('beauty.brand.store'), ['name_en' => 'Glow', 'booking_slug' => 'Glow Salon!', 'active' => '1'])
            ->assertSessionHasErrors('booking_slug');
        $this->post(route('beauty.brand.store'), ['name_en' => 'Glow', 'booking_slug' => 'glow-salon', 'accent' => 'pink', 'active' => '1'])
            ->assertSessionHasErrors('accent');
        $this->assertSame(0, Brand::query()->count(), 'a refused form makes nothing');

        $this->post(route('beauty.brand.store'), ['name_en' => 'Glow', 'name_bn' => 'গ্লো', 'booking_slug' => '  GLOW-Salon ', 'accent' => '#be185d', 'active' => '1'])
            ->assertRedirect(route('beauty.brand.index'));
        $brand = Brand::query()->firstOrFail();
        $this->assertSame('glow-salon', $brand->booking_slug, 'the address is kept in small letters, trimmed');
        $this->assertTrue((bool) $brand->active);

        $this->post(route('beauty.brand.store'), ['name_en' => 'Glow two', 'booking_slug' => 'glow-salon', 'active' => '1'])
            ->assertSessionHasErrors('booking_slug');

        // the brand screen's own words once took the one-word "Brand" label's key: the branch list and form gave 500 (demo, 19 Dec 2026)
        $this->assertIsString(__('beauty::master.brand'));
        $branch = Branch::query()->findOrFail(CompanyContext::branchId());
        $this->get(route('beauty.branch.index'))->assertOk();
        $this->get(route('beauty.branch.edit', $branch->public_id))->assertOk()->assertSee('Glow');

        $this->get(route('beauty.brand.index'))->assertOk()->assertSee('Glow')->assertSee('/book/glow-salon')
            ->assertSee(route('beauty.brand.active', $brand->public_id), false);
        $this->get(route('beauty.brand.edit', $brand->public_id))->assertOk()->assertSee('glow-salon');
        $this->put(route('beauty.brand.update', $brand->public_id), ['name_en' => 'Glow Studio', 'booking_slug' => 'glow-salon', 'active' => '1'])
            ->assertRedirect(route('beauty.brand.index'));
        $this->assertSame('Glow Studio', $brand->fresh()->name_en);

        $this->post(route('beauty.brand.active', $brand->public_id))->assertRedirect();
        $this->assertFalse((bool) $brand->fresh()->active);
        $this->get('/book/glow-salon')->assertNotFound();
    }

    public function test_the_menu_has_brands_and_book_now_and_another_companys_brand_is_closed(): void
    {
        $this->get(route('beauty.brand.index'))->assertOk()
            ->assertSee(route('beauty.brand.index'), false)->assertSee(route('beauty.book_now'), false);

        $other = Company::query()->where('code', '!=', 'TDEPOT')->orderBy('id')->firstOrFail();
        $theirs = CompanyContext::forCompany((int) $other->id, fn () => Brand::query()->create(['name_en' => 'Theirs', 'booking_slug' => 'theirs-brand', 'active' => true]));

        $this->get(route('beauty.brand.edit', $theirs->public_id))->assertNotFound();
        $this->post(route('beauty.brand.active', $theirs->public_id))->assertNotFound();
        $this->assertTrue((bool) $theirs->fresh()->active);
    }
}
