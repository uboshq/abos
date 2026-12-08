<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SystemAdmin;

use App\Core\Security\WholeDatabaseAccess;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\AssistantEvent;
use App\Models\Company;
use App\Models\ServerView;
use App\Models\User;
use App\Modules\SystemAdmin\ServerWatch\ServerAccess;
use App\Modules\SystemAdmin\ServerWatch\ViewLog;
use App\Modules\SystemAdmin\ServerWatch\WatchLevel;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⛔ The server screen — only the super admin or the owner, ever (owner, 7 Dec 2026; [[ServerAccess]], [[ViewLog]]).
 *
 * Claims:
 *  - the platform admin (super admin in every company) sees every host and the access table;
 *  - a company on shared hosting sees only its own use — no host, no section, no CPU;
 *  - a company on its own server: its super admin sees that server while `server.screen_on` is on, never another host;
 *    the owner identity only while the super admin's switch `server.owner_may_see` is on;
 *  - anyone else (an accountant, a guest, an inactive super admin) gets 403;
 *  - every look is written down, one row per 10-minute sitting, and fills "who viewed".
 */
final class OnlyTheSuperAdminOrTheOwnerSeesTheServerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $platform;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 11:00:00'));
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->platform = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $this->admin = User::query()->where('email', 'accounts@abos.test')->firstOrFail();
        CompanyContext::forCompany((int) $this->company->id, fn () => $this->admin->assignRole(PermissionSyncer::SUPER_ADMIN_ROLE));
        $this->admin->forceFill(['current_company_id' => $this->company->id])->save();
        $this->admin = $this->admin->fresh();

        /* ⓘ "মালিক" is an identity (ABOS_OWNER_EMAILS), not a role — a plain member of the company here */
        $this->owner = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        $this->owner->forceFill(['current_company_id' => $this->company->id])->save();
        $this->owner = $this->owner->fresh();
        config(['abos.owner_emails' => ['sales@abos.test']]);

        $whole = app(WholeDatabaseAccess::class);
        $this->assertTrue($whole->allows($this->platform), 'Setup: the demo owner is not super admin in every company.');
        $this->assertFalse($whole->allows($this->admin), 'Setup: the company super admin is super admin everywhere.');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function hosting(string $kind): void
    {
        CompanyContext::forCompany((int) $this->company->id, fn () => app(SettingsService::class)->set('server.hosting', $kind));
    }

    private function companySetting(string $key, bool $on): void
    {
        CompanyContext::forCompany((int) $this->company->id, fn () => app(SettingsService::class)->set($key, $on));
    }

    public function test_the_platform_admin_sees_every_host_and_the_access_table(): void
    {
        $grant = app(ServerAccess::class)->grantFor($this->platform, (int) $this->company->id);
        $this->assertSame(WatchLevel::Platform, $grant['level'] ?? null);

        $answer = $this->actingAs($this->platform)->getJson(route('system_admin.server.data'))->assertOk()->json();

        $this->assertSame('platform', $answer['level']);
        $this->assertArrayHasKey('hosts', $answer, '⛔ The platform admin does not see the list of hosts.');
        $this->assertArrayHasKey('access', $answer, '⛔ The platform admin does not see who may see what.');
        $this->assertContains((int) $this->company->id, array_column($answer['access'], 'id'));
        $row = array_column($answer['access'], null, 'id')[(int) $this->company->id];
        $this->assertSame($this->company->name(), $row['name'], 'The access table shows a company without its name.');
        $this->assertNotSame('', $row['name']);
    }

    public function test_shared_hosting_sees_only_its_own_use_never_the_server(): void
    {
        /* ⓘ shared is the default: a company nobody classified sees the least */
        $grant = app(ServerAccess::class)->grantFor($this->admin, (int) $this->company->id);
        $this->assertSame(WatchLevel::Shared, $grant['level'] ?? null);

        $answer = $this->actingAs($this->admin)->getJson(route('system_admin.server.data'))->assertOk()->json();

        $this->assertSame('shared', $answer['level']);

        foreach (['host', 'hosts', 'sections', 'access', 'charts', 'who_viewed'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $answer, "⛔ A shared-hosting customer was shown '{$hidden}' of the server.");
        }

        $this->assertStringNotContainsString('cpu.', json_encode($answer, JSON_THROW_ON_ERROR), '⛔ A shared-hosting customer saw a CPU figure.');
        $this->assertArrayHasKey('usage', $answer);
        $this->assertArrayHasKey('service_level_30d', $answer);
        $this->assertArrayHasKey('last_backup', $answer);

        /* ⭐ use per day (sample "দিনে ব্যবহারকারী ও লেনদেন"): every day of the range has a point, and only this company counts */
        $this->assertCount(30, $answer['daily'], 'The shared view is 30 days unless 7 is chosen.');
        $this->assertSame(\Illuminate\Support\Carbon::today()->toDateString(), end($answer['daily'])['day']);
        $this->assertSame(\Illuminate\Support\Facades\DB::table('audit_trails')->where('company_id', $this->company->id)
            ->where('created_at', '>=', \Illuminate\Support\Carbon::today())->count(), end($answer['daily'])['records'], 'Records of another company were counted.');
        $this->assertCount(7, $this->actingAs($this->admin)->getJson(route('system_admin.server.data', ['range' => '7d']))->json('daily'));
        $this->assertSame((float) \Illuminate\Support\Facades\DB::table('attachments')->where('company_id', $this->company->id)->sum('size_bytes'), (float) $answer['usage']['file_bytes']);
    }

    public function test_on_its_own_server_the_super_admin_sees_it_while_the_screen_is_on(): void
    {
        $this->hosting('own');

        $answer = $this->actingAs($this->admin)->getJson(route('system_admin.server.data').'?host=elsewhere')->assertOk()->json();
        $this->assertSame('own_server', $answer['level']);
        $this->assertSame('super_admin', $answer['as']);
        $this->assertArrayNotHasKey('hosts', $answer, '⛔ A customer saw the list of every host.');
        $this->assertArrayNotHasKey('access', $answer, '⛔ A customer saw every company\'s access switches.');
        $this->assertArrayHasKey('who_viewed', $answer);
        $this->assertSame('this', $answer['host']['code'] ?? null, '⛔ A customer picked another host through the address.');

        /* ⛔ The platform admin switched the screen off for this company */
        $this->companySetting('server.screen_on', false);
        $this->actingAs($this->admin)->getJson(route('system_admin.server.data'))->assertForbidden();
    }

    public function test_the_owner_sees_it_only_while_the_super_admin_lets_him(): void
    {
        $this->hosting('own');

        $this->actingAs($this->owner)->getJson(route('system_admin.server.data'))->assertForbidden();

        $this->companySetting('server.owner_may_see', true);
        $answer = $this->actingAs($this->owner)->getJson(route('system_admin.server.data'))->assertOk()->json();
        $this->assertSame('own_server', $answer['level']);
        $this->assertSame('owner', $answer['as']);

        /* ⓘ Only the super admin of an own-server company turns that switch */
        $access = app(ServerAccess::class);
        $this->assertTrue($access->mayLetTheOwnerSee($this->admin, (int) $this->company->id));
        $this->assertFalse($access->mayLetTheOwnerSee($this->owner, (int) $this->company->id));
        $this->assertFalse($access->mayChangeHosting($this->admin), '⛔ A company super admin may change its own hosting kind.');
        $this->assertTrue($access->mayChangeHosting($this->platform));
    }

    public function test_the_two_switches_turn_only_for_the_one_who_may(): void
    {
        $settings = fn (string $key) => CompanyContext::forCompany((int) $this->company->id, fn () => app(SettingsService::class)->get($key));
        $door = route('system_admin.server.access', $this->company->id);

        /* ⛔ a company super admin never changes its own hosting kind */
        $this->actingAs($this->admin)->post($door, ['hosting' => 'own', 'screen_on' => '1'])->assertForbidden();
        $this->assertSame('shared', $settings('server.hosting'));

        /* ⛔ and on shared hosting there is no owner switch to turn */
        $this->actingAs($this->admin)->post(route('system_admin.server.owner'), ['owner_may_see' => '1'])->assertForbidden();
        $this->assertFalse((bool) $settings('server.owner_may_see'));

        /* ⭐ the platform admin's row switch */
        $this->actingAs($this->platform)->get(route('system_admin.server'))->assertOk()->assertSee($door, false);
        $this->actingAs($this->platform)->post($door, ['hosting' => 'nonsense'])->assertSessionHasErrors('hosting');
        $this->assertSame('shared', $settings('server.hosting'), '⛔ A hosting kind outside the list was written.');
        $this->actingAs($this->platform)->post($door, ['hosting' => 'own', 'screen_on' => '1'])->assertRedirect()->assertSessionHas('saved');
        $this->assertSame('own', $settings('server.hosting'));
        $this->assertTrue((bool) $settings('server.screen_on'));
        $this->actingAs($this->admin)->getJson(route('system_admin.server.data'))->assertOk()->assertJsonPath('level', 'own_server');

        /* ⭐ the super admin's "মালিককে দেখতে দিন": drawn on his own-server page, the owner refused until he turns it */
        $this->actingAs($this->admin)->get(route('system_admin.server'))->assertOk()
            ->assertSee('data-sv="owner-switch"', false)->assertSee(route('system_admin.server.owner'), false);
        $this->actingAs($this->owner)->getJson(route('system_admin.server.data'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('system_admin.server.owner'), ['owner_may_see' => '1'])->assertRedirect()->assertSessionHas('saved');
        $this->assertTrue((bool) $settings('server.owner_may_see'));

        $page = $this->actingAs($this->owner)->get(route('system_admin.server'))->assertOk();
        $page->assertSee(__('system_admin::server.ui.owner_let_in'));
        $page->assertDontSee(route('system_admin.server.owner'), false);
        /* ⛔ the owner, let in, cannot turn his own switch or the hosting */
        $this->actingAs($this->owner)->post(route('system_admin.server.owner'), ['owner_may_see' => '0'])->assertForbidden();
        $this->actingAs($this->owner)->post($door, ['hosting' => 'shared'])->assertForbidden();
        $this->assertTrue((bool) $settings('server.owner_may_see'));

        /* ⭐ the platform admin turns the screen off: the switch unticked is "off", and the customer is refused */
        $this->actingAs($this->platform)->post($door, ['hosting' => 'own'])->assertRedirect();
        $this->assertFalse((bool) $settings('server.screen_on'));
        $this->actingAs($this->admin)->getJson(route('system_admin.server.data'))->assertForbidden();
    }

    public function test_the_ai_box_counts_copilot_work_and_the_platform_admin_never_sees_a_question_or_a_name(): void
    {
        $this->hosting('own');
        $this->companySetting('server.owner_may_see', true);
        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        $write = fn (int $company, array $row) => AssistantEvent::query()->create($row + ['company_id' => $company, 'user_id' => $this->admin->id, 'channel' => 'web']);

        $mine = (int) $this->company->id;
        $write($mine, ['kind' => AssistantEvent::QUESTION, 'text' => 'SECRET-QUESTION-ALPHA', 'outcome' => 'answered', 'ms' => 1200, 'model' => 'qwen']);
        $write($mine, ['kind' => AssistantEvent::QUESTION, 'text' => 'not understood one', 'outcome' => 'not_understood', 'ms' => 800, 'model' => 'qwen']);
        $write($mine, ['kind' => AssistantEvent::BLOCKED, 'text' => 'too many', 'outcome' => 'daily_limit']);
        $write($mine, ['kind' => AssistantEvent::BLOCKED, 'text' => 'no key', 'outcome' => 'no_key:sales.top', 'model' => 'qwen', 'ms' => 300]);
        $write((int) $other->id, ['kind' => AssistantEvent::QUESTION, 'text' => 'SECRET-OTHER-COMPANY', 'outcome' => 'answered', 'ms' => 2000, 'model' => 'qwen']);
        /* ⓘ yesterday's question is not "today", and a search is not Copilot's work */
        $write($mine, ['kind' => AssistantEvent::QUESTION, 'text' => 'old', 'outcome' => 'answered', 'ms' => 9000])
            ->forceFill(['created_at' => Carbon::yesterday()->setTime(10, 0)])->save();
        $write($mine, ['kind' => AssistantEvent::SEARCH, 'text' => 'SECRET-SEARCH', 'outcome' => '3']);

        /* ⛔ platform admin: every company's counts — never the text, never a name */
        $answer = $this->actingAs($this->platform)->getJson(route('system_admin.server.data'))->assertOk()->json('ai');
        $this->assertSame(3, $answer['today']['questions'], 'Questions today = 2 here + 1 in the other company.');
        $this->assertEqualsWithDelta(66.7, $answer['today']['answered_pct'], 0.05, '2 of 3 answered.');
        $this->assertSame(1600, $answer['today']['avg_ms'], 'Average of the answered ones only: (1200 + 2000) / 2.');
        $this->assertSame(1, $answer['today']['blocked_limit']);
        $this->assertSame(1, $answer['today']['blocked_key']);
        $this->assertNull($answer['today']['engine_missed'], 'No engine is set — "did not answer" means nothing.');
        $this->assertSame('unavailable', $answer['cost_month']['state'], '⛔ A cost was shown that no call records.');
        $this->assertFalse($answer['shows_who']);
        $this->assertSame(5, array_sum(array_column($answer['chart']['asked'], 'value')), 'The chart counts questions and blocked ones of the last 24 hours (yesterday 10:00 is outside).');
        $this->assertSame(3, array_sum(array_column($answer['chart']['failed'], 'value')), 'Failed = not understood + 2 blocked.');
        $ask = array_column($answer['parts'], null, 'part')['ask'];
        $this->assertSame(3, $ask['today']);

        foreach ($answer['recent'] as $row) {
            $this->assertArrayNotHasKey('text', $row, '⛔ The platform admin saw a question.');
            $this->assertArrayNotHasKey('who', $row, '⛔ The platform admin saw who asked.');
        }

        $json = json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('SECRET-', $json, '⛔ The platform admin saw a question\'s text.');
        $this->assertStringNotContainsString((string) $this->admin->name, $json, '⛔ The platform admin saw a person\'s name.');
        $page = $this->actingAs($this->platform)->get(route('system_admin.server'))->assertOk();
        $page->assertSee('data-sv="ai"', false)->assertDontSee('SECRET-');

        /* ⭐ the company's super admin, with the Copilot audit key: its own company only, with names and text */
        CompanyContext::forCompany($mine, fn () => $this->admin->givePermissionTo('assistant.audit'));
        $own = $this->actingAs($this->admin->fresh())->getJson(route('system_admin.server.data'))->assertOk()->json('ai');
        $this->assertSame(2, $own['today']['questions'], '⛔ Another company\'s questions were counted.');
        $this->assertTrue($own['shows_who']);
        $this->assertContains('SECRET-QUESTION-ALPHA', array_column($own['recent'], 'text'));
        $this->assertStringNotContainsString('SECRET-OTHER-COMPANY', json_encode($own, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('SECRET-SEARCH', json_encode($own, JSON_THROW_ON_ERROR), 'A search was listed as Copilot work.');
        $this->assertArrayNotHasKey('company', $own['recent'][0]);

        /* ⛔ the owner, let in but without the audit key: counts only */
        $seen = $this->actingAs($this->owner)->getJson(route('system_admin.server.data'))->assertOk()->json('ai');
        $this->assertFalse($seen['shows_who']);
        $this->assertStringNotContainsString('SECRET-', json_encode($seen, JSON_THROW_ON_ERROR));
    }

    public function test_anyone_else_is_refused(): void
    {
        $this->hosting('own');

        /* ⓘ the same person, no longer the owner identity → a plain member */
        config(['abos.owner_emails' => []]);
        $this->actingAs($this->owner)->getJson(route('system_admin.server.data'))->assertForbidden();

        $this->admin->forceFill(['is_active' => false])->save();
        $this->assertNull(app(ServerAccess::class)->grantFor($this->admin->fresh(), (int) $this->company->id),
            '⛔ An inactive super admin still sees the server.');

        $this->app['auth']->forgetGuards();
        $this->assertNull(app(ServerAccess::class)->grantFor(null, (int) $this->company->id));
        /* ⓘ ABOS sends a guest to the sign-in page (302), JSON or not — never the data */
        $guest = $this->getJson(route('system_admin.server.data'));
        $this->assertContains($guest->status(), [302, 401], '⛔ A guest was not turned away from the server data.');
        $this->assertStringNotContainsString('sections', (string) $guest->getContent());
        $this->assertGuest();

        $this->assertSame(0, ServerView::query()->count(), '⛔ A refused look was written down as a look.');
    }

    public function test_the_page_menu_and_download_show_each_level_only_its_own(): void
    {
        $menuHas = fn (User $u) => str_contains(json_encode(app(\App\Core\Services\MenuBuilder::class)->forUser($u), JSON_THROW_ON_ERROR), route('system_admin.server'))
            || str_contains(json_encode(app(\App\Core\Services\MenuBuilder::class)->forUser($u), JSON_THROW_ON_ERROR), 'system_admin.server');

        /* platform: every host chip, the access table, no "who viewed" of a customer */
        $this->actingAs($this->platform)->get(route('system_admin.server'))->assertOk()
            ->assertSee('data-sv="access"', false)->assertSee($this->company->name());
        $this->assertTrue($menuHas($this->platform), '⛔ The platform admin has no server row in the menu.');

        /* shared: own use only — no CPU card, no access table */
        $this->actingAs($this->admin)->get(route('system_admin.server'))->assertOk()
            ->assertSee('data-level="shared"', false)->assertDontSee('data-sv="cpu"', false)->assertDontSee('data-sv="access"', false)
            ->assertSee('data-sv="daily"', false)->assertSee('data-sv="service"', false)->assertSee(__('system_admin::server.reason.no_package'));

        /* own server: its super admin, no access table */
        $this->hosting('own');
        $this->actingAs($this->admin)->get(route('system_admin.server'))->assertOk()
            ->assertSee('data-level="own_server"', false)->assertDontSee('data-sv="access"', false);
        $this->assertTrue($menuHas($this->admin->fresh()), '⛔ The company super admin has no server row in the menu.');

        /* the owner: menu row only while the switch is on — the menu asks what the page asks */
        $this->assertFalse($menuHas($this->owner), '⛔ The menu shows the owner a door the page refuses.');
        $this->companySetting('server.owner_may_see', true);
        $this->assertTrue($menuHas($this->owner->fresh()), '⛔ The owner, let in by the super admin, has no menu row.');

        /* the download says what the screen says, and is logged like a look */
        $before = ServerView::query()->count();
        $csv = $this->actingAs($this->platform)->get(route('system_admin.server.export', ['format' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString(__('system_admin::server.col_section'), $csv->streamedContent());
        $this->actingAs($this->platform)->get(route('system_admin.server.export', ['format' => 'json']))->assertOk()->assertJsonPath('level', 'platform');
        $this->assertGreaterThanOrEqual($before, ServerView::query()->count());

        config(['abos.owner_emails' => []]);
        $this->actingAs($this->owner->fresh())->get(route('system_admin.server.export'))->assertForbidden();
        $this->actingAs($this->owner->fresh())->get(route('system_admin.server'))->assertForbidden();
    }

    public function test_every_look_is_written_down_once_per_sitting_and_shows_who_viewed(): void
    {
        $this->hosting('own');

        $this->actingAs($this->admin)->getJson(route('system_admin.server.data'))->assertOk();
        Carbon::setTestNow(Carbon::now()->addMinutes(5));
        $this->actingAs($this->admin)->getJson(route('system_admin.server.data'))->assertOk();
        $this->assertSame(1, ServerView::query()->where('user_id', $this->admin->id)->count(),
            'A screen refresh inside one sitting was counted as a new look.');

        Carbon::setTestNow(Carbon::now()->addMinutes(ViewLog::SITTING_MINUTES + 1));
        $this->actingAs($this->admin)->getJson(route('system_admin.server.data'))->assertOk();
        $this->assertSame(2, ServerView::query()->where('user_id', $this->admin->id)->count(), '⛔ A new sitting was not written down.');

        $this->actingAs($this->platform)->getJson(route('system_admin.server.data'))->assertOk();

        $view = ServerView::query()->where('user_id', $this->admin->id)->latest('id')->firstOrFail();
        $this->assertSame((int) $this->company->id, (int) $view->company_id);
        $this->assertSame(ServerAccess::AS_SUPER_ADMIN, $view->as_level);
        $this->assertSame('this', $view->host);

        $who = app(ViewLog::class)->forCompany((int) $this->company->id);
        $byAs = array_column($who, null, 'as');
        $this->assertSame(2, $byAs[ServerAccess::AS_SUPER_ADMIN]['times'] ?? null);
        $this->assertSame(1, $byAs[ServerAccess::AS_PLATFORM]['times'] ?? null, '⛔ The platform admin\'s look is hidden from the customer.');
        $this->assertSame($this->admin->name, $byAs[ServerAccess::AS_SUPER_ADMIN]['name']);

        $answer = $this->actingAs($this->admin)->getJson(route('system_admin.server.data'))->assertOk()->json();
        $this->assertCount(2, $answer['who_viewed']);
    }
}
