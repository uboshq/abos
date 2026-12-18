<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * ⭐ CRM চতুর্থ ফাঁক ৩০-এর পরে: আগে যিনি CRM-এর তালিকা নামাতেন, তিনি এখনো পারেন (abos-64-এর পর্যালোচনা, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ নতুন চাবি `crm.export` ছাড়া CRM-এর তালিকা নামে না। CRM-এর কোনো ভূমিকার ছাঁচ নেই, CRM-এর চাবি হাতে দেওয়া হয়। তাই যে
 *   ভূমিকা বা মানুষের কাছে সাধারণ `system_admin.list.export` আর অন্তত একটা `crm.*` চাবি আছে, তিনি `crm.export` পান। সরাসরি
 *   পাওয়া চাবিতে মিল দেখা হয় একই কোম্পানির ভেতরে। আগে থেকে থাকলে কিছুই হয় না। কাকে দেওয়া হলো, তা লগে লেখা থাকে।
 * ⓘ চাবি একটা কাজের অনুমতি, ব্যবসার কোনো অঙ্ক নয়; আগে যা ছিল কেবল তা-ই ধরে রাখা হয়, নতুন কিছু খোলে না।
 */
return new class extends Migration
{
    private const KEY = 'crm.export';

    private const FROM = 'system_admin.list.export';

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_has_permissions') || ! Schema::hasTable('model_has_permissions')) {
            return;
        }
        $guard = 'web';
        $from = DB::table('permissions')->where('name', self::FROM)->where('guard_name', $guard)->value('id');
        if ($from === null) {
            return;
        }
        $to = $this->permission(self::KEY, $guard);
        $crmKeys = DB::table('permissions')->where('name', 'like', 'crm.%')->where('guard_name', $guard)->where('id', '!=', $to)->pluck('id');

        $roles = DB::table('role_has_permissions')->where('permission_id', $from)
            ->whereIn('role_id', DB::table('role_has_permissions')->whereIn('permission_id', $crmKeys)->select('role_id'))
            ->pluck('role_id')->unique();
        $givenRoles = [];
        foreach ($roles as $roleId) {
            if (! DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $to)->exists()) {
                DB::table('role_has_permissions')->insert(['permission_id' => $to, 'role_id' => $roleId]);
                $givenRoles[] = (int) $roleId;
            }
        }

        $hasCompany = Schema::hasColumn('model_has_permissions', 'company_id');
        $givenPeople = 0;
        foreach (DB::table('model_has_permissions')->where('permission_id', $from)->get() as $holder) {
            $same = fn ($q) => $q->where('model_id', $holder->model_id)->where('model_type', $holder->model_type)
                ->when($hasCompany, fn ($q) => $q->where('company_id', $holder->company_id));
            if (! $same(DB::table('model_has_permissions'))->whereIn('permission_id', $crmKeys)->exists()
                || $same(DB::table('model_has_permissions'))->where('permission_id', $to)->exists()) {
                continue;
            }
            $row = ['permission_id' => $to, 'model_type' => $holder->model_type, 'model_id' => $holder->model_id];
            if ($hasCompany) {
                $row['company_id'] = $holder->company_id;
            }
            DB::table('model_has_permissions')->insert($row);
            $givenPeople++;
        }

        Log::info('CRM export: crm.export kept for those who could already export CRM lists', ['roles' => $givenRoles, 'people' => $givenPeople]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // ⓘ ফেরত নয় — কোন চাবি এখানে দেওয়া আর কোনটা পরে হাতে দেওয়া, তা আর আলাদা করা যায় না; মুছলে হাতের দেওয়াও মুছত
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
