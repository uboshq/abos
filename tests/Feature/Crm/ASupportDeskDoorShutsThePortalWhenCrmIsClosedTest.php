<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Crm\Http\Middleware\OpensTheSupportDeskForItsCustomer;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — CRM খ-৩: গ্রাহক-পোর্টালের অভিযোগ-ডেস্কের দরজার প্রমাণ ([[OpensTheSupportDeskForItsCustomer]]).
 *
 * ⓘ যা ধরে: লগইন ছাড়া ৮টা পথের কোনোটাই খোলে না; পোর্টালের গ্রাহক থাকলে খোলে; CRM বন্ধ বা গ্রাহকের শাখা বন্ধ হলে
 *   ৮টা পথের প্রতিটায় assertStatus(404), আর কিছু জমে না। অন্যের অভিযোগে ৪০৪ — ACustomerWritesAComplaintFromThePortalTest।
 */
final class ASupportDeskDoorShutsThePortalWhenCrmIsClosedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->me = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail();
        $this->me->forceFill(['portal_enabled' => true, 'is_active' => true, 'branch_id' => $this->me->branch_id ?? $this->company->defaultBranch()?->id])->saveQuietly();
        $this->me->refresh();
    }

    public function test_without_a_portal_customer_no_desk_page_opens(): void
    {
        foreach ($this->paths() as [$method, $url]) {
            $this->assertNotSame(200, $this->call($method, $url)->getStatusCode(), $url);
        }
    }

    public function test_the_desk_opens_for_its_customer_and_shuts_when_crm_is_closed(): void
    {
        $this->actingAs($this->me, 'portal');
        $this->get(route('crm.portal.index'))->assertOk();
        $this->get(route('crm.portal.help'))->assertOk();

        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', false));
        $this->assertDoorShut(OpensTheSupportDeskForItsCustomer::class);
    }

    public function test_the_desk_shuts_when_the_customers_branch_is_closed(): void
    {
        $this->actingAs($this->me, 'portal');
        Branch::query()->withoutGlobalScopes()->whereKey($this->me->branch_id)->update(['is_active' => false]);

        $this->assertDoorShut(OpensTheSupportDeskForItsCustomer::class);
    }

    private function assertDoorShut(string $door): void
    {
        $before = \App\Modules\Crm\Models\Ticket::query()->withoutGlobalScopes()->count();
        foreach ($this->paths() as [$method, $url]) {
            $this->call($method, $url, ['subject' => 'X', 'description' => 'Y', 'body' => 'Z', 'helpful' => 1])->assertStatus(404);
        }
        $this->assertSame($before, \App\Modules\Crm\Models\Ticket::query()->withoutGlobalScopes()->count(), $door);
    }

    /** @return list<array{0: string, 1: string}> */
    private function paths(): array
    {
        $id = '00000000-0000-4000-8000-000000000000';

        return [['GET', '/portal/support'], ['GET', '/portal/support/new'], ['GET', '/portal/support/help'], ['GET', '/portal/support/help/1'],
            ['POST', '/portal/support/help/1/vote'], ['POST', '/portal/support'], ['GET', '/portal/support/'.$id], ['POST', '/portal/support/'.$id]];
    }
}
