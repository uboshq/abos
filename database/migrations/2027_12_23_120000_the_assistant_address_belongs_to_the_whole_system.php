<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ — `assistant.model_url` এখন গোটা ব্যবস্থার (`scope => product`): চাবি সার্ভারের .env-এর,
 *    তাই কোনো কোম্পানির প্রশাসক ঠিকানা বদলে আমাদের চাবি অন্য সার্ভারে পাঠাতে পারেন না।
 *
 * ⓘ আগের মান কোম্পানির সারিতে ছিল (Adi-তে তিন কোম্পানির একই ঠিকানা) — সবচেয়ে বেশি কোম্পানির ঠিকানাটা ব্যবস্থার সারিতে (company_id
 *   ফাঁকা) বসে, যাতে সহকারী বন্ধ না হয়। ব্যবস্থার সারি আগে থেকে থাকলে হাত নেই; কোম্পানির পুরনো সারি থাকে (আর পড়া হয় না)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        if (DB::table('settings')->whereNull('company_id')->where('key', 'assistant.model_url')->exists()) {
            return;
        }

        $most = DB::table('settings')->whereNotNull('company_id')->where('key', 'assistant.model_url')
            ->whereNotNull('value')->where('value', '!=', '')
            ->select('value', DB::raw('count(*) as n'))->groupBy('value')->orderByDesc('n')->orderBy('value')->first();

        if ($most === null) {
            return;
        }

        $row = [
            'company_id' => null, 'module' => 'assistant', 'key' => 'assistant.model_url', 'type' => 'string',
            'value' => (string) $most->value, 'group' => 'model', 'created_at' => now(), 'updated_at' => now(),
        ];
        // ⓘ Setting-এ HasPublicId — কাঁচা insert-এ trait চলে না, তাই নিজে দেওয়া; নইলে সারিটা API-তে অদৃশ্য (মাইগ্রেশন-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬)
        if (Schema::hasColumn('settings', 'public_id')) {
            $row['public_id'] = (string) Str::uuid7();
        }

        DB::table('settings')->insert($row);
    }

    public function down(): void
    {
        // ⓘ ফেরানো হয় না — ব্যবস্থার সারি মুছলে সহকারী বন্ধ হয়; কোম্পানির পুরনো সারি অক্ষত ছিল
    }
};
