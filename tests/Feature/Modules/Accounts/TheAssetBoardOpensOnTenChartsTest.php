<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ স্থায়ী সম্পদের ড্যাশবোর্ড, ABOS-এর নিজের রূপে — প্রথম পর্দায় অন্তত আটটা চার্ট (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec)।
 * আগের ছয়টার পরে চারটা: শাখা ধরে খাতার দাম, সম্পদের বয়স, কতটা অবচয়, শেষ গণনার ফল — সবই পাতার একবার পড়া সম্পদ থেকে।
 * ⛔ নকল রূপে আগের ছয়টাই।
 */
final class TheAssetBoardOpensOnTenChartsTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = ['viz_by_branch', 'viz_age', 'viz_used', 'viz_results'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['abos.dashboards_v2' => true]);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
    }

    public function test_the_own_looks_draw_ten_charts_and_the_copied_looks_six(): void
    {
        foreach (['rose' => 10, 'material' => 10, 'dynamic' => 6] as $look => $cards) {
            $owner = tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => $look])->save());
            $html = (string) $this->actingAs($owner->fresh())->get(route('accounts.asset.dashboard'))->assertOk()->getContent();
            $dom = new DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
            $x = new DOMXPath($dom);

            $this->assertSame($cards, $x->query('//*[@data-viz-board]/section[contains(@class, "viz-card")]')->length, "⛔ {$look}: চার্টের সংখ্যা {$cards} নয়।");
            foreach (self::NEW as $key) {
                $seen = substr_count($html, '>'.e(__('accounts::asset_report.'.$key)).'<');
                $this->assertSame($cards === 10 ? 1 : 0, $seen, "⛔ {$look}: '{$key}' চার্ট ".($cards === 10 ? 'একবার নেই' : 'নকল রূপে বসেছে').'।');
            }
        }
    }
}
