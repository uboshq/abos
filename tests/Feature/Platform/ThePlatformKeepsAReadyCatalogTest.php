<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Catalog\CatalogBrand;
use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogColour;
use App\Core\Platform\Catalog\CatalogDesk;
use App\Core\Platform\Catalog\CatalogModel;
use App\Core\Platform\Catalog\CatalogVersion;
use App\Core\Platform\Catalog\StartingGadgetList;
use App\Core\Platform\Catalog\StartingGadgetMore;
use App\Core\Platform\Catalog\StartingProductTypes;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ রেডিমেড ক্যাটালগ, প্ল্যাটফর্মের দিক — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ৫ ওকে; শুরুর তালিকা মালিককে পাঠানো)।
 *
 * দাবি:
 * - শুরুর তালিকা একবারই বসে (২৫ ক্যাটাগরি, ৫৫ ব্র্যান্ড, প্রতিটা মডেলে একটা খালি সংস্করণ); আবার চালালে কিছু বাড়ে না; `--publish` ছাড়া খসড়া।
 * - সংস্করণ এক ঘরে: "6/128 | 21999 | কালো, নীল=#3b6fd8"; বাংলা অঙ্ক আর কমা চলে; ভুল দর/রঙের কোড বাংলায় থামে।
 * - ⛔ সম্পাদনায় আগের সংস্করণের সারি থাকে (দোকানের জোড়া ভাঙে না), বাদ পড়াটা মোছে; ব্র্যান্ড নাম ছোট-বড় হাতে একটাই।
 * - দেখা সবার, রাখা/প্রকাশ মালিক-সাপোর্টের; শুধু-দেখা কর্মী ৪০৩; প্ল্যাটফর্ম বন্ধ ইনস্টলে ৪০৪। প্রতিটা বদল খাতায়।
 */
final class ThePlatformKeepsAReadyCatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['abos.platform.enabled' => true]);
        $this->owner = $this->platformUser(PlatformRole::ADMIN);
    }

    public function test_the_starting_list_lands_once_as_drafts(): void
    {
        $this->artisan('platform:catalog-seed')->assertSuccessful();

        // ⓘ the seed lands the starting list, the gadget list filled out (StartingGadgetMore, 18 Dec 2026) and the product-type heads
        //   over them (StartingProductTypes::PARENTS, a head only where one of its kinds landed) - each name once (km1, 20 Dec)
        $categories = [];
        foreach ([...StartingGadgetList::CATEGORIES, ...StartingGadgetMore::CATEGORIES] as [$en]) {
            $categories[$en] = true;
        }
        foreach (StartingProductTypes::PARENTS as [$head, , , $children]) {
            foreach (StartingGadgetMore::CATEGORIES as [$more, , $under]) {
                $under === $head && $children[] = $more;
            }
            if (array_intersect($children, array_keys($categories)) !== []) {
                $categories[$head] = true;
            }
        }
        $this->assertSame(count($categories), CatalogCategory::query()->count());
        $this->assertSame(count(array_unique(array_map('strtolower', [...StartingGadgetList::BRANDS, ...StartingGadgetMore::BRANDS]))), CatalogBrand::query()->count());
        // ⭐ শুরুর তালিকা + ভেরিয়েন্টের তালিকা (এক্সচেঞ্জের পুরনো মডেলসহ) — একই ব্র্যান্ড-মডেল একবারই ([[StartingVariants]])
        $keys = [];
        foreach ([...StartingGadgetList::MODELS, ...StartingGadgetMore::MODELS] as [$brand, , $name]) {
            $keys[strtolower($brand.'|'.$name)] = true;
        }
        foreach (\App\Core\Platform\Catalog\StartingVariants::rows() as $row) {
            $keys[strtolower($row['brand'].'|'.$row['model'])] = true;
        }
        $this->assertSame(count($keys), CatalogModel::query()->where('status', CatalogModel::DRAFT)->count());
        $this->assertSame(0, CatalogModel::query()->whereDoesntHave('versions')->count(), 'প্রতিটা মডেলে অন্তত একটা সংস্করণ');
        $this->assertTrue((bool) CatalogModel::query()->where('name', 'Galaxy A15')->value('track_serial'), 'ফোনে IMEI ধরা');
        $a15 = CatalogModel::query()->where('name', 'Galaxy A15')->firstOrFail();
        $this->assertSame(['4GB/128GB', '6GB/128GB', '8GB/256GB'], $a15->versions()->orderBy('sort')->pluck('label')->all(), 'RAM/স্টোরেজ ভেরিয়েন্ট, খালি সংস্করণ সরে গেছে');
        $this->assertSame(['128GB', '256GB', '512GB'], CatalogModel::query()->where('name', 'iPhone 15')->firstOrFail()->versions()->orderBy('sort')->pluck('label')->all());
        $this->assertTrue(CatalogModel::query()->where('name', 'Galaxy A12')->exists(), 'এক্সচেঞ্জের পুরনো মডেলও আছে');
        $versions = CatalogVersion::query()->count();

        $this->artisan('platform:catalog-seed --publish')->assertSuccessful();
        $this->assertSame(count($keys), CatalogModel::query()->count(), '⛔ আবার চালালে মডেল দ্বিগুণ হলো');
        $this->assertSame($versions, CatalogVersion::query()->count(), '⛔ আবার চালালে ভেরিয়েন্ট দ্বিগুণ হলো');
        $this->assertSame(0, CatalogModel::query()->where('status', CatalogModel::PUBLISHED)->count(), 'আগের খসড়া নিজে থেকে প্রকাশ হয় না');
    }

    public function test_versions_are_written_in_one_box_and_edits_keep_the_rows_shops_point_at(): void
    {
        $desk = app(CatalogDesk::class);
        $phones = CatalogCategory::query()->create(['name_en' => 'Smartphone', 'name_bn' => 'স্মার্টফোন']);

        $model = $desk->save(null, ['brand' => 'Samsung', 'category_id' => $phones->id, 'name' => 'Galaxy A15', 'track_serial' => true,
            'versions' => "6/128 | ২১,৯৯৯ | কালো, নীল=#3b6fd8, হালকা নীল\n8/256 | 25999 | কালো"], $this->owner);

        $this->assertSame(['6/128', '8/256'], $model->versions->pluck('label')->all());
        $this->assertSame('21999.00', (string) $model->versions[0]->mrp);
        $this->assertSame(['কালো', 'নীল', 'হালকা নীল'], $model->versions[0]->colours->pluck('label')->all());
        $this->assertSame('#3b6fd8', $model->versions[0]->colours[1]->swatch);
        $this->assertSame(CatalogModel::DRAFT, $model->status);
        $this->assertSame("6/128 | 21999.00 | কালো, নীল=#3b6fd8, হালকা নীল\n8/256 | 25999.00 | কালো", $desk->versionsText($model));

        $kept = $model->versions[0]->id;
        $model = $desk->save($model, ['brand' => 'samsung', 'category_id' => $phones->id, 'name' => 'Galaxy A15', 'track_serial' => true,
            'versions' => '6/128 | 20999 | কালো'], $this->owner);

        $this->assertSame(1, CatalogBrand::query()->count(), '"samsung" আর "Samsung" একই ব্র্যান্ড');
        $this->assertSame([$kept], $model->versions->pluck('id')->all(), '⛔ আগের সংস্করণের সারি বদলে গেল — দোকানের জোড়া ভাঙত');
        $this->assertSame('20999.00', (string) $model->versions[0]->mrp);
        $this->assertSame(1, CatalogColour::query()->count(), 'বাদ পড়া রং আর সংস্করণ মোছে');

        $cover = $desk->save(null, ['brand' => CatalogModel::NO_BRAND, 'category_id' => $phones->id, 'name' => 'Silicone Back Cover',
            'versions' => 'Galaxy A15 | 350 | কালো, নীল'], $this->owner);
        $this->assertSame('Silicone Back Cover', $cover->fullName(), 'নন-ব্র্যান্ড মালের নামে "Generic" বসে না');
        $this->assertSame('Samsung Galaxy A15', $model->fullName());

        foreach (['6/128 | দাম | কালো' => 'বাজারদর', '6/128 | 100 | নীল=blue' => 'রঙের কোড', "6/128 | 1\n6/128 | 2" => 'দুইবার'] as $bad => $word) {
            try {
                $desk->parseVersions($bad);
                $this->fail("⛔ ভুল সংস্করণ ঢুকে গেল: {$bad}");
            } catch (ValidationException $e) {
                $this->assertStringContainsString($word, $e->errors()['versions'][0]);
            }
        }
    }

    public function test_staff_keep_and_publish_viewers_only_look_and_every_change_is_written_down(): void
    {
        $phones = CatalogCategory::query()->create(['name_en' => 'Smartphone', 'name_bn' => 'স্মার্টফোন']);

        $this->actingAs($this->owner)->post(route('platform.catalog.store'), [
            'brand' => 'Redmi', 'category_id' => $phones->id, 'name' => 'Redmi Note 13', 'track_serial' => '1', 'versions' => '8/128 | 22999 | কালো, সবুজ',
        ])->assertRedirect();
        $model = CatalogModel::query()->where('name', 'Redmi Note 13')->firstOrFail();

        $this->actingAs($this->owner)->get(route('platform.catalog.index'))->assertOk()->assertSee('Redmi Note 13')->assertSee(__('platform.catalog_draft'));
        $this->actingAs($this->owner)->get(route('platform.catalog.edit', $model))->assertOk()->assertSee('8/128 | 22999.00 | কালো, সবুজ', false);

        $viewer = $this->platformUser(PlatformRole::VIEWER);
        $this->actingAs($viewer)->get(route('platform.catalog.index'))->assertOk();
        $this->actingAs($viewer)->post(route('platform.catalog.publish', $model))->assertForbidden();
        $this->actingAs($viewer)->put(route('platform.catalog.update', $model), ['brand' => 'Redmi', 'category_id' => $phones->id, 'name' => 'X'])->assertForbidden();

        $this->actingAs($this->owner)->post(route('platform.catalog.publish', $model))->assertRedirect();
        $this->assertSame(CatalogModel::PUBLISHED, $model->fresh()->status);
        $this->assertNotNull($model->fresh()->published_at);
        $this->assertSame(['model.new', 'model.publish'], PlatformEvent::query()->where('action', 'catalog')->orderBy('id')->pluck('field')->all());

        config(['abos.platform.enabled' => false]);
        $this->actingAs($this->owner)->get(route('platform.catalog.index'))->assertNotFound();
    }

    private function platformUser(string $role): User
    {
        $vendor = Company::query()->where('platform_status', 'vendor')->first();
        if ($vendor === null) {
            $vendor = app(CompanyProvisioner::class)->create(['code' => 'MGO', 'name_en' => 'Managio'],
                ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
            $vendor->forceFill(['platform_status' => 'vendor'])->save();
        }

        $user = User::factory()->create(['is_active' => true]);
        // ⓘ প্রথমজন কোম্পানির মালিক (grantAccess); পরেরজন কেবল সদস্য — মালিক একজনই থাকেন ([[Ownership]])
        if ($vendor->users()->exists()) {
            $user->companies()->attach($vendor->id, ['is_active' => true]);
        } else {
            app(CompanyProvisioner::class)->grantAccess($vendor, $user);
        }
        $user->forceFill(['current_company_id' => $vendor->id, 'platform_role' => $role])->save();

        return $user;
    }
}
