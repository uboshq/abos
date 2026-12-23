<?php

declare(strict_types=1);

namespace App\Modules\Sales\Demo;

use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ⭐ ফ্যাক্টরির ডেমো: বানানো কুকির ৫০টা কাউন্টারে বিক্রি (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬)।
 *
 * ⓘ এটা দেখায় যে ময়দার লট থেকে কুকির বিল পর্যন্ত পুরো পথ খোঁজা যায় (লটের বংশলতিকা)। ⛔ ধাপটা বিক্রয়ের ঘরে, প্রোডাকশনের ঘরে নয়:
 *   প্রোডাকশন বিক্রয়ের উপর নির্ভর করে না ([[\Tests\Feature\Architecture\BoundariesTest]]; মডিউল একে অপরের উপর নির্ভর নয়, মালিক ২২ ডিসেম্বর)।
 *   ফ্যাক্টরির ধাপের ([[\App\Modules\Production\Demo\FactoryDemoStep]]) পরে চলে; কুকি না থাকলে কিছুই করে না।
 */
final class FactoryGoodsSoldStep implements DemoStep
{
    private const KEY = 'demo:factory:cookie-sale';

    public function run(DemoRun $run): void
    {
        $cookie = $run->products['FG-COOKIE'] ?? null;

        if ($cookie === null) {
            $run->note('factory sale: no cookies in this demo - nothing sold');

            return;
        }

        if (SalesInvoice::query()->where('narration', self::KEY)->exists()) {
            $run->note('factory sale: already there - nothing added');

            return;
        }

        try {
            DB::transaction(function () use ($run, $cookie): void {
                $till = app(CashTillService::class)->ensurePrimaryTill();
                app(PosService::class)->checkout([
                    'warehouse_id' => $run->warehouse('FACT')->id, 'customer_id' => $run->customers['C-002']->id ?? null,
                    'account_id' => (int) $till->account_id, 'paid' => '2100', 'narration' => self::KEY,
                    'idempotency_key' => self::KEY, 'trx_date' => $run->day(-2)->toDateString(),
                ], [['product_id' => $cookie->id, 'qty' => '50', 'rate' => '42']]);
            });
            $run->count('factory goods sold');
        } catch (Throwable $e) {
            $run->note('factory sale: left out - '.$e->getMessage());
        }
    }
}
