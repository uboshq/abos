<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Queue\QueueEngine;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Reports\BeautyCenterReports;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ হারানো ওয়াক-ইন (পরিকল্পনা §13 সারি 26; CO 19 ডিসেম্বর 2026) — আগে কারণ কেবল আজকের তালিকায় ছিল, তারিখের পরিসরে রিপোর্ট ছিল না।
 *
 * দাবি: রিপোর্ট সেন্টারে নিবন্ধিত; শাখা আর কারণ ধরে গোনে (ছোট-বড় হাতের অক্ষর আর ফাঁকা জায়গা এক দলে, খালি = "কারণ লেখা নেই");
 *   ভাগ = শাখার সব টোকেনের কত ভাগ; গড় অপেক্ষার মিনিট; পরিসরের বাইরের দিন বাদ; অন্য শাখার মানুষ এই শাখার সারি পান না; পাতা খোলে।
 */
final class LostWalkInsAreCountedByReasonOverAnyDatesTest extends TestCase
{
    use RefreshDatabase;

    private int $home;

    private int $away;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->home = (int) $company->defaultBranch()?->id;
        $this->away = (int) Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->whereKeyNot($this->home)->orderBy('id')->value('id');
        CompanyContext::set($company->id, $this->home);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);
    }

    /** একটা টোকেন, $waited মিনিট পরে চলে গেলেন (null = সেবা নিলেন) */
    private function token(int $branch, string $day, ?string $reason, ?int $waited): void
    {
        $this->travelTo(CarbonImmutable::parse($day.' 12:00:00', config('app.timezone')));
        $id = app(QueueEngine::class)->issue($branch, ['name' => 'Guest']);
        if ($waited !== null) {
            $this->travel($waited)->minutes();
            app(QueueEngine::class)->leave($id, $reason);
        }
        $this->travelBack();
    }

    public function test_lost_walk_ins_group_by_branch_and_reason_with_share_and_wait(): void
    {
        $this->token($this->home, '2028-03-01', 'Wait too long', 30);
        $this->token($this->home, '2028-03-02', '  wait TOO long ', 10);
        $this->token($this->home, '2028-03-02', null, 20);
        $this->token($this->home, '2028-03-02', null, null);
        $this->token($this->home, '2028-03-03', 'Price too high', 5);
        $this->token($this->home, '2028-04-10', 'Wait too long', 15); // ⓘ পরিসরের বাইরে
        $this->token($this->away, '2028-03-02', 'Wait too long', 40);

        $engine = app(ReportEngine::class);
        $this->assertContains(BeautyCenterReports::WALK_INS_LOST, $engine->keys());
        $rows = collect($engine->run(BeautyCenterReports::WALK_INS_LOST, ['from' => '2028-03-01', 'to' => '2028-03-31', 'branch_id' => $this->home])->rows)
            ->map(fn ($r) => (array) $r)->keyBy(fn (array $r) => mb_strtolower(trim((string) $r['reason'])));

        $this->assertSame('wait too long', $rows->keys()->first(), 'most first');
        $this->assertEqualsCanonicalizing(['wait too long', mb_strtolower(__('beauty::rc.no_reason')), 'price too high'], $rows->keys()->all());
        $this->assertSame(2, (int) $rows['wait too long']['left_count'], 'ছোট-বড় হাত আর ফাঁকা এক দলে; এপ্রিল বাদ; অন্য শাখা বাদ');
        $this->assertEqualsWithDelta(20, (float) $rows['wait too long']['avg_wait'], 0.6);
        // ⓘ শাখায় পরিসরে 5টা টোকেন — 2 জন এই কারণে = 40%
        $this->assertEqualsWithDelta(40.0, (float) $rows['wait too long']['left_share'], 0.01);
        $this->assertSame(1, (int) $rows[mb_strtolower(__('beauty::rc.no_reason'))]['left_count']);

        $this->get(route('beauty.report.show', ['slug' => 'walk-ins-lost', 'from' => '2028-03-01', 'to' => '2028-03-31']))
            ->assertOk()->assertSee(__('beauty::rc.walk_ins_lost'))->assertSee('Price too high');
    }

    public function test_the_leave_form_offers_the_usual_reasons_and_links_the_report(): void
    {
        $id = app(QueueEngine::class)->issue($this->home, ['name' => 'Guest']);
        app(QueueEngine::class)->leave($id, 'Wait too long');
        $this->assertSame(QueueTicket::LEFT, QueueTicket::query()->findOrFail($id)->state);

        // ⓘ চলে যাওয়া এখন অপেক্ষার সারির ⋮ মেনুতে — প্রতিটা চেনা কারণ একটা করে কাজ (ঘরের ছাঁচ; আগে datalist-ওয়ালা ঘর ছিল)
        app(QueueEngine::class)->issue($this->home, ['name' => 'Still waiting']);
        $page = $this->get(route('beauty.queue.index'))->assertOk()
            ->assertSee(route('beauty.report.show', ['slug' => 'walk-ins-lost']), false);
        foreach ((array) __('beauty::foh.queue.leave_reasons') as $why) {
            $page->assertSee(__('beauty::list.action.left_because', ['why' => $why]));
        }
    }
}
