<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ একই অনুরোধে লেখা সেটিং পড়লে লেখা মানটাই আসে (abos-6a, ২২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ আগে set() কেবল জমা থেকে মুছত; কোম্পানির সব সেটিং আগেই একবার পড়া থাকলে (primed) পরের get() ডাটাবেস না দেখে ডিফল্ট দিত —
 *   কমার্স বন্ধ করা হলো, অথচ একই অনুরোধে "চালু" পড়া হলো। reset() অবশ্য ডিফল্টেই ফেরে।
 */
final class ASettingReadsBackWhatWasJustSetTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_value_set_after_the_company_was_read_is_what_the_next_read_gives(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $settings = app(SettingsService::class);
        $default = $settings->get('restaurant.table_alert_minutes');
        $settings->get('sales.walkin_customer_id', null); // ⓘ কোম্পানিটা এখন primed

        $settings->set('restaurant.table_alert_minutes', 45);
        $this->assertSame(45, (int) $settings->get('restaurant.table_alert_minutes'), '⛔ লেখার পরে পড়া ডিফল্ট দিল');

        $settings->reset('restaurant.table_alert_minutes');
        $this->assertSame((int) $default, (int) $settings->get('restaurant.table_alert_minutes'), '⛔ ফেরানোর পরে ডিফল্ট এল না');
    }

    public function test_a_company_setting_is_refused_without_a_company(): void
    {
        $this->seed(DemoSeeder::class);
        CompanyContext::clear();

        $this->expectException(\LogicException::class);
        app(SettingsService::class)->set('restaurant.table_alert_minutes', 45);
    }
}
