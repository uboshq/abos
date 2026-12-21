<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⛔ এক সফটওয়্যার, এক চুক্তির খাতা (CO, ১৭ ডিসেম্বর ২০২৬): চুক্তি থাকে Service-এর `svc_contracts`-এ ([[Contract]])।
 * C3+-এ CRM নিজের `crm_service_contracts` বানিয়েছিল, সেটা দ্বিতীয় খাতা ছিল, তাই এখানে সরানো হল।
 *
 * CRM-এর কাছে থাকে কেবল Service-এ যা নেই:
 *  - অগ্রাধিকার ধরে চুক্তির ঘণ্টা (`crm_contract_sla`),
 *  - চুক্তিতে কটা অভিযোগ চলবে, আর নবায়নের কাজ খোলা হয়েছে কি না (`crm_contract_terms`, নতুন),
 *  - অভিযোগটা চুক্তিতে পড়ে কি না, সেই সিদ্ধান্ত (`crm_ticket_entitlements`)।
 *
 * ⛔ পুরনো খাতায় কোনো সারি থাকলে মাইগ্রেশন থামে; কিছু চুপচাপ মোছে না।
 * ⓘ `contract_id` বিদেশি চাবি নয়, শুধু সংখ্যা আর সূচি: Service বন্ধ বা না থাকলেও CRM-এর টেবিল দাঁড়ায় (CO-র শর্ত)।
 */
return new class extends Migration
{
    public function up(): void
    {
        /* ⓘ সরাসরি পড়ে দেখা — Schema::hasTable() MySQL-এ সাময়িক টেবিল দেখে না; আসল টেবিলে উত্তর একই (rt21v2) */
        try {
            $oldBookHasRows = DB::table('crm_service_contracts')->exists();
        } catch (\Illuminate\Database\QueryException) {
            $oldBookHasRows = false; // টেবিলই নেই
        }
        if ($oldBookHasRows) {
            throw new RuntimeException('crm_service_contracts still has contracts — move them to svc_contracts by hand before this step.');
        }

        /* ⓘ CO-র মাইগ্রেশন-রিভিউ ৩ — মাঝপথে ভাঙলে আবার চালানো যায়: চাবি থাকলে তবেই মোছা */
        $hasFk = fn (string $table, string $name): bool => Schema::hasTable($table)
            && collect(Schema::getForeignKeys($table))->contains(fn (array $fk): bool => ($fk['name'] ?? null) === $name);
        if ($hasFk('crm_contract_sla', 'crmcsl_c_fk')) {
            Schema::table('crm_contract_sla', function (Blueprint $table) {
                $table->dropForeign('crmcsl_c_fk');
            });
        }
        if ($hasFk('crm_ticket_entitlements', 'crmte2_c_fk')) {
            Schema::table('crm_ticket_entitlements', function (Blueprint $table) {
                $table->dropForeign('crmte2_c_fk'); // ⓘ সূচিটা থাকে (MySQL বিদেশি চাবির সাথে সূচি মোছে না)
            });
        }
        Schema::dropIfExists('crm_service_contracts');

        if (! Schema::hasTable('crm_contract_terms')) {
            Schema::create('crm_contract_terms', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmct_co_fk')->cascadeOnDelete();
                $table->unsignedBigInteger('contract_id');
                $table->unsignedInteger('tickets_limit')->nullable();
                $table->foreignId('owner_user_id')->nullable()->constrained('users', 'id', 'crmct_own_fk')->nullOnDelete();
                $table->timestamp('renewal_told_at')->nullable();
                $table->foreignId('renewal_activity_id')->nullable()->constrained('crm_activities', 'id', 'crmct_act_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique('contract_id', 'crmct_c_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_contract_terms');
        /* ⓘ ফেরার পথে দ্বিতীয় খাতা আবার বানানো হয় না — সেটাই তো ভুল ছিল */
    }
};
