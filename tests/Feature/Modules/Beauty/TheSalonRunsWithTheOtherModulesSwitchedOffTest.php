<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Support\OtherModules;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটি অন্য মডিউল বন্ধ থাকলেও চলে (CO, ১৯ ডিসেম্বর ২০২৬; Managio-তে Commerce বন্ধ, কোনো কোম্পানিতে POS বা HR বন্ধ):
 * - মূল পাতাগুলো (ক্যালেন্ডার, নতুন বুকিং, আজ, গ্রাহক, রিপোর্ট, কর্মী) Commerce, POS আর HR বন্ধেও ২০০;
 * - HR বন্ধ থাকলে কর্মীর ফর্মে HR-এর কর্মচারী বাছার ঘর নেই, চালু হলে ফেরে ([[OtherModules]])।
 */
final class TheSalonRunsWithTheOtherModulesSwitchedOffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);
    }

    public function test_the_main_salon_pages_open_with_commerce_pos_and_hr_switched_off(): void
    {
        $settings = app(SettingsService::class);
        foreach (['commerce', 'pos', 'hr'] as $code) {
            $settings->set($code.'.enabled', false);
            $this->assertFalse(OtherModules::on($code), "{$code} is switched off");
        }
        $this->assertTrue(OtherModules::on('beauty'));

        foreach (['beauty.calendar', 'beauty.booking.create', 'beauty.today', 'beauty.customer.index', 'beauty.report.index', 'beauty.professional.index', 'beauty.professional.create'] as $name) {
            $this->get(route($name))->assertOk();
        }
        foreach (['staff', 'services', 'prepaid'] as $tab) {
            $this->get(route('beauty.report.index', ['tab' => $tab]))->assertOk();
        }

        $this->get(route('beauty.professional.create'))->assertDontSee('name="employee_id"', false);
    }

    public function test_the_hr_employee_picker_comes_back_when_hr_is_on(): void
    {
        app(SettingsService::class)->set('hr.enabled', true);

        $this->assertTrue(OtherModules::on('hr'));
        $this->get(route('beauty.professional.create'))->assertOk()->assertSee('name="employee_id"', false);
    }

    /** ⭐ "সেলুন কাউন্টার" — এক কাউন্টারেরই দরজা, সেলুনের মেনুতে (মালিক, ২২ ডিসেম্বর ২০২৬) */
    public function test_the_salon_menu_carries_the_salon_counter_row_to_the_one_counter(): void
    {
        $counter = route('sales.pos.index', ['counter' => 1]);

        $this->get(route('beauty.calendar'))->assertOk()
            ->assertSee(__('beauty::menu.salon_counter'))
            ->assertSee($counter, false);
    }
}
