<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ মেনুর সারিতে ঐচ্ছিক `needs_module` ([[MenuSwitches::itemIsOn()]]; CO, ১৯ ডিসেম্বর ২০২৬): সারির রুট নিজের মডিউলের, কিন্তু
 *   তথ্য অন্য মডিউলের (বিউটির "রোস্টার বনাম হাজিরা" → HR) — ঐ মডিউল বন্ধ হলে সারিটা মেনু থেকে সরে; না দিলে আগের মতোই;
 *   অচেনা কোড মানে মডিউলটা নেই; ফাঁকা কোড সংজ্ঞাতেই আটকায়।
 */
final class AMenuRowThatNeedsAnotherModuleHidesWhenItIsOffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        // ⓘ HR চালু — অনুমানের ওপর নয় (CO, ১৯ ডিসেম্বর)
        app(\App\Core\Services\SettingsService::class)->set(app(\App\Core\Services\MenuSwitches::class)->forModule('hr'), true);
    }

    /** @return array{0: ModuleDefinition, 1: string, 2: array<string, mixed>} বিক্রয়ের প্রথম (ড্যাশবোর্ড নয়) দলের প্রথম সারি */
    private function salesRow(): array
    {
        $sales = app(ModuleRegistry::class)->get('sales');
        $this->assertNotNull($sales);
        foreach ($sales->menu as $group => $items) {
            if ($group !== 'dashboard' && isset($items[0]['route'])) {
                return [$sales, (string) $group, $items[0]];
            }
        }
        $this->fail('বিক্রয়ের মেনুতে সারি নেই।');
    }

    public function test_the_row_follows_the_needed_module_and_nothing_changes_without_the_key(): void
    {
        [$sales, $group, $row] = $this->salesRow();
        $settings = app(SettingsService::class);
        $switches = app(MenuSwitches::class);
        $this->assertTrue($switches->itemIsOn($settings, $sales, $group, $row), 'বিক্রয়ের সারি শুরুতেই বন্ধ — পরীক্ষা অর্থহীন।');
        $this->assertTrue($switches->itemIsOn($settings, $sales, $group, $row + ['needs_module' => 'hr']), '⛔ HR চালু, তবু সারি লুকাল।');
        $this->assertFalse($switches->itemIsOn($settings, $sales, $group, $row + ['needs_module' => 'no_such_module']), '⛔ নেই এমন মডিউলের সারি দেখাল।');

        $settings->set($switches->forModule('hr'), false);
        $this->assertFalse($switches->itemIsOn($settings, $sales, $group, $row + ['needs_module' => 'hr']), '⛔ HR বন্ধ, তবু সারি দেখাল।');
        $this->assertTrue($switches->itemIsOn($settings, $sales, $group, $row), '⛔ needs_module ছাড়া সারির আচরণ বদলে গেল।');
    }

    public function test_the_beauty_attendance_row_names_hr(): void
    {
        $beauty = app(ModuleRegistry::class)->get('beauty');
        $this->assertNotNull($beauty);
        $rows = collect($beauty->menu)->flatten(1)->keyBy('route');
        $this->assertSame('hr', $rows['beauty.rota.attendance']['needs_module'] ?? null);
        $this->assertSame('inventory', $rows['beauty.backbar.restock']['needs_module'] ?? null);
    }

    public function test_an_empty_code_is_refused_when_the_module_is_read(): void
    {
        $sales = app(ModuleRegistry::class)->get('sales');
        $raw = require $sales->path;
        $group = collect(array_keys($raw['menu']))->first(fn ($name) => $name !== 'dashboard');
        $raw['menu'][$group][0]['needs_module'] = ' ';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/needs_module/');
        ModuleDefinition::fromArray($raw, $sales->path, $sales->namespace);
    }
}
