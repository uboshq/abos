<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Managio-র বাঁয়ের মেনু — পারচেজ, সাপ্লায়ার, পণ্য ও দাম চাপলে ভিতরের মেনু নিচে খোলে; ড্যাশবোর্ড, POS, কাস্টমার, রিপোর্ট,
 * সেটিং সরাসরি সারি (মালিক, ১২ ডিসেম্বর ২০২৬, ক্রয় কাউন্টারের নমুনা "ওকে")। ক্রয়ের তালিকা খুললেও বাঁয়ে রিটেইলের মেনুই,
 * পারচেজ খোলা। ⛔ ABOS/আদির POS মেনুতে ভাগ নেই — আগের মতো।
 */
class InManagioPurchaseOpensItsInnerMenuTest extends TestCase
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

    private function menuOf(string $edition, string $url): DOMXPath
    {
        config(['abos.edition' => $edition]);
        // ⓘ মডিউলের মেনু বুটে পড়া — ব্র্যান্ড বদলের পরে নতুন করে পড়ি
        $this->app->instance(ModuleRegistry::class, new ModuleRegistry(app_path('Modules')));
        $this->owner->forceFill(['ui' => 'navy'])->save();

        $html = (string) $this->actingAs($this->owner->fresh())->get($url)->assertOk()->getContent();
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** @return array<string, string> ভাগ => aria-expanded */
    private function heads(DOMXPath $xpath): array
    {
        $out = [];
        foreach ($xpath->query('//nav[@data-menu-fold-nav="pos"]//button[@data-panel-section]') as $head) {
            $out[$head->getAttribute('data-panel-section')] = $head->getAttribute('aria-expanded');
        }

        return $out;
    }

    /*
     * ⓘ ১৬ ডিসেম্বর ২০২৬ (মালিক): রিটেইলের মেনু আন্তর্জাতিক ভাগে (বিক্রি, দোকানের মজুদ, লয়্যালটি, দাম, অমনিচ্যানেল,
     *   কর, নিয়ন্ত্রণ, কর্মী …); ক্রয়, সরবরাহকারী, গ্রাহক, পণ্য নিজের নিজের মেনুতে চলে গেছে। একা সারি এখনো সরাসরি।
     */
    public function test_only_purchase_suppliers_and_products_fold_and_the_rest_are_plain_rows(): void
    {
        $xpath = $this->menuOf('managio', route('pos.dashboard'));
        $heads = $this->heads($xpath);

        foreach (['selling', 'loyalty', 'pricing', 'control'] as $section) {
            $this->assertSame('false', $heads[$section] ?? null, "রিটেইলের ভাগ {$section} ভাঁজ হয় না");
        }
        // ⓘ 'buying' আবার রিটেইলে — দোকানের কেনার কাউন্টার (IMEI/সিরিয়াল), মালিক ১৮ ডিসেম্বর ২০২৬ (2e3d0b868); ক্রয়ের বাকি পর্দা নিজের মেনুতে
        $this->assertArrayHasKey('buying', $heads, 'দোকানের কেনার কাউন্টার রিটেইলের মেনুতে নেই');
        foreach (['suppliers', 'customers', 'products'] as $gone) {
            $this->assertArrayNotHasKey($gone, $heads, "{$gone} ১৬ ডিসেম্বর থেকে নিজের মেনুতে — রিটেইলে ফিরে এসেছে");
        }

        // ⓘ একা সারি কোনো ভাঁজের ভিতরে নয়
        foreach (['pos.dashboard'] as $route) {
            $href = route($route);
            $rows = $xpath->query('//nav[@data-menu-fold-nav="pos"]//a[@href="'.$href.'"]');
            $this->assertSame(1, $rows->length, "একা সারি নেই: {$route}");
            $this->assertSame(0, $xpath->query('ancestor::*[@data-menu-fold-items]', $rows->item(0))->length, "একা সারি ভাঁজে: {$route}");
        }

        // ⭐ ৩০ ডিসেম্বর ২০২৬ (মালিক): মডিউলের সব রিপোর্ট একটাই "রিপোর্ট" ভাঁজে — রিটেইলের রিপোর্টের পাতাও সেখানে, আর একবারই
        $reports = $xpath->query('//nav[@data-menu-fold-nav="pos"]//a[@href="'.route('pos.reports').'"]');
        $this->assertSame(1, $reports->length, 'রিটেইলের রিপোর্টের পাতা মেনুতে ঠিক একবার নেই');
        $this->assertSame(1, $xpath->query('ancestor::*[@data-menu-fold-items="all-reports"]', $reports->item(0))->length, 'রিটেইলের রিপোর্টের পাতা "রিপোর্ট" ভাঁজে নেই');

        // ⓘ ভিতরের সারি নিজের ভাগের ভাঁজে
        foreach (['pos.receipts' => 'sec-selling', 'pos.gift_cards' => 'sec-selling', 'pos.tax_free' => 'sec-compliance'] as $route => $fold) {
            $rows = $xpath->query('//*[@data-menu-fold-items="'.$fold.'"]//a[@href="'.route($route).'"]');
            $this->assertSame(1, $rows->length, "{$route} ভাঁজ {$fold}-এ নেই");
        }
    }

    public function test_the_purchase_list_keeps_the_retail_menu_with_purchase_open(): void
    {
        // ⓘ ১৬ ডিসেম্বর থেকে ক্রয়ের তালিকা ক্রয়ের নিজের মেনুতে — রিটেইলের মেনু সেখানে নেই
        $xpath = $this->menuOf('managio', route('purchase.bill.index'));

        $this->assertSame([], $this->heads($xpath));
    }

    public function test_abos_keeps_the_pos_menu_without_sections(): void
    {
        // ⓘ ১৬ ডিসেম্বর থেকে ABOS/আদির POS মেনুও একই আন্তর্জাতিক ভাগে (এক সফটওয়্যার, ব্র্যান্ড কেবল চেহারা)
        $heads = $this->heads($this->menuOf('abos', route('pos.dashboard')));

        foreach (['selling', 'loyalty', 'pricing', 'control'] as $section) {
            $this->assertArrayHasKey($section, $heads, "ABOS-এর POS মেনুতে {$section} ভাগ নেই");
        }
    }
}
