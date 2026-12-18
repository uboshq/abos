<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — এক সেবা দুজনে মিলে করলে কার কত ভাগ (Service Mgt-এর কমিশন ইঞ্জিন এটাই পড়ে)।
 * ⓘ সারি না থাকলে লাইনের professional_id-ই ১০০% ([[AppointmentLine::shares()]])।
 * ⓘ share_percent দশমিক (৫,২) — টাকা নয়, তবু float নয়; যোগফল ১০০ কি না দেখে [[AppointmentLine::setShares()]]।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_appointment_line_staff')) {
            Schema::create('bw_appointment_line_staff', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('appointment_line_id')->constrained('bw_appointment_lines')->cascadeOnDelete();
                $t->foreignId('professional_id')->constrained('bw_professionals')->cascadeOnDelete();
                $t->string('role', 20)->default('main');
                $t->decimal('share_percent', 5, 2);
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['appointment_line_id', 'professional_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_appointment_line_staff');
    }
};
