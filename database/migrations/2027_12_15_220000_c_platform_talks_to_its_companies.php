<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্ল্যাটফর্ম ↔ কোম্পানি (পরিকল্পনা ধাপ C/D, ১৫ ডিসেম্বর ২০২৬):
 * ঘোষণা (খবর, রক্ষণাবেক্ষণ, নতুন সংস্করণ) — সব কোম্পানির পর্দার মাথায়; সাপোর্ট টিকিট — কোম্পানি লেখে, প্ল্যাটফর্ম উত্তর দেয়;
 * কুপন — কোড দিলে মেয়াদি ছাড়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12)->default('news');      // news · maintenance · release
            $table->string('level', 8)->default('info');      // info · warning · danger
            $table->string('title', 191);
            $table->text('body')->nullable();
            $table->string('version', 24)->nullable();         // release হলে
            $table->foreignId('platform_plan_id')->nullable()->constrained()->nullOnDelete(); // খালি = সবাই
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->index(['starts_at', 'ends_at']);
        });

        Schema::create('platform_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 191);
            $table->string('category', 16)->default('question'); // question · problem · billing · request
            $table->string('priority', 8)->default('normal');    // low · normal · high · urgent
            $table->string('status', 10)->default('open')->index(); // open · answered · waiting · closed
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('first_reply_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_platform')->default(false);
            $table->boolean('internal')->default(false);       // কর্মীদের নিজের নোট — কোম্পানি দেখে না
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('platform_coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('kind', 8);                         // percent · amount
            $table->decimal('value', 14, 2);
            $table->unsignedSmallInteger('months')->default(1);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used')->default(0);
            $table->date('expires_on')->nullable();
            $table->string('note', 191)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_coupons');
        Schema::dropIfExists('platform_ticket_messages');
        Schema::dropIfExists('platform_tickets');
        Schema::dropIfExists('platform_announcements');
    }
};
