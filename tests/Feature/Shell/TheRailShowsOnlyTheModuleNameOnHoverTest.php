<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রেলের মডিউল-চিহ্নে মাউস রাখলে কেবল মডিউলের নাম — মালিক, ৬ ডিসেম্বর ২০২৬ রাত (লাইভের ছবিতে দাগ দিয়ে):
 *   "Module আইকনের উপরে মাউস রাখলে শুধুমাত্র মডিউলের নামটাই আসার কথা, কিন্তু এখানে পুরো মেনু সহ সব চলে আসতেছে। এটা তো ঠিক না।"
 *
 * দাবি (রেল যে দুই ABOS রূপে আছে — ABOS আর ABOS Blue):
 *   ক — প্রতিটা রেল-চিহ্নের ভাসমান ঘরে কেবল নামটা, কোনো লিংক (পাতার তালিকা) নেই;
 *   খ — তালিকার JSON আর খালি তালিকা-ঘর পাতায় আর পাঠানো হয় না।
 */
final class TheRailShowsOnlyTheModuleNameOnHoverTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_each_rail_icon_shows_only_its_module_name_in_the_abos_looks(): void
    {
        foreach (['navy', 'blue'] as $look) {
            $this->owner->forceFill(['ui' => $look])->save();
            $html = (string) $this->actingAs($this->owner->fresh())->get(route('approval.inbox.index'))->assertOk()->getContent();

            $modules = substr_count($html, 'data-rail-module="');
            $this->assertGreaterThan(0, $modules, "⛔ {$look}: রেলই আঁকা হয়নি — দাবিটা কিছু দেখছে না।");

            preg_match_all('/<div data-boxed class="rail-flyout[^"]*"\s*data-rail-name-only\s*role="presentation">(.*?)<\/div>/s', $html, $boxes);
            $this->assertCount($modules, $boxes[1], "⛔ {$look}: প্রতিটা রেল-চিহ্নের ভাসমান ঘর কেবল-নামের নয় (ক)।");
            foreach ($boxes[1] as $inside) {
                $this->assertStringNotContainsString('<a ', $inside, "⛔ {$look}: ভাসমান ঘরে আবার পাতার তালিকা (ক)।");
                $this->assertMatchesRegularExpression('/<span[^>]*>\s*\S[^<]*<\/span>/', $inside, "⛔ {$look}: ভাসমান ঘরে মডিউলের নাম নেই (ক)।");
            }

            $this->assertStringNotContainsString('data-rail-items', $html, "⛔ {$look}: খালি তালিকা-ঘর এখনো আসে (খ)।");
            // ⓘ নেভি রূপের রেল-কোণের তীর `data-rail-menu-toggle` (মালিক, ১৮ ডিসেম্বর ২০২৬) — তালিকার JSON নয়; শুধু ঠিক এই নামটা খোঁজা
            $this->assertDoesNotMatchRegularExpression('/data-rail-menu(?![-\w])/', $html, "⛔ {$look}: তালিকার JSON এখনো পাঠানো হয় (খ)।");
        }
    }
}
