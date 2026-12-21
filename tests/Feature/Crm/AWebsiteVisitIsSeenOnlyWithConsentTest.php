<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\SiteView;
use App\Modules\Crm\Models\SiteVisitor;
use App\Modules\Crm\Services\LiveChat;
use App\Modules\Crm\Services\SiteTracker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৮ — ওয়েবসাইটের পাতা-দেখা ([[SiteTracker]])।
 *
 * ⛔ যা ধরে: সম্মতি ছাড়া কিছুই রাখা হয় না; চালু না করলে কিছু না; অন্য সাইট থেকে এলে কিছু না; কেবল path (query বাদ);
 *   "ভুলে যাও" বললে সব মোছে; উত্তর সবসময় ২০৪; কর্মীর পাতায় দর্শক দেখা যায়।
 */
final class AWebsiteVisitIsSeenOnlyWithConsentTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://shop.example.com';

    private ChatWidget $widget;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->widget = ChatWidget::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'branch_id' => $company->defaultBranch()->id,
            'name' => 'Shop site', 'token' => Str::random(40), 'origins' => self::SITE, 'is_active' => true, 'track_on' => true]);
        $this->key = Str::random(48);
        CompanyContext::clear();
    }

    /** @param array<string, mixed> $body */
    private function beat(array $body, string $origin = self::SITE, string $tail = ''): TestResponse
    {
        return $this->call('POST', route('api.crm.track.beat', $this->widget->token).$tail, [], [], [],
            ['HTTP_ORIGIN' => $origin, 'CONTENT_TYPE' => 'text/plain'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function test_nothing_is_kept_without_consent_or_from_another_site(): void
    {
        $this->beat(['key' => $this->key, 'path' => '/shoes'])->assertNoContent();
        $this->beat(['key' => $this->key, 'consent' => false, 'path' => '/shoes'])->assertNoContent();
        $this->beat(['key' => $this->key, 'consent' => true, 'path' => '/shoes'], 'https://evil.example.org')->assertNoContent();

        $this->assertSame(0, SiteVisitor::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, SiteView::query()->withoutGlobalScopes()->count());
    }

    public function test_with_consent_only_the_path_is_kept_and_forget_wipes_it(): void
    {
        $this->beat(['key' => $this->key, 'consent' => true, 'path' => '/shoes/42?email=a@b.com#top', 'title' => 'Shoes', 'referrer' => 'https://www.google.com/search?q=x'])
            ->assertNoContent();

        $visitor = SiteVisitor::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame(hash('sha256', $this->key), $visitor->key_hash);
        $this->assertSame((int) $this->widget->branch_id, (int) $visitor->branch_id);
        $view = SiteView::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame('/shoes/42', $view->path);
        $this->assertSame('https://www.google.com', $view->referrer);

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        CompanyContext::set((int) $this->widget->company_id, (int) $this->widget->branch_id); // ⓘ অতিথির ডাকের পরে পারমিশনের টিম আবার বসে
        Permission::findOrCreate('crm.visits.view', 'web');
        $owner->givePermissionTo('crm.visits.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($owner->fresh())->get(route('crm.visits.show', $visitor->id))->assertOk()->assertSee('/shoes/42')->assertDontSee('email=');
        auth()->logout();

        $this->call('POST', route('api.crm.track.forget', $this->widget->token), [], [], [],
            ['HTTP_ORIGIN' => self::SITE, 'CONTENT_TYPE' => 'text/plain'], json_encode(['key' => $this->key]))->assertNoContent();
        $this->assertSame(0, SiteVisitor::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, SiteView::query()->withoutGlobalScopes()->count());
    }

    public function test_tracking_switched_off_keeps_nothing(): void
    {
        ChatWidget::query()->withoutGlobalScopes()->whereKey($this->widget->id)->update(['track_on' => false]);

        $this->beat(['key' => $this->key, 'consent' => true, 'path' => '/shoes'])->assertNoContent();
        $this->assertSame(0, SiteView::query()->withoutGlobalScopes()->count());
    }

    /** ⛔ ব্যক্তিগত তথ্য অডিটে যায় না — "ভুলে যাও"-র পরে কোথাও ছায়া নেই (CO, ২১ ডিসেম্বর ২০২৬) */
    public function test_a_visit_leaves_no_audit_shadow(): void
    {
        $this->beat(['key' => $this->key, 'consent' => true, 'path' => '/my-account', 'title' => 'Rahim account'])->assertNoContent();
        $this->assertSame(0, DB::table('audit_trails')->whereIn('auditable_type', [SiteView::class, SiteVisitor::class])->count());
    }

    /** ⓘ রাতের মোছা পুরো শেষ হয়, আর দেখা-ছাড়া দর্শকের সারিও (সম্মতির লেখাসহ) যায় */
    public function test_the_night_purge_takes_old_views_and_their_visitors(): void
    {
        $this->beat(['key' => $this->key, 'consent' => true, 'path' => '/a'])->assertNoContent();
        $this->beat(['key' => $this->key, 'consent' => true, 'path' => '/b'])->assertNoContent();
        $this->assertSame(2, SiteView::query()->withoutGlobalScopes()->count());

        $gone = app(SiteTracker::class)->expire((int) $this->widget->company_id, CarbonImmutable::now()->addDays(SiteTracker::KEEP_DAYS + 1));

        $this->assertSame(2, $gone);
        $this->assertSame(0, SiteView::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, SiteVisitor::query()->withoutGlobalScopes()->count());
    }

    /** ⛔ চ্যাটের ঠিকানায় দর্শকের কাঁচা চাবি নয়, কেবল ছাপ — আর পাতা-দেখা সেই ছাপেই কথোপকথনে জোড়ে */
    public function test_a_chat_address_keeps_only_a_print_of_the_key(): void
    {
        $this->postJson(route('api.crm.chat.send', $this->widget->token), ['v' => $this->key, 'body' => 'Hello'], ['Origin' => self::SITE])->assertOk();
        $address = (string) DB::table('crm_conversations')->where('channel', 'chat')->value('address');
        $this->assertSame(LiveChat::addressOf((int) $this->widget->id, $this->key), $address);
        $this->assertStringNotContainsString($this->key, $address);

        $this->beat(['key' => $this->key, 'consent' => true, 'path' => '/after-chat'])->assertNoContent();
        $this->assertNotNull(SiteVisitor::query()->withoutGlobalScopes()->value('conversation_id'));
    }
}
