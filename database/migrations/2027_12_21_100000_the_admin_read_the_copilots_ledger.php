<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/*
 * ⭐ কোপাইলটের খাতা (`assistant.audit`) কেবল মালিকের (মালিক, ১২ নভেম্বর ২০২৬)। ১৪ ডিসেম্বরের "অ্যাডমিন" রোল সব চাবি পেত মালিকের
 *   কেন্দ্র ছাড়া, তাই খাতাটাও পেয়ে গিয়েছিল। এখন চাবিটা [[PermissionSyncer::SUPER_ADMIN_GRANTS]]-এ; এখানে আগের অ্যাডমিন রোলগুলো
 *   থেকে তোলা হয়। কেবল `business_admin` নামের রোল ছোঁয়া হয়, কাগজ বা অঙ্ক নয়। কয়টা তোলা হলো, লগে লেখা থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }
        $key = DB::table('permissions')->where('name', 'assistant.audit')->where('guard_name', 'web')->value('id');
        if ($key === null) {
            return;
        }
        $roles = DB::table('roles')->where('name', 'business_admin')->where('guard_name', 'web')->pluck('id');
        $taken = DB::table('role_has_permissions')->where('permission_id', $key)->whereIn('role_id', $roles)->delete();

        Log::info('Copilot ledger: taken back from the business admin roles', ['rows' => $taken]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // ⓘ ফেরত নয় — খাতা মালিকের; অ্যাডমিনকে আবার দিলে নিয়মটাই ভাঙত
    }
};
