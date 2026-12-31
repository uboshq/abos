<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LoginAttempt;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ তারিখের ঘর সত্যিই ছাঁকে — কেবল আঁকা নয় (মালিক, ৩১ ডিসেম্বর ২০২৬: *"ফিল্টারের ক্লিক করার পরে ফিল্টার কি ফিল্টার হবে এই
 *   জিনিসগুলো দাও"*)। ⓘ ভবিষ্যতের পরিসরে কোনো সারি নেই; সব দিনের পরিসরে তালিকা আগের মতোই।
 */
final class ElevenListsAreNarrowedByTheirDateTest extends TestCase
{
    use RefreshDatabase;

    /** রুট => [পাতার তালিকার চাবি, তারিখের দুই চাবি] */
    private const LISTS = [
        'approval.inbox.index' => ['approvals', 'from', 'to'],
        'approval.delegation.index' => ['given', 'from', 'to'],
        'inventory.stock.index' => ['products', 'added_from', 'added_to'],
        'sales.price_list.index' => ['products', 'from', 'to'],
        'sales.used_seller.index' => ['sellers', 'from', 'to'],
        'promotion.loyalty.index' => ['rows', 'from', 'to'],
        'beauty.lapsed.index' => ['rows', 'from', 'to'],
        'beauty.backbar.restock' => ['rows', 'from', 'to'],
        'crm.quality.index' => ['found', 'from', 'to'],
        'executive.links' => ['links', 'from', 'to'],
    ];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $company->forceFill(['business_kinds' => ['full']])->save();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        foreach (['service.enabled', 'beauty.enabled', 'commerce.enabled', 'pos.enabled', 'sales.screen_pos'] as $key) {
            app(SettingsService::class)->set($key, true);
        }
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_a_future_range_leaves_no_row_and_every_day_leaves_them_all(): void
    {
        $all = [];

        foreach (self::LISTS as $route => [$key, $from, $to]) {
            $all[$route] = $this->total($route, $key);
            $this->assertSame(0, $this->total($route, $key, [$from => '2099-01-01', $to => '2099-12-31']), $route.': ভবিষ্যতের পরিসরে সারি রয়ে গেছে।');
            $this->assertSame($all[$route], $this->total($route, $key, [$from => '2000-01-01', $to => '2099-12-31']), $route.': সব দিনের পরিসরে সারি হারাল।');
        }

        // ⓘ সব তালিকাই ফাঁকা হলে উপরের দাবি কিছু মাপত না
        $this->assertGreaterThan(0, $all['inventory.stock.index']);
        $this->assertGreaterThan(0, $all['sales.price_list.index']);
    }

    public function test_the_people_of_login_security_are_narrowed_by_their_last_login(): void
    {
        (new LoginAttempt)->forceFill([
            'company_id' => CompanyContext::id(), 'user_id' => $this->owner->id, 'identifier' => $this->owner->email,
            'succeeded' => true, 'ip_address' => '127.0.0.1', 'created_at' => '2026-03-10 23:30:00',
        ])->save();

        $names = fn (array $q) => collect($this->get(route('system_admin.login-security', $q))->assertOk()->viewData('people')->items())
            ->map(fn (array $r) => $r['user']->id)->all();

        $this->assertSame([$this->owner->id], $names(['from' => '2026-03-10', 'to' => '2026-03-10']));
        $this->assertSame([], $names(['from' => '2026-03-11', 'to' => '2026-03-12']));
        $this->assertContains($this->owner->id, $names([]));
    }

    /** @param array<string, string> $query */
    private function total(string $route, string $key, array $query = []): int
    {
        $rows = $this->get(route($route, $query))->assertOk()->viewData($key);
        $rows = is_array($rows) ? $rows['rows'] : $rows;
        $this->assertInstanceOf(LengthAwarePaginator::class, $rows, $route);

        return $rows->total();
    }
}
