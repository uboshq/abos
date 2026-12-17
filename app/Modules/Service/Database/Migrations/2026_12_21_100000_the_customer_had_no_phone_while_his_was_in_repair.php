<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ S6 (মালিকের OK, ১৭ ডিসেম্বর ২০২৬) ধাপ ১ — লোনার যন্ত্র আর যন্ত্র আনা-নেওয়া (পরিকল্পনার অংশ ১৪)।
 * ⓘ লোনার = দোকানের নিজের যন্ত্র, মেরামতের সময় গ্রাহককে ধার; কে কবে নিল, কবে ফেরাল — একটা খাতায়।
 * ⓘ আনা-নেওয়া = বাসা/অফিস থেকে যন্ত্র আনা (pickup) আর ফেরত দিয়ে আসা (drop); খরচ থাকলে বিলে সেবা পণ্য হয়ে যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_loaners')) {
            Schema::create('svc_loaners', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->string('name', 160);
                $t->string('imei', 40)->nullable();
                $t->string('condition_note', 300)->nullable();
                $t->string('status', 20)->default('available');
                $t->decimal('deposit_amount', 18, 4)->default(0);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'status']);
            });
        }

        if (! Schema::hasTable('svc_loaner_issues')) {
            Schema::create('svc_loaner_issues', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('loaner_id')->constrained('svc_loaners')->cascadeOnDelete();
                $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
                $t->dateTime('issued_at');
                $t->decimal('deposit_amount', 18, 4)->default(0);
                $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
                $t->dateTime('returned_at')->nullable();
                $t->string('return_note', 300)->nullable();
                $t->boolean('damaged')->default(false);
                $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->index(['job_card_id', 'returned_at']);
            });
        }

        if (! Schema::hasTable('svc_job_trips')) {
            Schema::create('svc_job_trips', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
                $t->string('kind', 10);
                $t->text('address');
                $t->string('contact_phone', 30)->nullable();
                $t->date('scheduled_on');
                $t->string('slot', 40)->nullable();
                $t->string('rider', 120)->nullable();
                $t->string('state', 20)->default('planned');
                $t->decimal('fee', 18, 4)->default(0);
                $t->string('note', 300)->nullable();
                $t->dateTime('done_at')->nullable();
                $t->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'scheduled_on', 'state']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_trips');
        Schema::dropIfExists('svc_loaner_issues');
        Schema::dropIfExists('svc_loaners');
    }
};
