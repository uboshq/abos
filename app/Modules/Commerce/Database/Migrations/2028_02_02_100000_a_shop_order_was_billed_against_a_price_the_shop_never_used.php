<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ দোকানের রাখা দর — অর্ডার বসার মুহূর্তে আদেশের প্রতিটা সারির দর ("line_no:product_id" => দর) ([[ShopAgreedRates]], CO 20 Dec 2026)।
 * ⓘ বিলে মান দাম এটাই, যতক্ষণ আদেশের সারির দর এর সমান; আদেশে হাতে দর বদলালে মাফ নেই।
 * ⓘ আগের অর্ডার: কেবল যে সারিগুলো অর্ডার বসার সময়েই লেখা (60 সেকেন্ডের মধ্যে) — পরে আদেশ বদলে নতুন লেখা সারি ধরা হয় না, মাফও পায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_orders')) {
            return;
        }

        if (! Schema::hasColumn('commerce_orders', 'placed_rates')) {
            Schema::table('commerce_orders', function (Blueprint $t): void {
                $t->json('placed_rates')->nullable();
            });
        }

        $soft = Schema::hasColumn('sal_order_lines', 'deleted_at');
        DB::table('commerce_orders')->whereNull('placed_rates')->whereNotNull('sales_order_id')->orderBy('id')
            ->select(['id', 'sales_order_id', 'created_at'])
            ->chunkById(200, function ($orders) use ($soft): void {
                foreach ($orders as $o) {
                    $until = \Illuminate\Support\Carbon::parse((string) $o->created_at)->addMinute()->toDateTimeString();
                    $rates = [];
                    DB::table('sal_order_lines')->where('sales_order_id', $o->sales_order_id)->where('created_at', '<=', $until)
                        ->when($soft, fn ($q) => $q->whereNull('deleted_at'))
                        ->orderBy('line_no')->get(['line_no', 'product_id', 'rate'])
                        ->each(function ($l) use (&$rates): void {
                            $rates[$l->line_no.':'.$l->product_id] = bcadd((string) $l->rate, '0', 4);
                        });
                    if ($rates !== []) {
                        DB::table('commerce_orders')->where('id', $o->id)->update(['placed_rates' => json_encode($rates)]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'placed_rates')) {
            Schema::table('commerce_orders', function (Blueprint $t): void {
                $t->dropColumn('placed_rates');
            });
        }
    }
};
