<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\ConsentRecorder;
use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Services\CrmConsentRecorder;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ কমার্স D6 — দোকানে ক্রেতার "হ্যাঁ/না" CRM-এর সম্মতির খাতায় ([[CrmConsentRecorder]]; Core-এর দরজা [[ConsentRecorder]]).
 *
 * - CRM চালু: দরজা CRM-এর; হ্যাঁ → opt_in, না → opt_out, উৎস form, প্রমাণ দোকানের লেখা, গ্রাহকের শাখায়; পড়ার দরজাও একই কথা বলে।
 * - অচেনা পথ বা অচেনা গ্রাহক — কিছুই লেখা হয় না; অতিথির পথেও (লগইন ছাড়া) লেখে।
 * - CRM বন্ধ: canRecord() মিথ্যা, আর কিছুই লেখা হয় না।
 */
final class TheShopWritesTheBuyersWordInCrmsBookTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_yes_and_no_land_in_the_book_of_the_buyers_branch(): void
    {
        $door = app(ConsentRecorder::class);
        $this->assertInstanceOf(CrmConsentRecorder::class, $door);
        $this->assertTrue($door->canRecord());

        $this->homeTheDemoCustomers($this->company->id, (int) $this->company->defaultBranch()?->id);
        $buyer = Customer::acrossDealers()->where('company_id', $this->company->id)->whereNotNull('branch_id')->orderBy('id')->firstOrFail();
        auth()->logout();

        $door->record((int) $buyer->id, 'sms', true, 'web checkout SHOP1');
        $door->record((int) $buyer->id, 'email', false, 'web account SHOP1');
        $door->record((int) $buyer->id, 'pigeon', true, 'web checkout SHOP1');
        $door->record(99999999, 'sms', true, 'web checkout SHOP1');

        $rows = ContactConsent::query()->withoutGlobalScopes()->where('customer_id', $buyer->id)->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $value = fn ($v) => $v instanceof \BackedEnum ? $v->value : $v;
        $this->assertSame(['sms', 'opt_in', 'form', 'web checkout SHOP1'], [$value($rows[0]->channel), $value($rows[0]->state), $value($rows[0]->source), $rows[0]->proof]);
        $this->assertSame(['email', 'opt_out'], [$value($rows[1]->channel), $value($rows[1]->state)]);
        $this->assertSame((int) $buyer->branch_id, (int) $rows[0]->branch_id);
        $this->assertNull($rows[0]->recorded_by);

        $this->assertTrue(app(CustomerConsent::class)->allows((int) $buyer->id, 'sms'));
        $this->assertFalse(app(CustomerConsent::class)->allows((int) $buyer->id, 'email'));
    }

    /** ⛔ কোম্পানি-জোড়া ক্রেতা (শাখা নেই) — আগে "A consent belongs to one branch" ছুড়ে চেকআউট ভাঙত (rt21v2); এখন মূল শাখার খাতায় */
    public function test_a_company_wide_buyers_word_lands_in_the_main_branch_book(): void
    {
        $buyer = Customer::acrossDealers()->where('company_id', $this->company->id)->whereNull('branch_id')->orderBy('id')->firstOrFail();
        CompanyContext::set($this->company->id);
        auth()->logout();

        app(ConsentRecorder::class)->record((int) $buyer->id, 'sms', false, 'web checkout SHOP1');

        $row = ContactConsent::query()->withoutGlobalScopes()->where('customer_id', $buyer->id)->sole();
        $this->assertSame((int) $this->company->defaultBranch()?->id, (int) $row->branch_id);
        $this->assertFalse(app(CustomerConsent::class)->allows((int) $buyer->id, 'sms'), 'the no is heard by the customer id');
    }

    public function test_a_switched_off_crm_writes_nothing(): void
    {
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', false));
        $door = app(ConsentRecorder::class);
        $this->assertFalse($door->canRecord());

        $buyer = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail();
        $door->record((int) $buyer->id, 'sms', true, 'web checkout SHOP1');
        $this->assertSame(0, ContactConsent::query()->withoutGlobalScopes()->where('customer_id', $buyer->id)->count());
    }
}
