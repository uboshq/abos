<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — সম্মতির লিংকের চাবি খোলা লেখায় ছিল (Tab3-এর review, ১৯ ডিসেম্বর ২০২৬): ডাটাবেস যিনি দেখতে পান তিনিই
 * অন্যের স্বাস্থ্য-সম্মতি পূরণ আর সই করতে পারতেন, আর সই না হওয়া লিংকের মেয়াদ ছিল না।
 *
 * এখন: bw_consents.token_hash (sha256, ইউনিক) আর expires_at; খোলা `token` কলাম যায়।
 * ⓘ আগের সারি: হ্যাশ পুরনো চাবি থেকেই (পাঠানো SMS-এর লিংক চলতে থাকে), সই না হওয়াগুলোর মেয়াদ আজ থেকে ৭ দিন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_consents', 'token_hash')) {
            Schema::table('bw_consents', function (Blueprint $t): void {
                $t->char('token_hash', 64)->nullable();
            });
        }
        if (! Schema::hasColumn('bw_consents', 'expires_at')) {
            Schema::table('bw_consents', function (Blueprint $t): void {
                $t->timestamp('expires_at')->nullable();
            });
        }
        if (Schema::hasColumn('bw_consents', 'token')) {
            $until = now()->addDays(7);
            DB::table('bw_consents')->whereNull('token_hash')->orderBy('id')->select(['id', 'token', 'signed_at'])
                ->chunkById(500, function ($rows) use ($until): void {
                    foreach ($rows as $r) {
                        DB::table('bw_consents')->where('id', $r->id)->update([
                            'token_hash' => hash('sha256', (string) $r->token),
                            'expires_at' => $r->signed_at === null ? $until : null,
                        ]);
                    }
                });
            if (Schema::hasIndex('bw_consents', 'bwc_token_unique')) {
                Schema::table('bw_consents', function (Blueprint $t): void {
                    $t->dropUnique('bwc_token_unique');
                });
            }
            Schema::table('bw_consents', function (Blueprint $t): void {
                $t->dropColumn('token');
            });
        }
        if (! Schema::hasIndex('bw_consents', 'bwc_token_hash_uq')) {
            Schema::table('bw_consents', function (Blueprint $t): void {
                $t->unique('token_hash', 'bwc_token_hash_uq');
            });
        }
    }

    public function down(): void
    {
        // ⓘ খোলা চাবি ফেরানো যায় না — কলাম ফেরে, পুরনো লিংক আর খোলে না
        Schema::table('bw_consents', function (Blueprint $t): void {
            $t->dropUnique('bwc_token_hash_uq');
        });
        Schema::table('bw_consents', function (Blueprint $t): void {
            $t->string('token', 64)->nullable();
        });
        DB::table('bw_consents')->orderBy('id')->select(['id'])->chunkById(500, function ($rows): void {
            foreach ($rows as $r) {
                DB::table('bw_consents')->where('id', $r->id)->update(['token' => bin2hex(random_bytes(24))]);
            }
        });
        Schema::table('bw_consents', function (Blueprint $t): void {
            $t->unique('token', 'bwc_token_unique');
            $t->dropColumn(['token_hash', 'expires_at']);
        });
    }
};
