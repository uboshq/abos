<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Models\PartFit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৪১: কোন যন্ত্রাংশ কোন মডেলে লাগে।
 *
 * ⓘ যা ধরে: যোগ (অচেনা কোড আর একই জোড়া দুবার ফেরত); মডেল মিললে আগে, ব্র্যান্ডের-সব পরে, অন্য মডেল নয়; বড়-ছোট হাতের অক্ষর মানে না; সরানো।
 */
final class APartKnowsWhichModelsItFitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('service.enabled', true); // ⓘ sv23: মডিউল নিজে থেকে বন্ধ — পর্দা ৪০৪ দিত
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_a_fit_is_added_and_found_for_the_device(): void
    {
        [$screen, $battery, $other] = Product::query()->whereNotNull('code')->take(3)->get()->all();
        $this->get(route('service.fit.index'))->assertOk()->assertSee('data-fit-add', false);

        $this->post(route('service.fit.store'), ['part_code' => $screen->code, 'brand' => 'Samsung', 'model' => 'A52'])->assertSessionHasNoErrors();
        $this->post(route('service.fit.store'), ['part_code' => $battery->code, 'brand' => 'samsung'])->assertSessionHasNoErrors();
        $this->post(route('service.fit.store'), ['part_code' => $other->code, 'brand' => 'Samsung', 'model' => 'S21'])->assertSessionHasNoErrors();
        $this->post(route('service.fit.store'), ['part_code' => $screen->code, 'brand' => 'SAMSUNG', 'model' => 'a52'])->assertSessionHasErrors('part_code');
        $this->post(route('service.fit.store'), ['part_code' => 'NO-SUCH-141', 'brand' => 'Samsung'])->assertSessionHasErrors('part_code');

        $found = PartFit::forDevice('Samsung', 'a52')->pluck('id')->all();
        $this->assertSame([(int) $screen->id, (int) $battery->id], array_map('intval', $found), 'model first, then brand-wide; not S21');
        $this->assertTrue(PartFit::forDevice('Nokia', 'A52')->isEmpty());

        // ⛔ যন্ত্রাংশের নামে খুঁজলে ৫০০ আসত — পণ্যের `name` নামে কলামই নেই (৩১ ডিসেম্বর ২০২৬)
        $this->get(route('service.fit.index', ['q' => $screen->name_en]))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('product_id')->map(intval(...))->contains((int) $screen->id));

        $fit = PartFit::query()->where('model', 'S21')->sole();
        $this->delete(route('service.fit.destroy', ['fit' => $fit->id]))->assertRedirect();
        $this->assertSame(2, PartFit::query()->count());
    }
}
