<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\PriceItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৩১: দামের তালিকা ফাইল থেকে (তোলা → দেখা → বসানো) আর একই কলামে নামানো।
 *
 * ⓘ যা ধরে: দেখার সময় কিছু বসে না; একটা ভুল সারি থাকলে কিছুই বসে না; মিলে গেলে বদলায়, না মিললে নতুন;
 *   ভুল কলাম ফেরত; নামানো ফাইলে "=" দিয়ে শুরু লেখা নিরাপদ করা।
 */
final class ThePriceListComesFromAFileTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const HEAD = "device_type,brand,model,name,fault,labour_price,part_code,minutes,warranty_days,commission\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('service.enabled', true); // ⓘ sv23: মডিউল নিজে থেকে বন্ধ — পর্দা ৪০৪ দিত
        $this->owner = User::query()->where('current_company_id', $company->id)->get()->first(fn (User $u) => $u->can('create', PriceItem::class)) ?? $this->markTestSkipped('demo has no price manager');
    }

    private function upload(string $body): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->post(route('service.price.import.preview'), ['file' => UploadedFile::fake()->createWithContent('prices.csv', $body)]);
    }

    public function test_check_then_put_in(): void
    {
        $before = PriceItem::query()->count();
        $this->upload(self::HEAD."phone,ImportBrand,X1,Screen change,,1500,,60,90,\nphone,ImportBrand,X1,Battery change,,800,,30,30,50\n")->assertRedirect(route('service.price.import'));
        $this->assertSame($before, PriceItem::query()->count(), 'checking puts nothing in');
        $this->actingAs($this->owner)->get(route('service.price.import'))->assertOk()->assertSee('data-import-preview', false)->assertSee('Screen change');

        $this->actingAs($this->owner)->post(route('service.price.import.run'))->assertRedirect(route('service.price.index'));
        $this->assertSame($before + 2, PriceItem::query()->count());

        // ⓘ আবার একই কাজ নতুন দামে = বদলায়, নতুন হয় না
        $this->upload(self::HEAD."phone,ImportBrand,X1,Screen change,,1700,,60,90,\n");
        $this->actingAs($this->owner)->post(route('service.price.import.run'));
        $this->assertSame($before + 2, PriceItem::query()->count());
        $this->assertSame(0, bccomp('1700', (string) PriceItem::query()->where('brand', 'ImportBrand')->where('name', 'Screen change')->value('labour_price'), 2));
    }

    public function test_one_bad_row_puts_nothing_in(): void
    {
        $before = PriceItem::query()->count();
        $this->upload(self::HEAD."phone,ImportBrand,X2,Good,,100,,,,\nphone,ImportBrand,X2,Bad part,,100,NO-SUCH-CODE-131,,,\n");
        $this->actingAs($this->owner)->get(route('service.price.import'))->assertSee('data-import-row="bad"', false);
        $this->actingAs($this->owner)->post(route('service.price.import.run'))->assertSessionHasErrors('file');
        $this->assertSame($before, PriceItem::query()->count());
    }

    public function test_commission_is_weighed_against_the_labour_price_as_money(): void
    {
        $before = PriceItem::query()->count();
        // ⓘ একই অঙ্ক-সংখ্যা, বড় কমিশন (200 > 150) = আটকায়
        $this->upload(self::HEAD."phone,ImportBrand,X3,Big cut,,150,,,,200\n");
        $this->actingAs($this->owner)->get(route('service.price.import'))->assertSee('data-import-row="bad"', false);
        $this->actingAs($this->owner)->post(route('service.price.import.run'))->assertSessionHasErrors('file');
        // ⓘ বেশি অঙ্ক-সংখ্যা, বড় কমিশন (50 > 9) = আটকায়
        $this->upload(self::HEAD."phone,ImportBrand,X3,Bigger cut,,9,,,,50\n");
        $this->actingAs($this->owner)->get(route('service.price.import'))->assertSee('data-import-row="bad"', false);
        $this->actingAs($this->owner)->post(route('service.price.import.run'))->assertSessionHasErrors('file');
        $this->assertSame($before, PriceItem::query()->count());
        // ⓘ লম্বা লেখা, ছোট কমিশন (5.5 ≤ 10) = মানা হয়
        $this->upload(self::HEAD."phone,ImportBrand,X3,Small cut,,10,,,,5.5\n");
        $this->actingAs($this->owner)->get(route('service.price.import'))->assertDontSee('data-import-row="bad"', false);
        $this->actingAs($this->owner)->post(route('service.price.import.run'))->assertRedirect(route('service.price.index'));
        $this->assertSame($before + 1, PriceItem::query()->count());
    }

    public function test_wrong_columns_are_refused(): void
    {
        $this->upload("name,price\nX,1\n")->assertSessionHasErrors('file');
    }

    public function test_download_guards_formulas(): void
    {
        PriceItem::query()->create(['device_type' => 'phone', 'brand' => 'B', 'model' => 'M', 'name' => '=HYPERLINK("x")', 'labour_price' => '10', 'is_active' => true]);
        $csv = $this->actingAs($this->owner)->get(route('service.price.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('device_type,brand', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }
}
