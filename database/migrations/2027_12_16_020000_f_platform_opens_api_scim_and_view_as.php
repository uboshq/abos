<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্ল্যাটফর্ম, ধাপ চ (১৬ ডিসেম্বর ২০২৬) — কোম্পানির নিজের API চাবি আর webhook, SCIM (একই চাবি, `scim` অধিকারে),
 * আর সাপোর্টের "কোম্পানির চোখে দেখা" — কোম্পানির সুপার অ্যাডমিনের সম্মতি, মেয়াদ সহ।
 *
 * ⛔ চাবির আসল লেখা কখনো রাখা হয় না — কেবল sha256; webhook-এর গোপন কথা encrypted।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_api_keys', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('prefix', 16);
            $t->string('token_hash', 64)->unique();
            $t->json('scopes');
            $t->unsignedInteger('per_minute')->default(60);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'revoked_at']);
        });

        Schema::create('company_webhooks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('url', 500);
            $t->text('secret');
            $t->json('events');
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('fails')->default(0);
            $t->unsignedSmallInteger('last_status')->nullable();
            $t->timestamp('last_sent_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('company_webhook_sends', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_webhook_id')->constrained()->cascadeOnDelete();
            $t->string('event', 60);
            $t->string('delivery', 40)->unique();
            $t->unsignedSmallInteger('status')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('error', 500)->nullable();
            $t->timestamps();
            $t->index(['company_webhook_id', 'created_at']);
        });

        Schema::create('platform_view_grants', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asked_by')->constrained('users')->cascadeOnDelete();
            $t->string('reason', 500);
            $t->unsignedTinyInteger('hours')->default(2);
            $t->string('status', 12)->default('asked'); // asked|granted|refused|ended
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_view_grants');
        Schema::dropIfExists('company_webhook_sends');
        Schema::dropIfExists('company_webhooks');
        Schema::dropIfExists('company_api_keys');
    }
};
