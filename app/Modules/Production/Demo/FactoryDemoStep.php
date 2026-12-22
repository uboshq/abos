<?php

declare(strict_types=1);

namespace App\Modules\Production\Demo;

use App\Core\Support\CompanyContext;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ⭐ ফ্যাক্টরির ডেমোর উৎপাদন (database/demo/factory.php-র 'extras'; প্রোডাকশন স্যুট, ২২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ চারটা কাজের জায়গা (মিক্সার, চুলা, প্যাকিং লাইন, বাইরের কারিগর), তিনটা BOM — খামি (আধা-তৈরি) থেকে বিস্কুট, দুই স্তরের —
 *   আর নানা অবস্থার আদেশ: বন্ধ (পার্থক্যসহ), তৈরি শেষ আর পরিদর্শনের অপেক্ষায়, চলছে আর মাল কারিগরের কাছে, ছাড়া, পরিকল্পিত, বাতিল।
 *   সবকিছু আসল সেবা দিয়ে — খাতা, মজুদ আর খরচের স্তর পর্দার পথেই নড়ে।
 * ⓘ দ্বিতীয়বার চালালে কিছুই নয় (খামির BOM থাকলে থামে); একটা আদেশ আটকালে কেবল সেটা বাদ, বাকিগুলো চলে (নিজের savepoint)।
 */
final class FactoryDemoStep implements DemoStep
{
    public function run(DemoRun $run): void
    {
        if (Bom::query()->where('code', 'BOM-DOUGH')->exists()) {
            $run->note('production: already there - nothing added');

            return;
        }

        $centers = $this->workCenters($run);
        $boms = $this->boms($run, $centers);
        $run->products['FG-CAKE']->forceFill(['qc_required' => true])->save();

        $orders = app(ProductionOrders::class);
        $store = (int) $run->warehouse('FACT')->id;
        $plan = fn (string $bom, string $qty, int $day): ProductionOrder => $orders->plan(['bom_id' => $boms[$bom]->id, 'warehouse_id' => $store,
            'planned_qty' => $qty, 'planned_on' => $run->day($day)->toDateString()]);
        $on = fn (int $day): string => $run->day($day)->toDateString();

        $this->order($run, 'dough made and closed', function () use ($orders, $plan, $on, $centers): void {
            $o = $orders->release($plan('BOM-DOUGH', '300', -7));
            $o = $orders->issue($o, null, $on(-7));
            $o = $orders->logTime($o, $centers['MIX-1']->id, '150', 'Mix', $on(-7));
            $orders->close($orders->receive($o, '300', $on(-7)));
        });

        $this->order($run, 'biscuit made and closed', function () use ($orders, $plan, $on, $centers): void {
            $o = $orders->release($plan('BOM-BISCUIT', '1000', -6));
            $o = $orders->issue($o, null, $on(-6));
            $o = $orders->logTime($o, $centers['OVEN-1']->id, '150', 'Bake', $on(-6));
            $o = $orders->logTime($o, $centers['PACK-L']->id, '90', 'Pack', $on(-6));
            $orders->close($orders->receive($o, '1000', $on(-5)));
        });

        $this->order($run, 'cake made, waiting for inspection', function () use ($orders, $plan, $on, $centers): void {
            $o = $orders->release($plan('BOM-CAKE', '100', -4));
            $o = $orders->issue($o, null, $on(-4));
            $o = $orders->logTime($o, $centers['OVEN-1']->id, '95', 'Bake', $on(-4));
            $orders->receive($o, '100', $on(-3));
        });

        $this->order($run, 'biscuit running, goods with the job worker', function () use ($orders, $plan, $on, $centers): void {
            $o = $orders->release($plan('BOM-BISCUIT', '1000', -2));
            $o = $orders->issue($o, null, $on(-2));
            $o = $orders->logTime($o, $centers['OVEN-1']->id, '120', 'Bake', $on(-2));
            $o = $orders->receive($o, '400', $on(-1));
            $orders->sendOut($o, $centers['JW-RAHIM']->id, '600 biscuits for hand wrapping', $on(-1));
        });

        $this->order($run, 'cake released', fn () => $orders->release($plan('BOM-CAKE', '150', 0)));
        $this->order($run, 'biscuit planned', fn () => $plan('BOM-BISCUIT', '2000', 0));
        $this->order($run, 'cake cancelled', fn () => $orders->cancel($plan('BOM-CAKE', '50', -3)));
    }

    /** @return array<string, WorkCenter> */
    private function workCenters(DemoRun $run): array
    {
        $out = [];

        foreach ([
            ['MIX-1', 'Dough mixer', 'খামির মিক্সার', 'machine', '200', '150'],
            ['OVEN-1', 'Tunnel oven', 'টানেল চুলা', 'machine', '250', '400'],
            ['PACK-L', 'Packing line', 'প্যাকিং লাইন', 'line', '300', '100'],
            ['JW-RAHIM', 'Rahim Packers (job worker)', 'রহিম প্যাকার্স (বাইরের কারিগর)', WorkCenter::OUTSIDE, '0', '0'],
        ] as [$code, $en, $bn, $kind, $labour, $machine]) {
            $out[$code] = WorkCenter::query()->create(['company_id' => CompanyContext::id(), 'code' => $code, 'name_en' => $en, 'name_bn' => $bn,
                'kind' => $kind, 'labour_rate' => $labour, 'machine_rate' => $machine, 'is_active' => true, 'created_by' => $run->user->id]);
            $run->count('production work centres');
        }

        return $out;
    }

    /**
     * @param  array<string, WorkCenter>  $centers
     * @return array<string, Bom>
     */
    private function boms(DemoRun $run, array $centers): array
    {
        $specs = [
            'BOM-DOUGH' => ['SF-DOUGH', '100', [['RM-FLOUR', '60', '0'], ['RM-SUGAR', '15', '0'], ['RM-OIL', '10', '2'], ['RM-EGG', '80', '0']],
                [['MIX-1', 'Mix', '45', '10']]],
            'BOM-BISCUIT' => ['FG-BISCUIT', '1000', [['SF-DOUGH', '100', '3'], ['PM-WRAP', '1000', '0']],
                [['OVEN-1', 'Bake', '120', '15'], ['PACK-L', 'Pack', '90', '0']]],
            'BOM-CAKE' => ['FG-CAKE', '100', [['RM-FLOUR', '15', '0'], ['RM-SUGAR', '10', '0'], ['RM-OIL', '5', '0'], ['RM-EGG', '200', '0'], ['PM-BOX', '100', '0']],
                [['OVEN-1', 'Bake', '90', '10'], ['PACK-L', 'Pack', '30', '0']]],
        ];
        $out = [];

        foreach ($specs as $code => [$product, $yield, $lines, $steps]) {
            $bom = Bom::query()->create(['company_id' => CompanyContext::id(), 'product_id' => $run->products[$product]->id, 'code' => $code,
                'version' => 1, 'yield_qty' => $yield, 'is_active' => true, 'created_by' => $run->user->id]);

            foreach ($lines as $i => [$item, $qty, $scrap]) {
                BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $run->products[$item]->id, 'kind' => BomLine::INPUT,
                    'qty' => $qty, 'scrap_percent' => $scrap, 'sort' => $i]);
            }

            foreach ($steps as $i => [$center, $name, $minutes, $setup]) {
                BomStep::query()->create(['bom_id' => $bom->id, 'work_center_id' => $centers[$center]->id, 'name' => $name,
                    'minutes' => $minutes, 'setup_minutes' => $setup, 'sort' => $i]);
            }

            $out[$code] = $bom;
            $run->count('production BOMs');
        }

        return $out;
    }

    /** একটা আদেশ নিজের savepoint-এ — আটকালে কেবল সেটা বাদ, কারণসহ নোট */
    private function order(DemoRun $run, string $what, callable $make): void
    {
        try {
            DB::transaction(fn () => $make());
            $run->count('production orders');
        } catch (Throwable $e) {
            $run->note("production: {$what} left out - ".$e->getMessage());
        }
    }
}
