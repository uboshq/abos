<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Beauty\Services\Digital\AccentContrast;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty plan (§7ka, WCAG 2.2 AA on the brand's booking pages): a skip link to the main part (2.4.1); the services, the
 * professional and the free times are named groups (1.3.1); the chosen day says so (aria-current); the brand's accent is
 * used only with 3:1 on white (1.4.11); the code field keeps one-time-code so paste and autofill work (3.3.8).
 */
final class TheBookingPagesMeetWcag22AaTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Brand $brand;

    private Service $cut;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $this->brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true, 'accent' => '#ffcc00']);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $this->brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '13:00']);
    }

    public function test_skip_link_named_groups_and_the_chosen_day(): void
    {
        $brandPage = (string) $this->get(route('beauty.public.book', 'glow'))->assertOk()->getContent();
        $this->assertStringContainsString('href="#main"', $brandPage);
        $this->assertStringContainsString('id="main"', $brandPage);

        $branchPage = (string) $this->get(route('beauty.public.book.branch', ['glow', $this->branch->public_id]))->assertOk()->getContent();
        // services, who, and (plan row 32) each person brought along and the together/after choice: every group is named
        $this->assertGreaterThanOrEqual(2, substr_count($branchPage, '<fieldset'));
        $this->assertSame(substr_count($branchPage, '<fieldset'), substr_count($branchPage, '<legend'), 'every group of the branch page has its legend');
        $this->assertStringContainsString(e(__('beauty::booking.services')).'</legend>', $branchPage);
        $this->assertStringContainsString(e(__('beauty::booking.who')).'</legend>', $branchPage);

        $times = (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))
            ->assertOk()->getContent();
        $this->assertStringContainsString(e(__('beauty::booking.free_times')).'</legend>', $times);
        $this->assertSame(1, substr_count($times, 'aria-current="date"'), 'the chosen day, and only it');
    }

    public function test_a_brand_accent_without_3_to_1_on_white_is_not_used(): void
    {
        $this->assertStringNotContainsString('data-brand-accent', (string) $this->get(route('beauty.public.book', 'glow'))->getContent(), '#ffcc00 is 1.5:1');

        $this->brand->forceFill(['accent' => '#db2777'])->save();
        $this->assertStringContainsString('--color-accent: #db2777', (string) $this->get(route('beauty.public.book', 'glow'))->getContent());

        $this->assertFalse(AccentContrast::usable('#ffffff'));
        $this->assertFalse(AccentContrast::usable('red'));
        $this->assertFalse(AccentContrast::usable(null));
        $this->assertTrue(AccentContrast::usable('#949494'), '3.03:1');
        $this->assertFalse(AccentContrast::usable('#959595'), 'just under 3:1');
    }
}
