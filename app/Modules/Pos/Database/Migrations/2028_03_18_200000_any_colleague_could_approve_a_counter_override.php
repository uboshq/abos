<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * ⭐ কাউন্টারের তত্ত্বাবধায়ক-অনুমোদনের নতুন চাবি `pos.override.approve` — লাইভের পুরনো ম্যানেজার ভূমিকাতেও (ব্যবসার নিয়ম ভাঙার খোঁজ,
 *   ২৩ ডিসেম্বর ২০২৬; [[\App\Modules\Sales\Services\CounterOverride]])।
 *
 * ⛔ কেন: আগে যেকোনো সহকর্মীর পিনে গাইডের বেশি দামে পুরনো ফোন কেনা আর হাতে-লেখা কার্ড স্লিপ ছাড়া যেত; এখন কেবল এই চাবিধারী।
 *   ভূমিকার ছাঁচ (Pos-এর `Manager`) কেবল নতুন ভূমিকায় পৌঁছায় — এটা না থাকলে ডিপ্লয়ের পরে লাইভের কাউন্টারে এই অনুমোদন হঠাৎ কেবল
 *   মালিক/অ্যাডমিনে আটকে যেত।
 * ⓘ কারা পায়:
 *   - `Manager` নামের ভূমিকা — ছাঁচের নাম; কোম্পানিতে আগে থেকে বানানো প্রতিটা ম্যানেজার ভূমিকা।
 *   - যে ভূমিকার `sales.refund.approve` আছে — কাউন্টারের নিজের "ম্যানেজারের" টাকা-ছাড়ার চাবি ([[CounterRefundController]]:
 *     গ্রাহকের জমা নগদে ফেরত খোলা/ছাড়া); কোডে কাউন্টারের যত অনুমোদন আছে তার মধ্যে এটাই সবচেয়ে কাছের।
 * ⛔ কারা নয়: `approval.decide` একা — ওটা হিসাবরক্ষকের ছাঁচেও আছে (জমার দাবি সই), কাউন্টারের তদারকি নয়। কাউন্টারের কর্মী (`Counter`,
 *   `sales.pos`) নয় — ঠিক এটাই বন্ধ করা হলো। মালিক/অ্যাডমিন সব চাবি এমনিতেই পান ([[PermissionSyncer]])।
 * ⓘ বারবার চালালেও এক — আগে থেকে থাকলে কিছুই নয়; ভূমিকাগুলো কোম্পানি ধরে আলাদা সারি, তাই কোম্পানি ধরে লগ।
 */
return new class extends Migration
{
    private const KEY = 'pos.override.approve';

    private const FROM = 'sales.refund.approve';

    private const ROLE = 'Manager';

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $guard = 'web';
        $to = $this->permission(self::KEY, $guard);
        $from = DB::table('permissions')->where('name', self::FROM)->where('guard_name', $guard)->value('id');

        $roles = DB::table('roles')->where('name', self::ROLE)->where('guard_name', $guard)->pluck('id');
        if ($from !== null) {
            $roles = $roles->merge(DB::table('role_has_permissions')->where('permission_id', $from)->pluck('role_id'));
        }

        $given = [];
        foreach ($roles->unique() as $roleId) {
            if (DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $to)->exists()) {
                continue;
            }
            DB::table('role_has_permissions')->insert(['permission_id' => $to, 'role_id' => $roleId]);
            $company = Schema::hasColumn('roles', 'company_id') ? DB::table('roles')->where('id', $roleId)->value('company_id') : null;
            $given[(string) ($company ?? 'none')][] = (int) $roleId;
        }

        Log::info('Counter override: roles given pos.override.approve, by company', ['roles' => $given]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $ids = DB::table('permissions')->where('name', self::KEY)->pluck('id');

        if (Schema::hasTable('role_has_permissions')) {
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        }
        if (Schema::hasTable('model_has_permissions')) {
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function permission(string $name, string $guard): int
    {
        $id = DB::table('permissions')->where('name', $name)->where('guard_name', $guard)->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        $row = ['name' => $name, 'guard_name' => $guard, 'created_at' => now(), 'updated_at' => now()];
        if (Schema::hasColumn('permissions', 'public_id')) {
            $row['public_id'] = (string) Str::uuid();
        }

        return (int) DB::table('permissions')->insertGetId($row);
    }
};
