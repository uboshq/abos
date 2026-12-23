<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\QcSpec;
use App\Modules\Production\Models\WorkCenter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * ⭐ mgo-তে int-24 বসার আগে (CO, ২৩ ডিসেম্বর ২০২৬): পুরো `demo:business factory --demo` কমান্ড ভুল ছাড়া শেষ হয়, আর তার
 *   কোম্পানির নিজের মানুষ হয়ে প্রোডাকশনের প্রতিটা পাতা খোলে (২০০) — তালিকা, ফর্ম, ভেতরের পাতা, রিপোর্ট।
 */
final class TheFactoryDemoOpensEveryProductionPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_whole_command_runs_clean_and_every_production_page_opens(): void
    {
        $this->seed(DemoSeeder::class);
        config(['abos.demo_site' => true]);

        $code = Artisan::call('demo:business', ['kind' => 'factory', '--demo' => true]);
        $out = Artisan::output();
        $this->assertSame(0, $code, "⛔ ফ্যাক্টরির ডেমো ভুলে থামল:\n".$out);

        $company = Company::query()->where('code', 'DEMOFACTORY')->sole();
        $user = User::query()->where('login_id', 'factory')->sole();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs($user);

        $bom = (int) Bom::query()->where('company_id', $company->id)->value('id');
        $center = (int) WorkCenter::query()->where('company_id', $company->id)->value('id');
        // ⓘ মেঝের পাতা কেবল ঘরের ভেতরের চালু কাজের জায়গার — বাইরের (job-work) জায়গায় ৪০৪ ইচ্ছাকৃত, মেঝের তালিকাতেও নেই
        $floor = (int) WorkCenter::query()->where('company_id', $company->id)->where('is_active', true)
            ->where('kind', '!=', WorkCenter::OUTSIDE)->value('id');
        $spec = (int) QcSpec::query()->where('company_id', $company->id)->value('id');
        $order = (int) ProductionOrder::query()->where('company_id', $company->id)->value('id');
        $this->assertGreaterThan(0, $bom * $center * $floor * $order, 'প্রস্তুতিটাই অসম্পূর্ণ — ডেমো BOM/কাজের জায়গা/আদেশ বানায়নি।');

        $pages = [
            route('production.bom.index'), route('production.bom.create'), route('production.bom.show', $bom),
            route('production.bom.cost', $bom),
            route('production.workcenter.index'), route('production.workcenter.create'), route('production.workcenter.edit', $center),
            route('production.qcspec.index'), route('production.qcspec.create'),
            route('production.qc.index'), route('production.jobwork.index'), route('production.lot.trace'),
            route('production.maintenance.index'), route('production.maintenance.oee'),
            route('production.capacity.index'), route('production.capacity.schedule'), route('production.capacity.estimate', ['bom_id' => $bom, 'qty' => 10]), route('production.cost.whatif'),
            route('production.mrp.index'),
            route('production.floor.index'), route('production.floor.show', $floor),
            route('production.order.index'), route('production.order.create'), route('production.order.show', $order), route('production.order.print', $order),
        ];
        if ($spec > 0) {
            $pages[] = route('production.qcspec.edit', $spec);
        }
        foreach (['variance', 'material-use', 'work-center-hours', 'lead-time', 'goods-out', 'wip-month-end', 'work-center-log'] as $slug) {
            $pages[] = route('production.report.show', $slug);
        }

        $bad = [];
        foreach ($pages as $url) {
            $res = $this->get($url);
            if ($res->getStatusCode() !== 200) {
                $why = $res->exception ? get_class($res->exception).': '.mb_substr($res->exception->getMessage(), 0, 200) : '';
                $bad[] = $res->getStatusCode().' '.$url.' '.$why;
            }
        }
        $this->assertSame([], $bad, "⛔ ফ্যাক্টরির ডেমোতে প্রোডাকশনের পাতা খুলল না:\n".implode("\n", $bad));

        // ⓘ চালু BOM-এর সম্পাদনা খোলে না — নিয়মটা ইচ্ছাকৃত (নতুন সংস্করণ বানাতে হয়): পাতাটা হয় খোলে, নয়তো BOM-এর পাতায় ফেরায়, কথাসহ
        $edit = $this->get(route('production.bom.edit', $bom));
        if ($edit->getStatusCode() !== 200) {
            $edit->assertRedirect(route('production.bom.show', $bom))->assertSessionHas('notice');
        }
    }
}
