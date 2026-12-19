<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PaperLanguage;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ছাপার ভাষা — Control Panel → ছাপার নিয়ন্ত্রণে এক সেটিং, আর প্রতিটা নকশা, প্রতিটা মাপ সেই ভাষায় (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ মালিক: "বাংলা বাছলেও ইংরেজি ছাপে, আর উল্টোটাও" — কারণ নকশা নিজের ভাষা বেঁধে রাখত (`__(…, [], 'en')`, `$v->en()`,
 *   `'lang' => 'bn'`)। এখন প্রতিটা বাঁধা জায়গা [[PaperLanguage::pin()]] দিয়ে যায়।
 *
 * দাবি (বানানো তথ্যের নমুনা-কাগজ দিয়ে — নাম-ঠিকানা ইংরেজি, তাই লেখা ধরা যায়):
 *  - ইংরেজি নকশা (mono_light, world_standard, modern_green, acct_classic) × A4 · A5 · থার্মাল, সেটিং বাংলা → লেখা বাংলায়, ইংরেজি লেখা নেই;
 *  - বাংলা নকশা (mono_light_bn, world_standard_bn) × তিন মাপ, সেটিং English → লেখা ইংরেজিতে, বাংলা লেখা নেই;
 *  - সেটিং খালি → আগের মতো (নকশা যেমন); ছাপার মেনুর বাছাই (?lang=) সেটিং না থাকলেও বাঁধা নকশা বদলায়;
 *  - পণ্যের নাম: বাংলায় name_bn, না থাকলে name_en।
 */
final class OneSettingPrintsEveryPaperInOneLanguageTest extends TestCase
{
    use RefreshDatabase;

    /** ⓘ বড় কয়েকটা ইংরেজি লেখা — নমুনার নাম-ঠিকানায় এগুলো নেই */
    private const ENGLISH = ['Grand Total', 'Net Payable Amount', 'Item Name', 'Paid Amount', 'INVOICE DATE', 'Invoice &amp; Account Statement'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function sample(string $design, string $size, array $extra = []): string
    {
        return (string) $this->get(route('sales.invoice_sample', ['design' => $design, 'size' => $size, ...$extra]))->assertOk()->getContent();
    }

    /** @return list<string> এই কাগজের বাংলা লেখার কয়েকটা — অন্তত একটা থাকার কথা */
    private function bengaliWords(): array
    {
        return array_map(fn (string $k) => rtrim((string) __('sales::print.classic.'.$k, [], 'bn'), ':,'), ['grand_total', 'net_payable', 'product', 'paid', 'bill_to', 'total']);
    }

    private function assertBengali(string $html, string $where): void
    {
        $found = array_filter($this->bengaliWords(), fn (string $w) => str_contains($html, $w));
        $this->assertNotSame([], $found, "⛔ {$where}: বাংলা বাছা, অথচ কোনো বাংলা লেখা নেই।");
        foreach (self::ENGLISH as $word) {
            $this->assertStringNotContainsString($word, $html, "⛔ {$where}: বাংলা বাছা, অথচ \"{$word}\" ইংরেজিতে।");
        }
    }

    private function assertEnglish(string $html, string $where): void
    {
        $found = array_filter(self::ENGLISH, fn (string $w) => str_contains($html, $w));
        $this->assertNotSame([], $found, "⛔ {$where}: English বাছা, অথচ কোনো ইংরেজি লেখা নেই।");
        foreach (['grand_total', 'net_payable', 'bill_to'] as $key) {
            $bn = rtrim((string) __('sales::print.classic.'.$key, [], 'bn'), ':,');
            $this->assertStringNotContainsString($bn, $html, "⛔ {$where}: English বাছা, অথচ \"{$bn}\" বাংলায়।");
        }
    }

    public function test_the_company_setting_turns_english_designs_bengali_in_every_size(): void
    {
        app(SettingsService::class)->set(PaperLanguage::SETTING, PaperLanguage::BN);

        foreach (['mono_light', 'world_standard'] as $design) {
            foreach (['a4', 'a5', 'thermal'] as $size) {
                $this->assertBengali($this->sample($design, $size), "{$design} {$size}");
            }
        }
        foreach (['modern_green', 'acct_classic'] as $design) {
            $this->assertBengali($this->sample($design, 'a4'), "{$design} a4");
        }
    }

    public function test_the_company_setting_turns_bengali_designs_english_in_every_size(): void
    {
        app(SettingsService::class)->set(PaperLanguage::SETTING, PaperLanguage::EN);

        foreach (['mono_light_bn', 'world_standard_bn'] as $design) {
            foreach (['a4', 'a5', 'thermal'] as $size) {
                $this->assertEnglish($this->sample($design, $size), "{$design} {$size}");
            }
        }
    }

    public function test_with_the_setting_empty_each_design_keeps_its_own_language(): void
    {
        $this->assertNull(PaperLanguage::company());
        $this->assertEnglish($this->sample('mono_light', 'a4'), 'mono_light a4 (সেটিং খালি)');
        $this->assertBengali($this->sample('mono_light_bn', 'a4'), 'mono_light_bn a4 (সেটিং খালি)');
    }

    public function test_the_print_menu_choice_reaches_a_design_that_pins_its_language(): void
    {
        $this->assertBengali($this->sample('mono_light', 'a4', ['lang' => 'bn']), 'mono_light a4 ?lang=bn');
        $this->assertEnglish($this->sample('mono_light_bn', 'thermal', ['lang' => 'en']), 'mono_light_bn thermal ?lang=en');
    }

    public function test_the_print_control_page_saves_the_language(): void
    {
        $this->get(route('system_admin.print_control'))->assertOk()->assertSee('data-print-language', false);
        $this->put(route('system_admin.print_control.update'), ['paper' => 'invoice', 'size' => 'a4', 'print_language' => 'bn'])->assertSessionHasNoErrors();
        $this->assertSame(PaperLanguage::BN, PaperLanguage::company());
        $this->put(route('system_admin.print_control.update'), ['paper' => 'invoice', 'size' => 'a4', 'print_language' => 'fr'])->assertSessionHasErrors('print_language');
        $this->assertSame(PaperLanguage::BN, PaperLanguage::company());
        $this->put(route('system_admin.print_control.update'), ['paper' => 'invoice', 'size' => 'a4', 'print_language' => ''])->assertSessionHasNoErrors();
        $this->assertNull(PaperLanguage::company());
    }

    public function test_a_bengali_paper_takes_the_bengali_product_name_and_falls_back_to_english(): void
    {
        app(SettingsService::class)->set(PaperLanguage::SETTING, PaperLanguage::BN);
        app()->setLocale('en');
        $product = Product::query()->orderBy('id')->firstOrFail();

        $product->forceFill(['name_bn' => 'পরীক্ষার পণ্য'])->save();
        $this->assertSame('পরীক্ষার পণ্য', $product->fresh()->name(PaperLanguage::for()));

        $product->forceFill(['name_bn' => null])->save();
        $this->assertSame((string) $product->name_en, $product->fresh()->name(PaperLanguage::for()));
    }
}
