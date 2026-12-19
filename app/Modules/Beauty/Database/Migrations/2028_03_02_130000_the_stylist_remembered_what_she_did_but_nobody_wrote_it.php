<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — সেবার পরের নোট (abos-64, B3): কর্মী মনে রাখতেন কী করলেন, কোথাও লেখা থাকত না; পরের বার অন্য কর্মী আবার শুরু থেকে।
 * ⓘ লাইনে নোট, কে আর কখন; ছবি আলাদা — সংযুক্তিতে (AttachmentEngine, private disk), এখানে নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_appointment_lines', 'after_note')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->string('after_note', 1000)->nullable();
            });
        }
        if (! Schema::hasColumn('bw_appointment_lines', 'after_note_by')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->unsignedBigInteger('after_note_by')->nullable();
            });
        }
        if (! Schema::hasColumn('bw_appointment_lines', 'after_note_at')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->timestamp('after_note_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('bw_appointment_lines', function (Blueprint $t): void {
            if (Schema::hasColumn('bw_appointment_lines', 'after_note')) {
                $t->dropColumn(['after_note', 'after_note_by', 'after_note_at']);
            }
        });
    }
};
