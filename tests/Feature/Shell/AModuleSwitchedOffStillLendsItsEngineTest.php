<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ভিতরের ইঞ্জিন সবসময় চালু, মডিউল একে অপরের উপর নির্ভর নয় (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৩)।
 *
 * ⓘ যা ধরে: কোম্পানি সেলস বন্ধ রাখলে সেলসের নিজের পর্দা (চালানের তালিকা) বন্ধ, কিন্তু রিটেইলের "কাউন্টার খুলুন",
 *   সেলুন কাউন্টার আর রেস্টুরেন্টের টাকা নেওয়ার কাউন্টার — ধার করা সারি — মেনুতে থাকে আর কাউন্টারের দরজা খোলে
 *   ([[MenuSwitches::itemIsOn()]], [[RefuseSwitchedOffScreens::lentByAModuleThatIsOn()]])।
 *   যে মডিউল ধার দিয়েছে সেটাও বন্ধ হলে ধারও বন্ধ।
 */
final class AModuleSwitchedOffStillLendsItsEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        foreach (['pos', 'restaurant', 'beauty'] as $code) {
            $settings->set($code.'.enabled', true);
        }
        $settings->set('sales.screen_pos', true);
        $settings->set('sales.enabled', false);
        $settings->flush();
    }

    public function test_the_borrowed_counter_rows_stay_in_the_menu_with_sales_off(): void
    {
        $registry = app(ModuleRegistry::class);
        $switches = app(MenuSwitches::class);
        $settings = app(SettingsService::class);

        foreach (['pos' => 'pos::menu.open_counter', 'beauty' => 'beauty::menu.salon_counter', 'restaurant' => 'restaurant::menu.cash_counter'] as $code => $label) {
            $module = $registry->get($code);
            $this->assertNotNull($module, $code);
            $found = false;
            foreach ($module->menu as $group => $rows) {
                foreach ($rows as $row) {
                    if (($row['label'] ?? null) === $label) {
                        $found = true;
                        $this->assertTrue($switches->itemIsOn($settings, $module, (string) $group, $row), "⛔ সেলস বন্ধ, তাই {$code}-এর কাউন্টার সারিও নিভে গেল");
                    }
                }
            }
            $this->assertTrue($found, "⛔ {$code}-এর মেনুতে {$label} নেই");
        }
    }

    public function test_the_counter_door_opens_but_sales_own_screens_stay_shut(): void
    {
        $this->assertNotSame(404, $this->get(route('sales.pos.index', ['counter' => 1]))->status(), '⛔ সেলস বন্ধ, তাই রিটেইলের কাউন্টার ৪০৪');
        $this->get(route('sales.invoice.index'))->assertNotFound();
    }

    public function test_with_every_borrower_off_the_counter_shuts_too(): void
    {
        $settings = app(SettingsService::class);
        foreach (['pos', 'restaurant', 'beauty'] as $code) {
            $settings->set($code.'.enabled', false);
        }
        $settings->flush();

        $this->get(route('sales.pos.index', ['counter' => 1]))->assertNotFound();
    }
}
