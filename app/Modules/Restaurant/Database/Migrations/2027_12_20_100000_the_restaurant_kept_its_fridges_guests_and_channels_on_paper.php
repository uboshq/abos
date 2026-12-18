<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ রেস্টুরেন্টের "শীঘ্রই আসছে" চারটা খাতা আসল হলো (মালিক, ১৭ ডিসেম্বর ২০২৬):
 *   যন্ত্রপাতি (সার্ভিস কবে), স্বাস্থ্যবিধির রোজকার মাপ (HACCP), অতিথির পছন্দ/অ্যালার্জি, অনলাইন অর্ডারের চ্যানেল।
 * ⛔ টাকার ঘর নেই — বিক্রি, ছাড়, কমিশনের হিসাব আগের ইঞ্জিনে; এখানে কেবল খাতা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rest_equipment')) {
            Schema::create('rest_equipment', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->string('name', 160);
                $t->string('code', 40)->nullable();
                $t->string('location', 120)->nullable();
                $t->date('bought_on')->nullable();
                $t->unsignedSmallInteger('service_every_days')->nullable();
                $t->date('last_serviced_on')->nullable();
                $t->string('status', 20);
                $t->string('note', 300)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->index(['company_id', 'status']);
            });
        }

        if (! Schema::hasTable('rest_hygiene_checks')) {
            Schema::create('rest_hygiene_checks', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->dateTime('checked_at');
                $t->string('area', 20);
                $t->string('spot', 120)->nullable();
                $t->decimal('reading', 6, 1)->nullable();
                $t->boolean('passed');
                $t->string('action_taken', 300)->nullable();
                $t->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->index(['company_id', 'checked_at']);
            });
        }

        if (! Schema::hasTable('rest_guest_profiles')) {
            Schema::create('rest_guest_profiles', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id');
                $t->string('diet', 20)->nullable();
                $t->string('allergies', 300)->nullable();
                $t->string('likes', 300)->nullable();
                $t->string('seating', 120)->nullable();
                $t->string('note', 500)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->unique(['company_id', 'customer_id']);
            });
        }

        if (! Schema::hasTable('rest_online_channels')) {
            Schema::create('rest_online_channels', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('kind', 20);
                $t->string('name', 120);
                $t->string('store_ref', 80)->nullable();
                $t->decimal('commission_pct', 5, 2)->default(0);
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->unsignedSmallInteger('prep_minutes')->nullable();
                $t->boolean('is_active')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_online_channels');
        Schema::dropIfExists('rest_guest_profiles');
        Schema::dropIfExists('rest_hygiene_checks');
        Schema::dropIfExists('rest_equipment');
    }
};
