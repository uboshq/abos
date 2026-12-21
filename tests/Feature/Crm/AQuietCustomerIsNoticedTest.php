<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\CustomerHealthRow;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\CustomerHealth;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য-স্কোর ([[CustomerHealth]], [[HealthController]])।
 *
 * ⓘ যা ধরে: নিয়মগুলো কারণসহ, ০–১০০-এর ভিতরে, দলের সীমা; রাতের কাজ খোলা অভিযোগের গ্রাহককে গোনে আর দল বদলের দিন লেখে;
 *   তালিকা কম স্কোর আগে, দলের মোটসহ; গ্রাহকের পাতায় এখনকার স্কোর; চাবি ছাড়া ৪০৩।
 */
final class AQuietCustomerIsNoticedTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\TakesKeysAway;
    use HasBranchCustomers;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->homeTheDemoCustomers($this->company->id, (int) $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        Permission::findOrCreate('crm.health.view', 'web');
        $this->owner->givePermissionTo('crm.health.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    public function test_the_rules_give_a_score_with_reasons_and_a_band(): void
    {
        $health = app(CustomerHealth::class);

        $good = $health->score(['s30' => '100', 's60' => '100', 's120' => '100', 's365' => '500', 'last90' => '300', 'prev90' => '200', 'nps' => 10]);
        $this->assertSame(100, $good['score']);
        $this->assertSame('healthy', $good['band']);
        $this->assertSame(['sales_up', 'promoter'], array_column($good['reasons'], 'code'));

        $bad = $health->score(['s30' => '0', 's60' => '0', 's120' => '0', 's365' => '900', 'last90' => '0', 'prev90' => '400',
            'overdue_bills' => 3, 'open_tickets' => 5, 'breached' => 1, 'nps' => 3, 'csat' => 1]);
        $this->assertSame(0, $bad['score']);
        $this->assertSame('at_risk', $bad['band']);
        $this->assertContains(['code' => 'open_tickets', 'points' => -15], $bad['reasons']);

        $this->assertSame('watch', $health->score(['s30' => '0', 's60' => '50', 's120' => '50', 's365' => '50', 'last90' => '50', 'prev90' => '0', 'overdue_bills' => 1, 'breached' => 1])['band']);
    }

    public function test_the_night_counts_a_complaining_customer_and_the_list_and_page_show_it(): void
    {
        $customer = Customer::query()->inViewedBranch()->firstOrFail();
        foreach ([1, 2] as $n) {
            Ticket::query()->create(['company_id' => $this->company->id, 'branch_id' => $customer->branch_id, 'ticket_no' => 'TK-H'.$n,
                'customer_id' => $customer->id, 'subject' => 'Broken '.$n, 'status' => 'open', 'priority' => 'normal', 'channel' => 'phone',
                'resolve_due' => now()->subDay()]);
        }

        $done = app(CustomerHealth::class)->run($this->company->id, CarbonImmutable::now());
        $this->assertGreaterThanOrEqual(1, $done);
        $row = CustomerHealthRow::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertContains('sla_breached', array_column($row->reasons, 'code'));
        $this->assertSame((int) $customer->branch_id, (int) $row->branch_id);
        $this->assertNotNull($row->band_changed_at);

        $this->get(route('crm.health.index'))->assertOk()->assertSee($customer->name())->assertSee(__('crm::health.reasons.sla_breached'));
        $this->get(route('customer.show', $customer->id))->assertOk()->assertSee(__('crm::health.panel_title'));

        // ⓘ মালিক super_admin — চাবি ভূমিকা থেকেও নিতে হয় ([[TakesKeysAway]]); কেবল সরাসরি চাবি সরালে কিছুই যেত না (crmr3)
        $this->takeKeys($this->owner, 'crm.health.view');
        $this->get(route('crm.health.index'))->assertForbidden();
    }
}
