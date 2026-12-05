<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * কাউন্টারের মজুদের সংখ্যা এক হাইলাইট বাক্সে — মালিক, ৬ অক্টোবর ২০২৬: *"বিক্রয়যোগ্য · ফ্রি · ধরা · হোল্ড · প্রধান
 * মজুদ — এগুলো একটা হাইলাইট বক্সে দিয়ে দাও"*।
 *
 * দাবি: পাঁচটা সংখ্যাই একটা বাক্সের ভিতরে, আর বাক্সটা টোকেনের রঙে (অন্ধকার থিমেও মেলে)।
 */
final class TheCounterStockSitsInAHighlightBoxTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_five_stock_numbers_sit_in_one_highlighted_box(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        // ⭐ ৩ ডিসেম্বর ২০২৬ থেকে সব রূপে v2 কাউন্টার (ক্লাসিক মালিকের আদেশে মোছা) — মজুদের সংখ্যা এক সারির টালিতে (`ds-stockrow`),
        //   নমুনার মতো: বিক্রয়যোগ্য · ফ্রি · শেষ দর · হোল্ড/রিজার্ভ · কোথায় আছে
        $this->actingAs(tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => 'dynamic'])->save()));

        $html = $this->get(route('sales.direct.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div class="ds-stockrow[^"]*"\s+x-show="picked" x-cloak data-stock-box>/', $html, '⛔ মজুদের সংখ্যাগুলোর টালির সারি নেই।');

        $box = substr($html, (int) strpos($html, 'data-stock-box>'), 8000);
        foreach (['available', 'free_available', 'reserved', 'hold'] as $key) {
            $this->assertStringContainsString("picked.{$key})", $box, "⛔ {$key} বাক্সের বাইরে।");
        }
        $this->assertStringContainsString('data-stock="where"', $box, '⛔ মাল কোথায় আছে — টালির সারিতে নেই।');
    }
}
