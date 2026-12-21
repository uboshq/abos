<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\Contract;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * ⛔ এক সফটওয়্যার, এক চুক্তির খাতা (CO, ১৭ ডিসেম্বর ২০২৬): CRM-এর নিজের চুক্তির খাতা সরে Service-এর খাতায় মিশল।
 *  - পুরনো খাতায় সারি থাকলে মাইগ্রেশন থামে, কিছু চুপচাপ মোছে না;
 *  - গ্রাহকের পাতায় চালু চুক্তি দেখায়, Service বন্ধ থাকলে লুকায় — আর পাতা ভাঙে না।
 */
final class OneContractBookTheServiceOneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        $this->customer->forceFill(['branch_id' => $this->company->defaultBranch()?->id])->saveQuietly();
        /* ⓘ Service ডিফল্টে বন্ধ (CO, ১৬ ডিসেম্বর) — খাতাটা Service-এর, তাই চালু; বন্ধের দশা প্রতিটা পরীক্ষা নিজে মাপে (rt21v2) */
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('service.enabled', true));
    }

    public function test_the_second_book_is_gone_and_the_step_stops_when_the_old_book_still_holds_a_contract(): void
    {
        $this->assertFalse(Schema::hasTable('crm_service_contracts'), 'CRM-এর দ্বিতীয় চুক্তির খাতা থেকে গেছে');
        $this->assertTrue(Schema::hasTable('crm_contract_terms'));

        /* ⓘ সাময়িক টেবিল — MySQL-এ লেনদেন ভাঙে না, তাই পরীক্ষার শেষে নিজেই মোছে */
        DB::statement('CREATE TEMPORARY TABLE crm_service_contracts (id BIGINT UNSIGNED PRIMARY KEY)');
        DB::table('crm_service_contracts')->insert(['id' => 1]);
        $step = require base_path('app/Modules/Crm/Database/Migrations/2027_12_17_160000_one_contract_book_the_service_one.php');

        try {
            $step->up();
            $this->fail('পুরনো খাতায় চুক্তি থাকতেও মাইগ্রেশন চলে গেল');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('crm_service_contracts still has contracts', $e->getMessage());
        } finally {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS crm_service_contracts');
        }
    }

    public function test_the_customer_page_shows_the_live_contract_and_hides_it_without_breaking_when_service_is_off(): void
    {
        Contract::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->customer->branch_id, 'document_no' => 'SCN-ONEBOOK-1',
            'kind' => Contract::AMC, 'customer_id' => $this->customer->id, 'title' => 'AMC', 'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addMonths(6)->toDateString(), 'price' => '5000', 'covers' => Contract::LABOUR, 'status' => Contract::ACTIVE,
        ]);

        $this->get(route('customer.show', $this->customer))->assertOk()->assertSee('SCN-ONEBOOK-1');

        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('service.enabled', false));
        $this->get(route('customer.show', $this->customer))->assertOk()->assertDontSee('SCN-ONEBOOK-1');
    }

    public function test_the_crm_terms_page_sets_the_hours_and_allowance_and_is_closed_when_service_is_off(): void
    {
        $c = Contract::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->customer->branch_id, 'document_no' => 'SCN-ONEBOOK-2',
            'kind' => Contract::AMC, 'customer_id' => $this->customer->id, 'title' => 'AMC', 'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addMonths(6)->toDateString(), 'price' => '5000', 'covers' => Contract::LABOUR, 'status' => Contract::ACTIVE,
        ]);
        $this->get(route('customer.show', $this->customer))->assertOk()->assertSee(route('crm.contract.terms', $c->id), false);
        $this->get(route('crm.contract.terms', $c->id))->assertOk()->assertSee('SCN-ONEBOOK-2');

        $this->post(route('crm.contract.terms.update', $c->id), [
            'tickets_limit' => '3', 'hours' => ['urgent' => ['first' => '1', 'resolve' => '6'], 'normal' => ['first' => '', 'resolve' => '']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3, \App\Modules\Crm\Models\ContractTerm::query()->where('contract_id', $c->id)->value('tickets_limit'));
        $this->assertSame(1, \App\Modules\Crm\Models\ContractSla::query()->where('contract_id', $c->id)->count());

        /* ⛔ প্রথম উত্তর সমাধানের পরে হতে পারে না — ফর্মের ভুল, কিছু লেখা হয় না */
        $this->post(route('crm.contract.terms.update', $c->id), ['hours' => ['high' => ['first' => '9', 'resolve' => '2']]])
            ->assertSessionHasErrors('hours');
        $this->assertSame(1, \App\Modules\Crm\Models\ContractSla::query()->where('contract_id', $c->id)->count());

        $this->get(route('crm.contract.terms', 999999))->assertNotFound();
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('service.enabled', false));
        $this->get(route('crm.contract.terms', $c->id))->assertNotFound();
    }
}
