<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্ল্যাটফর্মে স্থগিত বা বন্ধ কোম্পানির গ্রাহক পোর্টাল বন্ধ (CO, ১৯ ডিসেম্বর ২০২৬) — [[PortalController::login()]] আর
 *   [[EnsurePortalStillOpen]] দুই জায়গাতেই [[RefuseSwitchedOffScreens::companyIsOpen()]]।
 *
 * ⓘ যা ধরে: চালু কোম্পানির ডিলার ঢোকেন; স্থগিত হলে ঠিক পাসওয়ার্ডেও ঢোকেন না; খোলা সেশনও পরের পাতাতেই বেরিয়ে যায়;
 *   আবার চালু হলে আবার ঢোকেন।
 */
final class ASuspendedCompanysPortalIsClosedTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'shop-pass-2026';

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();

        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $customer = Customer::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->company->defaultBranch()?->id, 'code' => 'SUSP-1',
            'name_en' => 'Portal SUSP-1', 'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $customer->forceFill(['portal_enabled' => true, 'portal_password' => self::PASSWORD])->save();
        CompanyContext::clear();
    }

    public function test_an_open_company_lets_its_dealer_in(): void
    {
        $this->post(route('sales.portal.login.attempt'), ['code' => 'SUSP-1', 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertAuthenticated('portal');
    }

    public function test_a_suspended_company_keeps_the_right_password_out(): void
    {
        $this->move('suspended', false);

        $this->post(route('sales.portal.login.attempt'), ['code' => 'SUSP-1', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['code' => __('sales::portal.closed')]);
        $this->assertGuest('portal');
    }

    public function test_an_open_session_is_ended_on_the_next_page_and_comes_back_when_reopened(): void
    {
        $this->post(route('sales.portal.login.attempt'), ['code' => 'SUSP-1', 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->get(route('sales.portal.home'))->assertOk();

        $this->move('closed', false);
        $this->get(route('sales.portal.home'))->assertRedirect(route('sales.portal.login'));
        $this->assertGuest('portal');

        $this->move('active', true);
        $this->post(route('sales.portal.login.attempt'), ['code' => 'SUSP-1', 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertAuthenticated('portal');
    }

    private function move(string $status, bool $active): void
    {
        $this->company->forceFill(['platform_status' => $status, 'is_active' => $active])->save();
    }
}
