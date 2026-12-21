<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ "আমার দিন" আর কলের খাতা ([[ActivityController]]; CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬)।
 *
 * - পাতায় আজকের আর পড়ে থাকা, সামনের ৭ দিন, আজ শেষ — কেবল নিজের; ফোন থাকলে tel: লিংক।
 * - "হয়ে গেছে" টিক দিয়ে কল লিখলে সাথে সাথে শেষ, ফলসহ; শেষ বা বাতিল আবার শেষ হয় না।
 * - অন্যের লিডে কাজ লেখা যায় না; অন্যের কাজ শেষ করা যায় না (৪০৪); manage চাবিতে দলের দিন দেখা যায়।
 * - লিডের পাতায় কাজ আর কল, কলের লিংক।
 */
final class MyDayAndTheCallBookTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->seller = $this->person(['sales.lead.view', 'crm.activity.view']);
        $this->actingAs($this->seller);
        $t0 = CarbonImmutable::parse('2026-12-21 09:00:00');
        CarbonImmutable::setTestNow($t0);
        \Illuminate\Support\Carbon::setTestNow($t0);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  list<string>  $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function lead(User $owner, string $name = 'Karim Traders', string $phone = '01711 000-444'): Lead
    {
        return app(LeadService::class)->create(['name' => $name, 'phone' => $phone, 'source' => 'other'], $owner);
    }

    public function test_a_call_written_as_happened_is_done_at_once_and_the_day_shows_the_dial_link(): void
    {
        $lead = $this->lead($this->seller);
        $this->post(route('crm.activity.store'), ['kind' => 'call', 'subject' => 'Price check', 'lead_id' => $lead->id,
            'due_at' => '2026-12-21 08:30', 'happened' => '1', 'outcome' => 'Wants 10 cartons'])->assertSessionHasNoErrors();
        $call = Activity::query()->where('subject', 'Price check')->firstOrFail();
        $this->assertSame(['call', 'out', 'done', 'Wants 10 cartons'], [$call->kind, $call->call_direction, $call->status, $call->outcome]);

        $this->post(route('crm.activity.store'), ['kind' => 'meeting', 'subject' => 'Show samples', 'lead_id' => $lead->id,
            'due_at' => '2026-12-21 15:00', 'duration_minutes' => 45])->assertSessionHasNoErrors();
        $this->post(route('crm.activity.store'), ['kind' => 'todo', 'subject' => 'Send catalogue', 'lead_id' => $lead->id,
            'due_at' => '2026-12-24 10:00'])->assertSessionHasNoErrors();

        $this->get(route('crm.activity.index'))->assertOk()
            ->assertSee('Show samples')->assertSee('Send catalogue')->assertSee('Wants 10 cartons')
            ->assertSee('href="tel:01711000444"', false);

        $meeting = Activity::query()->where('subject', 'Show samples')->firstOrFail();
        $this->post(route('crm.activity.done', $meeting->id), ['outcome' => 'Ordered'])->assertSessionHasNoErrors();
        $this->assertSame('done', $meeting->fresh()->status);
        $this->post(route('crm.activity.done', $meeting->id), ['outcome' => 'Again'])->assertSessionHasErrors('outcome');

        $this->get(route('sales.lead.show', $lead->id))->assertOk()->assertSee('data-lead-steps', false)->assertSee('Send catalogue');
    }

    public function test_nobody_writes_or_finishes_work_on_someone_elses_lead_or_day(): void
    {
        $other = $this->person(['sales.lead.view', 'crm.activity.view']);
        $theirLead = $this->lead($other, 'Other lead', '01811000555');
        $this->post(route('crm.activity.store'), ['kind' => 'call', 'subject' => 'Sneak', 'lead_id' => $theirLead->id, 'due_at' => '2026-12-21 10:00'])
            ->assertSessionHasErrors('lead_id');

        $this->actingAs($other);
        $this->post(route('crm.activity.store'), ['kind' => 'todo', 'subject' => 'Theirs', 'lead_id' => $theirLead->id, 'due_at' => '2026-12-21 10:00'])
            ->assertSessionHasNoErrors();
        $theirs = Activity::query()->where('subject', 'Theirs')->firstOrFail();

        $this->actingAs($this->seller);
        $this->post(route('crm.activity.done', $theirs->id), ['outcome' => 'x'])->assertNotFound();
        $this->get(route('crm.activity.index', ['who' => $other->id]))->assertOk()->assertDontSee('Theirs');
        $this->post(route('crm.activity.store'), ['kind' => 'todo', 'subject' => 'For them', 'lead_id' => $this->lead($this->seller)->id,
            'due_at' => '2026-12-21 10:00', 'owner_user_id' => $other->id])->assertSessionHasErrors('owner_user_id');

        $boss = $this->person(['sales.lead.view', 'crm.activity.view', 'crm.activity.manage']);
        $this->actingAs($boss);
        $this->get(route('crm.activity.index', ['who' => $other->id]))->assertOk()->assertSee('Theirs');

        $this->actingAs($this->person(['sales.lead.view']));
        $this->get(route('crm.activity.index'))->assertForbidden();
    }
    public function test_the_calendar_link_gives_only_ones_own_work_without_phones_and_stops_when_asked(): void
    {
        $lead = $this->lead($this->seller, 'Rahim; Sons, Ltd', '01711000999');
        $this->post(route('crm.activity.store'), ['kind' => 'meeting', 'subject' => 'Visit the shop', 'lead_id' => $lead->id,
            'due_at' => '2026-12-22 10:00', 'duration_minutes' => 60])->assertSessionHasNoErrors();
        $other = $this->person(['sales.lead.view', 'crm.activity.view']);
        $this->actingAs($other);
        $this->post(route('crm.activity.store'), ['kind' => 'todo', 'subject' => 'Not yours', 'lead_id' => $this->lead($other, 'O', '01811000111')->id,
            'due_at' => '2026-12-22 11:00'])->assertSessionHasNoErrors();
        $this->actingAs($this->seller);

        $made = $this->post(route('crm.calendar.make'));
        $url = (string) $made->getSession()->get('feed_url');
        $this->assertStringContainsString('/crm/calendar/', $url);
        auth()->logout();

        $ics = $this->get($url);
        $ics->assertOk();
        $this->assertStringStartsWith('text/calendar', (string) $ics->headers->get('Content-Type'));
        $body = $ics->getContent();
        $this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $body);
        $this->assertStringContainsString('DTSTART:20261222T040000Z', $body, 'ⓘ ঢাকার ১০টা = UTC ৪টা');
        $this->assertStringContainsString('DTEND:20261222T050000Z', $body);
        $this->assertStringContainsString('Rahim\; Sons\, Ltd', $body);
        $this->assertStringNotContainsString('01711000999', $body);
        $this->assertStringNotContainsString('Not yours', $body);

        $this->actingAs($this->seller);
        $this->post(route('crm.calendar.stop'))->assertSessionHasNoErrors();
        auth()->logout();
        $this->get($url)->assertNotFound();
    }

    public function test_a_long_calendar_line_is_folded_without_breaking_a_letter(): void
    {
        $folded = \App\Modules\Crm\Services\CalendarFeeds::fold('SUMMARY:'.str_repeat('আ', 40));
        foreach (explode("\r\n", $folded) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $this->assertSame('SUMMARY:'.str_repeat('আ', 40), str_replace("\r\n ", '', $folded));
    }
}
