<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\CompanyContext;
use App\Core\Support\Ui;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ হোম ড্যাশবোর্ডে ABOS, Liquid Glass আর Material-এ কোনো মডিউলের তালিকা খোলা থাকে না — কেবল রেল।
 *
 * মালিক, ৮ ডিসেম্বর ২০২৬: হোম চাপলে ড্যাশবোর্ড আসে, "কিন্তু এদিক দিয়ে হিসাব মডিউলের মেনু বারটা ওপেন হয়, এটা তো ওপেন হওয়ার কথা না …
 * এটা একটা কনফিউশনের মতো অবস্থা"।
 *
 * ⓘ কারণ ছিল সাইডবারের শেষ ভরসা (সেপ্টেম্বর ২০২৬): কোনো মডিউল সক্রিয় না হলে প্রথম কাজের মডিউলের তালিকা খোলা। বাকি রূপে নিয়মটা
 *   থাকে — এই পরীক্ষা সেটাও দেখে, যাতে সারাইটা অন্য রূপে ছড়িয়ে না পড়ে।
 */
final class HomeOpensNoModuleListInTheAbosLooksTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_three_looks_are_the_ones_named(): void
    {
        foreach (['navy', 'glass', 'material'] as $look) {
            $this->assertTrue(Ui::homeOpensNoModule($look), "⛔ {$look}: হোমে মডিউলের তালিকা খোলে।");
        }

        foreach (['rose', 'blue', 'redwood'] as $look) {
            $this->assertFalse(Ui::homeOpensNoModule($look), "⛔ {$look}: মালিক এই রূপের কথা বলেননি।");
        }
    }

    public function test_home_in_the_three_looks_draws_only_the_rail(): void
    {
        foreach (['navy', 'glass', 'material'] as $look) {
            $html = $this->pageAs($look, route('dashboard'));

            $this->assertStringNotContainsString('data-site-map', $html, "⛔ {$look}: হোমে মডিউলের তালিকার প্যানেল আঁকা হলো।");
            $this->assertStringNotContainsString('data-active-module=', $html, "⛔ {$look}: হোমে কোনো মডিউল খোলা ধরা হলো।");
            $this->assertStringContainsString('data-home-bare', $html, "⛔ {$look}: হোমে সাইডবার রেলের মাপে নামেনি।");
            $this->assertStringContainsString('data-rail-module=', $html, "⛔ {$look}: রেলটাই হারিয়ে গেছে — মডিউলে যাওয়ার পথ নেই।");
        }
    }

    public function test_a_module_page_still_opens_its_own_list(): void
    {
        $html = $this->pageAs('glass', route('accounts.voucher.index', 'journal'));

        $this->assertStringContainsString('data-active-module="accounts"', $html, '⛔ মডিউলের পাতায় তার তালিকা আর খোলে না।');
        $this->assertStringNotContainsString('data-home-bare', $html);
    }

    public function test_the_other_looks_keep_their_old_home(): void
    {
        $html = $this->pageAs('blue', route('dashboard'));

        $this->assertStringContainsString('data-site-map', $html, '⛔ blue: হোমের তালিকা-প্যানেল চলে গেছে — মালিক এই রূপের কথা বলেননি।');
        $this->assertStringNotContainsString('data-home-bare', $html);
    }

    private function pageAs(string $look, string $url): string
    {
        $this->owner->forceFill(['ui' => $look, 'locale' => 'bn'])->save();
        $this->app['auth']->forgetGuards();

        return (string) $this->actingAs($this->owner->fresh())->get($url)->assertOk()->getContent();
    }
}
