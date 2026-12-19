<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Engines\Commission\Contracts\CommissionStore;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ বিউটি — কর্মীর ফোন "আমার দিন" (abos-64): মাসের কমিশন আর পুলের টিপ [[CommissionEngine::own()]] থেকে।
 *
 * দাবি:
 * - কর্মী নিজের কমিশন (সেবা + পণ্য + মাস-বন্ধের সারি) আর পুলের টিপ দেখেন; অন্য কর্মীর অঙ্ক পাতায় আসে না।
 * - কর্মী-সারিতে বাঁধা নন এমন লগইন (মালিক) ৪০৩ পান না, কারণ লেখা পান।
 * - "আজকের দিন" ক্যালেন্ডারের ঠিক পরে মেনুতে।
 */
final class AStylistSeesOnlyHerOwnDayTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    private int $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->company = (int) $company->id;
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_the_stylist_sees_her_own_commission_and_tips_and_not_another_ones(): void
    {
        $me = Professional::query()->forceCreate(['company_id' => $this->company, 'user_id' => $this->owner->id, 'display_name' => 'Dipa', 'home_branch_id' => $this->branch]);
        $other = Professional::query()->forceCreate(['company_id' => $this->company, 'display_name' => 'Rumi', 'home_branch_id' => $this->branch]);
        $period = Carbon::today()->format('Y-m');
        $store = app(CommissionStore::class);
        $line = fn (int $pro, string $source, string $ref, string $amount) => $store->addLine([
            'branch_id' => $this->branch, 'professional_id' => $pro, 'source' => $source, 'source_ref' => $ref,
            'base' => '1000', 'amount' => $amount, 'period' => $period,
        ]);
        $line((int) $me->id, 'service', 'INV-1', '350');
        $line((int) $me->id, 'product', 'INV-1', '25.5');
        $line((int) $me->id, 'target', 'target:'.$period, '500');
        $line((int) $me->id, 'tip', 'pool:1', '120');
        $line((int) $other->id, 'service', 'INV-2', '9876');

        $own = app(CommissionEngine::class)->own((int) $me->id, $period);
        $this->assertSame(0, bccomp('875.5', $own['commission'], 4), 'সেবা + পণ্য + লক্ষ্যের বোনাস, টিপ বাদে');
        $this->assertSame(0, bccomp('120', $own['tips'], 4));

        $page = $this->get(route('beauty.my_day'))->assertOk();
        $page->assertSee('data-my-commission-amount>৳'.Money::format('875.5'), false);
        $page->assertSee('data-my-pool-tips>৳'.Money::format('120'), false);
        $page->assertDontSee(Money::format('9876'), false);
    }

    public function test_a_login_without_a_professional_row_gets_a_reason_not_a_403(): void
    {
        $this->get(route('beauty.my_day'))->assertOk()->assertSee('data-not-a-professional', false)->assertDontSee('data-my-commission', false);
    }

    public function test_today_sits_right_after_the_calendar_in_the_menu(): void
    {
        $menu = array_column((array) (require base_path('app/Modules/Beauty/module.php'))['menu']['transactions'], 'route');
        $at = array_search('beauty.calendar', $menu, true);
        $this->assertIsInt($at);
        $this->assertSame('beauty.today', $menu[$at + 1] ?? null);
        $this->assertContains('beauty.my_day', $menu);
    }
}
