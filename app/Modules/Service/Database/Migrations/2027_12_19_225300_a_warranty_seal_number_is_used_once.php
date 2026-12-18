<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ⓘ ফাঁক ১৩৬ (abos-64) — একটা সিল নম্বর কোম্পানিতে একবারই: তালার খোঁজার পাশে ডাটাবেসের নিজের পাহারা।
 * ⓘ আগে থেকে একই নম্বর দুবার থাকলে সূচি বসে না (কাগজ বদলানো হয় না) — পুরোনো সূচিই থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'seal_no') || Schema::hasIndex('svc_job_cards', 'svc_job_seal_once')) {
            return;
        }
        $twice = DB::table('svc_job_cards')->whereNotNull('seal_no')->groupBy('company_id', 'seal_no')
            ->havingRaw('COUNT(*) > 1')->select('company_id')->limit(1)->exists();
        if ($twice) {
            // ⓘ চুপচাপ বাদ নয় — লগে সতর্কবার্তা, কোন কোম্পানির কোন সিল দুবার আছে তা সহ; মাইগ্রেশন আর চলবে না, তাই দুটো সারানোর পরে সূচিটা হাতে বসাতে হয়
            $pairs = DB::table('svc_job_cards')->whereNotNull('seal_no')->groupBy('company_id', 'seal_no')
                ->havingRaw('COUNT(*) > 1')->select('company_id', 'seal_no')->limit(20)->get()
                ->map(fn ($r): string => $r->company_id.':'.$r->seal_no)->implode(', ');
            Log::warning('svc_job_seal_once not created: the same warranty seal number is on more than one job card in a company — fix the duplicates, then add the unique index by hand', ['company:seal' => $pairs]);

            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $t) {
            $t->unique(['company_id', 'seal_no'], 'svc_job_seal_once');
        });
    }

    public function down(): void
    {
        if (Schema::hasIndex('svc_job_cards', 'svc_job_seal_once')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->dropUnique('svc_job_seal_once');
            });
        }
    }
};
