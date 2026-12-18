<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\ConsentRegister;
use App\Modules\Crm\Services\CrmCustomerConsent;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ অন্য মডিউল (কমার্সের কার্ট-রিমাইন্ডার) CRM-এর সম্মতির খাতা পড়ে ([[CrmCustomerConsent]] → Core [[CustomerConsent]])।
 *
 * ⓘ যা ধরে: Core-এর দরজায় CRM-এর বাস্তবায়ন বসে; কথা নেই → null; "না" → false (অতিথির পথেও, কেউ লগইন না থাকলে);
 *   "সব পথে না" SMS-কেও থামায়; "হ্যাঁ" → true; অচেনা পথ আর না-থাকা গ্রাহক → null; CRM বন্ধ → null।
 */
final class OtherModulesHearCrmsNoTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_core_door_answers_with_crms_own_book(): void
    {
        $door = app(CustomerConsent::class);
        $this->assertInstanceOf(CrmCustomerConsent::class, $door);

        [$quiet, $no, $all, $yes] = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->take(4)->get()->all();
        $register = app(ConsentRegister::class);
        $register->record(ConsentChannel::SMS, ConsentState::OPT_OUT, ConsentSource::BY_HAND, $no);
        $register->record(ConsentChannel::ALL, ConsentState::OPT_OUT, ConsentSource::BY_HAND, $all);
        $register->record(ConsentChannel::EMAIL, ConsentState::OPT_IN, ConsentSource::BY_HAND, $yes);

        auth()->logout();
        $this->assertNull($door->allows($quiet->id, 'sms'));
        $this->assertFalse($door->allows($no->id, 'sms'), 'a guest-side sender did not hear the customer\'s no');
        $this->assertFalse($door->allows($all->id, 'sms'), '"no on every road" did not stop SMS');
        $this->assertTrue($door->allows($yes->id, 'email'));
        $this->assertNull($door->allows($yes->id, 'pigeon'));
        $this->assertNull($door->allows(999999999, 'sms'));

        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', false));
        $this->assertNull($door->allows($no->id, 'sms'), 'a switched-off CRM still answered');
    }
}
