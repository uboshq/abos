<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * ⭐ বিউটি — ব্যাকবারের ব্যাচ (পরিকল্পনা §13 সারি 97, CO 19 ডিসেম্বর 2026): একটা রং বা পিলের ব্যাচ ফেরত ডাকা হলে জানতে হয় কার
 *   গায়ে কোন ব্যাচ লেগেছিল। মজুদ-বাহির আগে-মেয়াদ-আগে নিয়মে কয়েক ব্যাচে ভাগ হতে পারে, অথচ bw_backbar_uses-এ কেবল প্রথম চলাচল।
 *
 * - bw_backbar_use_batches — এক ব্যবহার → এক বা একাধিক ব্যাচ, কতটা করে
 * - পুরোনো সারি: প্রথম চলাচলের ব্যাচ থেকে ভরা (যতটুকু জানা আছে)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_backbar_use_batches')) {
            Schema::create('bw_backbar_use_batches', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwbub_company_fk')->cascadeOnDelete();
                $t->foreignId('backbar_use_id')->constrained('bw_backbar_uses', 'id', 'bwbub_use_fk')->cascadeOnDelete();
                $t->foreignId('batch_id')->constrained('inv_batches', 'id', 'bwbub_batch_fk');
                $t->unsignedBigInteger('stock_movement_id')->nullable();
                $t->decimal('qty', 18, 4);
                $t->publicId();
                $t->timestamps();
                $t->unique(['backbar_use_id', 'stock_movement_id'], 'bwbub_once');
                $t->index(['company_id', 'batch_id'], 'bwbub_batch_idx');
            });

            // ⓘ public_id অ্যাপের নিজের নিয়মে (uuid7), তাই PHP-তে ভরা
            DB::table('bw_backbar_uses as u')->join('inv_stock_movements as m', fn ($j) => $j->on('m.id', '=', 'u.stock_movement_id')->on('m.company_id', '=', 'u.company_id'))
                ->whereNotNull('m.batch_id')->orderBy('u.id')
                ->select(['u.id', 'u.company_id', 'u.created_at', 'm.id as movement_id', 'm.batch_id', 'm.floor_change'])
                ->chunk(500, function ($rows): void {
                    DB::table('bw_backbar_use_batches')->insertOrIgnore($rows->map(fn ($r): array => [
                        'company_id' => $r->company_id, 'backbar_use_id' => $r->id, 'batch_id' => $r->batch_id, 'stock_movement_id' => $r->movement_id,
                        'qty' => bcmul((string) $r->floor_change, '-1', 4), 'public_id' => (string) Str::uuid7(), 'created_at' => $r->created_at, 'updated_at' => $r->created_at,
                    ])->all());
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_backbar_use_batches');
    }
};
