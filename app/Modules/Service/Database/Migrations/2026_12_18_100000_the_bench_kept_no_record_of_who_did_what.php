<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ সার্ভিস ম্যানেজমেন্ট S3 — রোগনির্ণয় ও প্রস্তাব (অংশ ৩), কাজের বোর্ড ও SLA (অংশ ৪), টেকনিশিয়ান (অংশ ৫)।
 *
 * ⓘ টেকনিশিয়ান একজন ব্যবহারকারী (users) — আলাদা লগইন নয়; এখানে কেবল দক্ষতা, বেঞ্চ আর চালু/বন্ধ।
 * ⓘ প্রস্তাবের সারি যন্ত্রাংশ বা মজুরি — যন্ত্রাংশ মজুদের পণ্য ধরে (`product_id`), কিন্তু ⛔ এখানে মজুদ কাটে না; কাটবে S4-এ
 *   Inventory দিয়েই। ⓘ প্রস্তাবের সংস্করণ (`quote_version`) — খরচ বাড়লে আবার সম্মতি লাগে, আগের সম্মতি কোন সংস্করণে তা থাকে।
 * ⓘ ধাপের ঘটনা (`svc_job_events`) — প্রতিটা ধাপ বদল আলাদা সারি: TAT, SLA আর টেকনিশিয়ানের মাপকাঠি এখান থেকেই গোনা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('svc_technicians', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->json('skills')->nullable();
            $t->string('bench', 40)->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->char('public_id', 36)->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'user_id'], 'svc_tech_user');
            $t->unique('public_id', 'svc_tech_public');
        });

        Schema::table('svc_job_cards', function (Blueprint $t) {
            $t->foreignId('technician_id')->nullable()->after('status')->constrained('svc_technicians')->nullOnDelete();
            $t->dateTime('stage_since')->nullable()->after('technician_id');
            $t->string('hold_reason', 200)->nullable()->after('stage_since');
            $t->string('outcome', 20)->nullable()->after('hold_reason');

            $t->text('diagnosis')->nullable();
            $t->decimal('diagnosis_fee', 18, 4)->nullable();
            $t->decimal('quote_total', 18, 4)->nullable();
            $t->unsignedSmallInteger('quote_version')->default(0);

            $t->string('consent_state', 12)->nullable();
            $t->unsignedSmallInteger('consent_version')->nullable();
            $t->string('consent_via', 12)->nullable();
            $t->string('consent_note', 300)->nullable();
            $t->dateTime('consent_at')->nullable();
            $t->foreignId('consent_by')->nullable()->constrained('users')->nullOnDelete();

            $t->dateTime('work_started_at')->nullable();
            $t->unsignedInteger('work_minutes')->default(0);
            $t->dateTime('closed_at')->nullable();

            $t->index(['company_id', 'technician_id'], 'svc_job_tech');
        });

        Schema::create('svc_job_quote_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->string('kind', 10);
            $t->foreignId('product_id')->nullable()->constrained('inv_products')->nullOnDelete();
            $t->string('description', 200);
            $t->decimal('qty', 18, 4);
            $t->decimal('unit_price', 18, 4);
            $t->decimal('amount', 18, 4);
            $t->unsignedSmallInteger('line_no');
            $t->timestamps();

            $t->index('job_card_id', 'svc_quote_job');
        });

        Schema::create('svc_job_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->string('from_state', 30)->nullable();
            $t->string('to_state', 30);
            $t->string('note', 300)->nullable();
            $t->unsignedInteger('minutes_in_stage')->nullable();
            $t->foreignId('technician_id')->nullable()->constrained('svc_technicians')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('happened_at');

            $t->index(['job_card_id', 'happened_at'], 'svc_event_job');
            $t->index(['company_id', 'to_state', 'happened_at'], 'svc_event_state');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_events');
        Schema::dropIfExists('svc_job_quote_lines');
        Schema::table('svc_job_cards', function (Blueprint $t) {
            $t->dropIndex('svc_job_tech');
            $t->dropConstrainedForeignId('technician_id');
            $t->dropConstrainedForeignId('consent_by');
            $t->dropColumn(['stage_since', 'hold_reason', 'outcome', 'diagnosis', 'diagnosis_fee', 'quote_total', 'quote_version',
                'consent_state', 'consent_version', 'consent_via', 'consent_note', 'consent_at', 'work_started_at', 'work_minutes', 'closed_at']);
        });
        Schema::dropIfExists('svc_technicians');
    }
};
