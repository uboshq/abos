<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\DeskMember;
use App\Modules\Crm\Models\DeskSetting;
use App\Modules\Crm\Models\SlaPolicy;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketRoute;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Services\TicketRouting;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ দক্ষতা ধরে টিকিট বণ্টন আর ডেস্কের নিয়মের পাতা (CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬)।
 *
 * - টিকিটের ধরন কারো দক্ষতায় থাকলে আগে তাঁদের মধ্যেই, কম ভারের জন — বড়-ছোট হাতের অক্ষর এক।
 * - দক্ষ সবার হাত ভরা: অপেক্ষার মিনিট পর্যন্ত অপেক্ষা (একবারই লেখা), তারপর যার জায়গা আছে।
 * - ধরন কারো দক্ষতায় নেই বা ধরন খালি: আগের মতো সবার মধ্যে।
 * - ডেস্কে কেউ না থাকলে রাউটার কিছুই লেখে না।
 * - পাতা: crm.desk.manage ছাড়া ৪০৩; সদস্য যোগে দক্ষতা ছাঁটা-ছোট হাতে, অপেক্ষার টিকিট সাথে সাথে যায়।
 */
final class TheRightHandsGetTheTicketTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private CarbonImmutable $t0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        if ($this->customer->branch_id === null) {
            $this->customer->forceFill(['branch_id' => $this->company->defaultBranch()?->id])->saveQuietly();
        }
        $this->t0 = CarbonImmutable::parse('2026-12-18 10:00:00');
        $this->at('+0 minutes');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $shift): void
    {
        $now = $this->t0->modify($shift);
        CarbonImmutable::setTestNow($now);
        \Illuminate\Support\Carbon::setTestNow($now);
    }

    private function open(?string $category = null): Ticket
    {
        return app(TicketDesk::class)->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'Desk-T', 'category' => $category]);
    }

    /** @param  list<string>  $skills */
    private function member(array $skills = [], int $capacity = 5): User
    {
        $user = $this->person(['crm.ticket.view']);
        DeskMember::query()->create(['company_id' => $this->company->id, 'user_id' => $user->id, 'capacity' => $capacity, 'skills' => $skills ?: null]);

        return $user;
    }

    /** @param  list<string>  $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_a_kind_someone_is_skilled_in_goes_to_them_even_when_someone_else_is_freer(): void
    {
        $free = $this->member();
        $this->open(); // free gets one, so the skilled person is not simply "first"
        $billing = $this->member(['billing']);
        $this->open(); // goes to billing (fewer open)
        $this->open(); // free and billing both have one; either

        $ticket = $this->open('  BILLING ');
        $this->assertSame($billing->id, (int) $ticket->assignee_user_id);
        $this->assertSame('has the skill: billing', TicketRoute::query()->where('ticket_id', $ticket->id)->value('reason'));
        $this->assertNotSame($free->id, (int) $ticket->assignee_user_id);
    }

    public function test_when_every_skilled_hand_is_full_it_waits_the_set_minutes_once_then_goes_to_whoever_has_room(): void
    {
        DeskSetting::query()->create(['company_id' => $this->company->id, 'warn_percent' => 75, 'skill_wait_minutes' => 20]);
        $billing = $this->member(['billing'], 1);
        $other = $this->member(['delivery']);
        $this->assertSame($billing->id, (int) $this->open('billing')->assignee_user_id);

        $second = $this->open('billing');
        $this->assertNull($second->assignee_user_id);
        $this->at('+10 minutes');
        $this->assertSame(0, app(TicketRouting::class)->route($this->company->id));
        $this->assertSame(1, TicketRoute::query()->where('ticket_id', $second->id)->where('kind', 'waiting')->count());
        $this->assertSame('everyone with the skill billing is full', TicketRoute::query()->where('ticket_id', $second->id)->value('reason'));

        $this->at('+21 minutes');
        $this->assertSame(1, app(TicketRouting::class)->route($this->company->id));
        $this->assertSame($other->id, (int) $second->fresh()->assignee_user_id);
    }

    public function test_a_kind_nobody_is_skilled_in_or_no_kind_goes_to_anyone_as_before(): void
    {
        $a = $this->member(['billing'], 1);
        $b = $this->member(['delivery'], 1);
        $first = $this->open('warranty');
        $second = $this->open();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], [(int) $first->assignee_user_id, (int) $second->assignee_user_id]);
        $this->assertSame('fewest open tickets', TicketRoute::query()->where('ticket_id', $first->id)->value('reason'));
    }

    public function test_with_nobody_on_the_desk_the_router_writes_nothing(): void
    {
        $this->open('billing');
        $this->assertSame(0, app(TicketRouting::class)->route($this->company->id));
        $this->assertSame(0, TicketRoute::query()->count());
    }

    public function test_the_setup_page_needs_its_key_and_adding_a_skilled_member_hands_out_the_waiting_ticket(): void
    {
        $waiting = $this->open('Billing');
        $this->assertNull($waiting->assignee_user_id);

        $this->actingAs($this->person(['crm.ticket.view']));
        $this->get(route('crm.desk.setup'))->assertForbidden();

        $boss = $this->person(['crm.ticket.view', 'crm.desk.manage']);
        $this->actingAs($boss);
        $this->get(route('crm.desk.setup'))->assertOk()->assertSee('billing');

        $this->post(route('crm.desk.member'), ['user_id' => $boss->id, 'capacity' => 3, 'skills' => 'Billing, delivery ,billing', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['billing', 'delivery'], DeskMember::query()->where('user_id', $boss->id)->value('skills'));
        $this->assertSame($boss->id, (int) $waiting->fresh()->assignee_user_id);

        $this->post(route('crm.desk.settings'), ['warn_percent' => 50, 'skill_wait_minutes' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DeskSetting::query()->where('company_id', $this->company->id)->value('skill_wait_minutes'));

        $hours = ['first' => ['low' => 24, 'normal' => 8, 'high' => 2, 'urgent' => 1], 'resolve' => ['low' => 168, 'normal' => 72, 'high' => 12, 'urgent' => 8]];
        $this->post(route('crm.desk.hours'), $hours)->assertSessionHasNoErrors();
        $this->assertSame(12, (int) SlaPolicy::query()->where('company_id', $this->company->id)->where('priority', 'high')->value('resolve_hours'));

        $hours['first']['low'] = 200;
        $this->post(route('crm.desk.hours'), $hours)->assertSessionHasErrors('first');

        $stranger = User::factory()->create(['is_active' => true]);
        $this->post(route('crm.desk.member'), ['user_id' => $stranger->id, 'capacity' => 3])->assertSessionHasErrors('user_id');
    }
}
