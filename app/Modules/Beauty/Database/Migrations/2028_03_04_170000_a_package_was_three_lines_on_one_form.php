<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ মালিকের আদেশ (CO, ২০ ডিসেম্বর ২০২৬): "৩টা লাইনে প্যাকেজ হবে না … মেম্বারশিপ অ্যাড করার ব্যবস্থা" — প্যাকেজ আর সদস্যপদ বানানোর
 *   নিজের পাতা (Fresha/Zenoti/Mindbody-র মানে)।
 *
 * - প্যাকেজের পরিকল্পনা: `items` (যত খুশি সারি — সেবা বা পণ্য, পরিমাণ, সারির মূল্যমান), বিবরণ, ছবি, অনলাইনে বেচা।
 * - সদস্যপদের পরিকল্পনা: ভর্তি ফি, নিজে নবায়ন, শাখা, বিবরণ, অনলাইনে বেচা।
 * - বিক্রি হওয়া জিনিসে snapshot: প্যাকেজের প্রতি-সেশন মূল্য (`unit_values`, সারির মূল্যমানের অনুপাতে — IFRS 15), সদস্যপদের সুবিধা
 *   (`benefits`) — পরিকল্পনা পরে বদলালে পুরোনো ক্রেতার জিনিস বদলায় না।
 * ⓘ প্রতিটা ধাপ নিজের hasColumn পাহারায়; `->after()` নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $table, string $column, Closure $def): void {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $t) use ($def): void {
                    $def($t);
                });
            }
        };

        $add('bw_package_plans', 'items', fn (Blueprint $t) => $t->json('items')->nullable());
        $add('bw_package_plans', 'description', fn (Blueprint $t) => $t->text('description')->nullable());
        $add('bw_package_plans', 'image_path', fn (Blueprint $t) => $t->string('image_path', 255)->nullable());
        $add('bw_package_plans', 'sell_online', fn (Blueprint $t) => $t->boolean('sell_online')->default(true));

        $add('bw_membership_plans', 'joining_fee', fn (Blueprint $t) => $t->decimal('joining_fee', 18, 4)->default(0));
        $add('bw_membership_plans', 'auto_renew', fn (Blueprint $t) => $t->boolean('auto_renew')->default(false));
        $add('bw_membership_plans', 'branches', fn (Blueprint $t) => $t->json('branches')->nullable());
        $add('bw_membership_plans', 'description', fn (Blueprint $t) => $t->text('description')->nullable());
        $add('bw_membership_plans', 'sell_online', fn (Blueprint $t) => $t->boolean('sell_online')->default(true));

        $add('bw_memberships', 'benefits', fn (Blueprint $t) => $t->json('benefits')->nullable());
        $add('bw_packages', 'unit_values', fn (Blueprint $t) => $t->json('unit_values')->nullable());
    }

    public function down(): void
    {
        foreach ([
            'bw_package_plans' => ['items', 'description', 'image_path', 'sell_online'],
            'bw_membership_plans' => ['joining_fee', 'auto_renew', 'branches', 'description', 'sell_online'],
            'bw_memberships' => ['benefits'],
            'bw_packages' => ['unit_values'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
    }
};
