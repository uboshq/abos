<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\CommissionPlan;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Professional;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কর্মীর মাসের লক্ষ্য কতটা হলো (মালিকের চূড়ান্ত পরিকল্পনা §13-64; CO ১৯ ডিসেম্বর ২০২৬) — মাস বন্ধের লক্ষ্য-বোনাসের একই মাপ
 *   (মাসের সেবার ভিত্তি বনাম পরিকল্পনার লক্ষ্য): কর্মী নিজের "আমার দিন"-এ দেখেন, ম্যানেজার কমিশনের তালিকায়; লক্ষ্য নেই বা ভাড়ার চেয়ার হলে কিছু নয়।
 */
final class AStylistSeesHowFarSheIsFromTheMonthTargetTest extends TestCase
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

    public function test_the_target_progress_is_the_month_close_measure_and_shows_on_my_day_and_the_list(): void
    {
        $engine = app(CommissionEngine::class);
        $month = CarbonImmutable::now(config('app.timezone'))->format('Y-m');
        $plan = CommissionPlan::query()->create(['name' => 'Target plan', 'active' => true,
            'rules' => ['service' => ['type' => 'percent', 'value' => '10'], 'target' => ['amount' => '10000', 'bonus' => '500']]]);
        $rumi = Professional::query()->create(['display_name' => 'Rumi', 'engagement' => 'staff', 'user_id' => auth()->id()]);
        PayTerm::query()->create(['professional_id' => $rumi->id, 'plan_id' => $plan->id]);
        $line = fn (string $ref, string $base) => CommissionLine::query()->create(['professional_id' => $rumi->id, 'source' => 'service', 'source_ref' => $ref,
            'base' => $base, 'amount' => bcdiv($base, '10', 4), 'period' => $month, 'state' => 'open']);

        $line('t:1', '6000');
        $this->assertSame(['target' => '10000.0000', 'bonus' => '500.0000', 'base' => '6000.0000', 'left' => '4000.0000', 'percent' => '60.0', 'met' => false],
            $engine->target((int) $rumi->id, $month));

        $this->get(route('beauty.my_day'))->assertOk()->assertSee('data-my-target', false)->assertSee('60.0%');
        $this->get(route('beauty.commission.index', ['period' => $month]))->assertOk()->assertSee('data-commission-target', false);

        $line('t:2', '5000');
        $t = $engine->target((int) $rumi->id, $month);
        $this->assertTrue($t['met']);
        $this->assertSame(['110.0', '0.0000'], [$t['percent'], $t['left']]);

        // ⓘ লক্ষ্য নেই, বা ভাড়ার চেয়ার — কিছু দেখানোর নেই
        $plain = Professional::query()->create(['display_name' => 'Mitu', 'engagement' => 'staff']);
        PayTerm::query()->create(['professional_id' => $plain->id, 'plan_id' => CommissionPlan::query()->create(['name' => 'No target', 'active' => true,
            'rules' => ['service' => ['type' => 'percent', 'value' => '10']]])->id]);
        $this->assertNull($engine->target((int) $plain->id, $month));
        $renter = Professional::query()->create(['display_name' => 'Joya', 'engagement' => 'chair_rental']);
        PayTerm::query()->create(['professional_id' => $renter->id, 'plan_id' => $plan->id, 'rent_amount' => '8000']);
        $this->assertNull($engine->target((int) $renter->id, $month));
    }
}
