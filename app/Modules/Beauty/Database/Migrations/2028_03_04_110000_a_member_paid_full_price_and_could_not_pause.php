<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সদস্যপদের সুবিধা আর স্থগিত (পরিকল্পনা §৭-১০; ১৯ ডিসেম্বর ২০২৬; [[MembershipBenefits]])।
 *
 * - bw_membership_benefit_uses — বিলের কোন সেবার লাইনে সদস্যের ছাড় বা ফ্রি সেশন গেল; ফ্রি সেশন গোনা হয় এখান থেকে
 *   (বাতিল বা মোছা বিলের সারি গোনা নয়)। একটা বুকিং-লাইনে একবারই।
 * - bw_memberships.frozen_until, freeze_days_used — স্থগিত কতদিন পর্যন্ত, আর এই সদস্যপদে মোট কতদিন স্থগিত হল (পরিকল্পনার সীমা পর্যন্ত)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_membership_benefit_uses')) {
            Schema::create('bw_membership_benefit_uses', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwmbu_company_fk')->cascadeOnDelete();
                $t->foreignId('membership_id')->constrained('bw_memberships', 'id', 'bwmbu_membership_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('service_id');
                $t->foreignId('appointment_line_id')->constrained('bw_appointment_lines', 'id', 'bwmbu_line_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('sales_invoice_id')->nullable();
                $t->string('kind', 10);
                $t->decimal('amount_off', 18, 4)->default(0);
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwmbu_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->unique('appointment_line_id', 'bwmbu_line_uq');
                $t->index(['membership_id', 'service_id', 'kind'], 'bwmbu_free_idx');
            });
        }
        if (Schema::hasTable('bw_memberships')) {
            if (! Schema::hasColumn('bw_memberships', 'frozen_until')) {
                Schema::table('bw_memberships', function (Blueprint $t): void {
                    $t->date('frozen_until')->nullable();
                });
            }
            if (! Schema::hasColumn('bw_memberships', 'freeze_days_used')) {
                Schema::table('bw_memberships', function (Blueprint $t): void {
                    $t->unsignedSmallInteger('freeze_days_used')->default(0);
                });
            }
}
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_membership_benefit_uses');
        if (Schema::hasTable('bw_memberships') && Schema::hasColumn('bw_memberships', 'frozen_until')) {
            Schema::table('bw_memberships', function (Blueprint $t): void {
                $t->dropColumn(['frozen_until', 'freeze_days_used']);
            });
        }
    }
};
