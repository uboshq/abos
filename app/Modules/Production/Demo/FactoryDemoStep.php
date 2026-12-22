<?php

declare(strict_types=1);

namespace App\Modules\Production\Demo;

use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Models\WorkCenterClosure;
use App\Modules\Production\Services\BomChanges;
use App\Modules\Production\Services\ProductionOrders;
use App\Modules\Production\Services\ShopFloor;
use App\Modules\Sales\Services\PosService;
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
        } else {
            $this->firstPart($run);
        }

        // ⓘ দ্বিতীয় ভাগ নিজের পাহারায় — আগে চালানো ডেমোতেও (প্রথম ভাগ আছে) নতুন অংশগুলো একবারই আসে
        if (Bom::query()->where('code', 'BOM-COOKIE')->exists()) {
            $run->note('production part 2: already there - nothing added');
        } else {
            $this->secondPart($run);
        }
    }

    private function firstPart(DemoRun $run): void
    {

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

    /**
     * ⭐ দ্বিতীয় ভাগ (২৩ ডিসেম্বর ২০২৬) — শিফট আর বন্ধের দিন, কেকের একটা ECO (চিনি কম, তিন দিন পর থেকে), লট ধরে কেনা ময়দার
     *   কুকি (backflush — মাল জমা দিলেই কাঁচামাল নিজে কাটে), মেঝের ঘড়ির সময়, কুকির বিল (বংশলতিকা সামনে বিল পর্যন্ত),
     *   মোড়ক বদলের পুনর্কাজ আর ভাঙা কুকি ভেঙে আলাদা করা; আর চলমান বিস্কুটে প্যাকিংয়ের একটা ঘড়ি চালু।
     */
    private function secondPart(DemoRun $run): void
    {
        $centers = WorkCenter::query()->whereIn('code', ['MIX-1', 'OVEN-1', 'PACK-L'])->get()->keyBy('code');
        if ($centers->count() < 3 || ! isset($run->products['RM-MAIDA'], $run->products['FG-COOKIE'])) {
            $run->note('production part 2: work centres or cookie products missing - left out');

            return;
        }

        $this->order($run, 'shifts and a closed day', function () use ($run, $centers): void {
            foreach (['MIX-1' => [2, '8', 1, '85'], 'OVEN-1' => [2, '8', 1, '90'], 'PACK-L' => [1, '8', 2, '80']] as $code => [$shifts, $hours, $units, $eff]) {
                $centers[$code]->forceFill(['shifts' => $shifts, 'shift_hours' => $hours, 'units' => $units, 'efficiency' => $eff, 'off_days' => '5'])->save();
            }
            WorkCenterClosure::query()->firstOrCreate(['work_center_id' => $centers['OVEN-1']->id, 'closed_on' => $run->day(2)->toDateString()],
                ['company_id' => CompanyContext::id(), 'note' => 'Oven maintenance', 'created_by' => $run->user->id]);
        }, 'production capacity settings');

        $this->order($run, 'cake change order', function () use ($run): void {
            $cake = Bom::query()->where('code', 'BOM-CAKE')->where('version', 1)->firstOrFail();
            $changes = app(BomChanges::class);
            $change = $changes->propose($cake->load(['lines', 'steps']), 'Less sugar - buyers asked for a lighter cake');
            BomLine::query()->where('bom_id', $change->bom_id)->where('product_id', $run->products['RM-SUGAR']->id)->update(['qty' => '8']);
            $changes->submit($change, $run->day(3)->toDateString(), 'Less sugar - buyers asked for a lighter cake');
        }, 'production change orders');

        $cookie = Bom::query()->create(['company_id' => CompanyContext::id(), 'product_id' => $run->products['FG-COOKIE']->id, 'code' => 'BOM-COOKIE',
            'version' => 1, 'yield_qty' => '100', 'is_active' => true, 'backflush' => true, 'purpose' => Bom::MAKE, 'created_by' => $run->user->id]);
        foreach ([['RM-MAIDA', '2'], ['RM-SUGAR', '0.5'], ['RM-OIL', '0.3'], ['PM-WRAP', '100']] as $i => [$item, $qty]) {
            BomLine::query()->create(['bom_id' => $cookie->id, 'product_id' => $run->products[$item]->id, 'kind' => BomLine::INPUT, 'qty' => $qty, 'scrap_percent' => '0', 'sort' => $i]);
        }
        foreach ([['OVEN-1', 'Bake', '60', '10'], ['PACK-L', 'Pack', '30', '0']] as $i => [$center, $name, $minutes, $setup]) {
            BomStep::query()->create(['bom_id' => $cookie->id, 'work_center_id' => $centers[$center]->id, 'name' => $name, 'minutes' => $minutes, 'setup_minutes' => $setup, 'sort' => $i]);
        }
        $rework = Bom::query()->create(['company_id' => CompanyContext::id(), 'product_id' => $run->products['FG-COOKIE']->id, 'code' => 'BOM-COOKIE-RW',
            'version' => 1, 'yield_qty' => '50', 'is_active' => true, 'purpose' => Bom::REWORK, 'note' => 'Torn wrappers - rewrap', 'created_by' => $run->user->id]);
        foreach ([['FG-COOKIE', '50'], ['PM-WRAP', '50']] as $i => [$item, $qty]) {
            BomLine::query()->create(['bom_id' => $rework->id, 'product_id' => $run->products[$item]->id, 'kind' => BomLine::INPUT, 'qty' => $qty, 'scrap_percent' => '0', 'sort' => $i]);
        }
        BomStep::query()->create(['bom_id' => $rework->id, 'work_center_id' => $centers['PACK-L']->id, 'name' => 'Rewrap', 'minutes' => '20', 'setup_minutes' => '0', 'sort' => 0]);
        $run->count('production BOMs', 2);

        $orders = app(ProductionOrders::class);
        $floor = app(ShopFloor::class);
        $store = (int) $run->warehouse('FACT')->id;
        $on = fn (int $day): string => $run->day($day)->toDateString();
        // ⓘ মেঝের ঘড়ি — শুরু আর থামা পর্দার পথেই; অতীতের দিনে বসাতে শুরুর সময়টা সেদিনের সকালে সরানো
        $clock = function (ProductionOrder $o, string $center, int $day, int $hour, string $minutes) use ($floor, $centers, $run): void {
            $r = $floor->start($o, $centers[$center]);
            $at = $run->day($day)->setTime($hour, 0);
            $r->forceFill(['started_at' => $at])->save();
            $r = $floor->stop($r, $minutes);
            $r->forceFill(['stopped_at' => $at->addMinutes((int) $minutes)])->save();
        };

        $this->order($run, 'cookie made by backflush, clocked, closed', function () use ($orders, $cookie, $store, $on, $clock): void {
            $o = $orders->release($orders->plan(['bom_id' => $cookie->id, 'warehouse_id' => $store, 'planned_qty' => '300', 'planned_on' => $on(-3)]));
            $clock($o, 'OVEN-1', -3, 9, '185');
            $clock($o->fresh(), 'PACK-L', -3, 13, '95');
            $orders->close($orders->receive($o->fresh(), '300', $on(-3)));
        });

        $this->order($run, 'cookies sold', function () use ($run): void {
            $till = app(CashTillService::class)->ensurePrimaryTill();
            app(PosService::class)->checkout([
                'warehouse_id' => $run->warehouse('FACT')->id, 'customer_id' => $run->customers['C-002']->id ?? null,
                'account_id' => (int) $till->account_id, 'paid' => '2100', 'narration' => 'demo:factory:cookie-sale',
                'idempotency_key' => 'demo:factory:cookie-sale', 'trx_date' => $run->day(-2)->toDateString(),
            ], [['product_id' => $run->products['FG-COOKIE']->id, 'qty' => '50', 'rate' => '42']]);
        }, 'production demo sales');

        $this->order($run, 'cookies rewrapped (rework)', function () use ($orders, $rework, $store, $on, $clock): void {
            $o = $orders->release($orders->plan(['bom_id' => $rework->id, 'warehouse_id' => $store, 'planned_qty' => '50', 'planned_on' => $on(-1)]));
            $o = $orders->issue($o, null, $on(-1));
            $clock($o, 'PACK-L', -1, 10, '25');
            $orders->close($orders->receive($o->fresh(), '50', $on(-1)));
        });

        $this->order($run, 'broken cookies taken apart (unbuild)', fn () => $orders->unbuild((int) $cookie->id, '20', $store, null,
            'Broken in the oven tray - wrappers and dough back to stock', $on(-1)));

        $this->order($run, 'packing clock running on the biscuit', function () use ($floor, $centers): void {
            $running = ProductionOrder::query()->where('status', ProductionOrder::IN_PROGRESS)->whereHas('bom', fn ($q) => $q->where('code', 'BOM-BISCUIT'))->first();
            if ($running !== null) {
                $floor->start($running, $centers['PACK-L']);
            }
        }, 'production floor clocks');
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
    private function order(DemoRun $run, string $what, callable $make, string $counted = 'production orders'): void
    {
        try {
            DB::transaction(fn () => $make());
            $run->count($counted);
        } catch (Throwable $e) {
            $run->note("production: {$what} left out - ".$e->getMessage());
        }
    }
}
