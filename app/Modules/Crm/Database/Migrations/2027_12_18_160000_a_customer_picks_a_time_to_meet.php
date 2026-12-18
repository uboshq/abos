<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * বুকিং লিংক (CRM ফাঁক-তালিকা; HubSpot Meetings / Calendly-র মতো)।
 *
 *  - crm_booking_pages: একজন বিক্রয়কর্মীর লিংক — কোন দিন, কয়টা থেকে কয়টা, কত মিনিটের সাক্ষাৎ, মাঝে বিরতি,
 *    কত ঘণ্টা আগে, কত দিন সামনে, দিনে সর্বোচ্চ কয়টা। টোকেন ৪০ অক্ষর (খোলা লিংক, ওয়েব-ফর্মের মতো)।
 *  - crm_bookings: গ্রাহক যে সময় নিলেন — সাথে CRM-এর কাজ (meeting) আর লিড; বাতিলের চাবি কেবল sha256।
 * ⛔ শাখা: লিংক এক শাখার, লিড আর কাজ সেই শাখায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_booking_pages')) {
            Schema::create('crm_booking_pages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmbp_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmbp_br_fk')->restrictOnDelete();
                $table->foreignId('owner_user_id')->constrained('users', 'id', 'crmbp_own_fk')->restrictOnDelete();
                $table->string('title', 150);
                $table->string('token', 40)->unique('crmbp_tok_uq');
                $table->unsignedSmallInteger('duration_minutes')->default(30);
                $table->unsignedSmallInteger('buffer_minutes')->default(0);
                /* ⓘ ০ = রবিবার … ৬ = শনিবার (PHP-এর dayOfWeek) */
                $table->json('weekdays');
                $table->string('day_start', 5);
                $table->string('day_end', 5);
                $table->unsignedSmallInteger('notice_hours')->default(4);
                $table->unsignedSmallInteger('horizon_days')->default(14);
                $table->unsignedSmallInteger('per_day_limit')->default(8);
                $table->string('location', 200)->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmbp_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'owner_user_id'], 'crmbp_owner_idx');
            });
        }

        if (! Schema::hasTable('crm_bookings')) {
            Schema::create('crm_bookings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmbk_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmbk_br_fk')->restrictOnDelete();
                $table->foreignId('page_id')->constrained('crm_booking_pages', 'id', 'crmbk_pg_fk')->cascadeOnDelete();
                $table->foreignId('activity_id')->nullable()->constrained('crm_activities', 'id', 'crmbk_act_fk')->nullOnDelete();
                $table->unsignedBigInteger('lead_id')->nullable();
                $table->string('name', 150);
                $table->string('phone', 20)->nullable();
                $table->string('email', 190)->nullable();
                $table->string('note', 1000)->nullable();
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->string('status', 10)->default('booked');
                $table->string('cancel_token_hash', 64)->unique('crmbk_cancel_uq');
                $table->string('ip_hash', 64)->nullable();
                $table->dateTime('cancelled_at')->nullable();
                $table->timestamps();

                $table->index(['page_id', 'starts_at'], 'crmbk_slot_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_bookings');
        Schema::dropIfExists('crm_booking_pages');
    }
};
