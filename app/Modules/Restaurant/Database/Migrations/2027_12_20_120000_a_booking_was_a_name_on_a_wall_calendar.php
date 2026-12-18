<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ টেবিল বুকিং (মালিক, ১৭ ডিসেম্বর ২০২৬; [[TableBookings]])।
 * ⓘ অবস্থা: booked → seated (অর্ডার খোলে) / no_show / cancelled। টেবিল ফাঁকা = এখনো টেবিল দেওয়া হয়নি।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rest_bookings')) {
            Schema::create('rest_bookings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('table_id')->nullable()->constrained('rest_tables')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('guest_name', 80);
                $table->string('guest_phone', 30);
                $table->unsignedSmallInteger('party_size')->default(2);
                $table->dateTime('starts_at');
                $table->unsignedSmallInteger('minutes')->default(90);
                $table->string('status', 10)->default('booked');
                $table->string('note', 300)->nullable();
                $table->foreignId('order_id')->nullable()->constrained('rest_orders')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'branch_id', 'starts_at'], 'rest_bookings_when_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_bookings');
    }
};
