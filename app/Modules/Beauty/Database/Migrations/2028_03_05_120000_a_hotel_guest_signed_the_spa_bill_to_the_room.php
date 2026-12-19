<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ হোটেলের স্পা — বিল রুমে যায় (পরিকল্পনার সারি 95; CO, 19 Dec 2026; [[\App\Modules\Beauty\Pms\RoomCharges]])।
 *
 * - bw_pms_links — কোন বিউটি শাখা কোন হোটেলের PMS-এ রুমের চার্জ পাঠায়: চালু/বন্ধ (ডিফল্ট বন্ধ), ড্রাইভার (হাতে মেলানো বা HTTP),
 *   হোটেলের গ্রাহক (পাওনা যার নামে), ঠিকানা, গোপন চাবি, আর PMS-এর ফিরতি খবরের দরজার টোকেন। শাখাপ্রতি একটা।
 * - bw_room_charges — কোন বিউটি বিল কোন রুমে গেল (রুম, অতিথি), PMS-এ পাঠানোর অবস্থা, চেষ্টা, ভুল আর PMS-এর নম্বর; চাবি একবারই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_pms_links')) {
            Schema::create('bw_pms_links', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwpms_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwpms_branch_fk')->cascadeOnDelete();
                $t->boolean('enabled')->default(false);
                $t->string('driver', 16)->default('manual');
                $t->foreignId('hotel_customer_id')->nullable()->constrained('customers', 'id', 'bwpms_customer_fk')->restrictOnDelete();
                $t->string('endpoint', 255)->nullable();
                $t->text('secret')->nullable();
                $t->string('callback_token', 40)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwpms_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->unique(['company_id', 'branch_id'], 'bwpms_branch_uq');
                $t->unique('callback_token', 'bwpms_token_uq');
            });
        }
        if (! Schema::hasTable('bw_room_charges')) {
            Schema::create('bw_room_charges', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwrc_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwrc_branch_fk')->cascadeOnDelete();
                $t->foreignId('pms_link_id')->constrained('bw_pms_links', 'id', 'bwrc_link_fk')->restrictOnDelete();
                $t->unsignedBigInteger('sales_invoice_id');
                $t->unsignedBigInteger('appointment_id')->nullable();
                $t->string('room_no', 20);
                $t->string('guest_name', 120);
                $t->decimal('amount', 18, 4)->nullable();
                $t->string('state', 16)->default('held');
                $t->unsignedInteger('attempts')->default(0);
                $t->string('last_error', 255)->nullable();
                $t->string('pms_ref', 80)->nullable();
                $t->string('idem_key', 80);
                $t->timestamp('sent_at')->nullable();
                $t->timestamp('settled_at')->nullable();
                $t->foreignId('settled_by')->nullable()->constrained('users', 'id', 'bwrc_settler_fk')->nullOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwrc_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->unique('sales_invoice_id', 'bwrc_invoice_uq');
                $t->unique('idem_key', 'bwrc_key_uq');
                $t->index(['company_id', 'branch_id', 'state'], 'bwrc_state_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_room_charges');
        Schema::dropIfExists('bw_pms_links');
    }
};
