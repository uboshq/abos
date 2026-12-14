<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্ল্যাটফর্মের নিজের সেটিং (১৫ ডিসেম্বর ২০২৬, পরিকল্পনা ধাপ C/B):
 * বিলের শেষ তারিখ, মনে করানোর দিন, বকেয়ায় সতর্কতা → স্থগিত, বিক্রেতার পরিচয় (মূসক-৬.৩), ভয়েস সেবাদাতা,
 * আইনি কাগজ (শর্তাবলি, গোপনীয়তা — সংস্করণসহ) আর কে মেনেছে।
 * ⓘ সব সারিতে — কোডে কোনো দাম/দিন/নাম নয় (মালিকের নিয়ম)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->text('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('platform_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24)->index();          // terms | privacy | dpa | sla
            $table->string('version', 24);
            $table->string('title', 191);
            $table->longText('body');
            $table->date('effective_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['kind', 'version']);
        });

        Schema::create('platform_document_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('accepted_at');
            $table->unique(['platform_document_id', 'company_id'], 'pda_doc_company_unique');
        });

        Schema::table('platform_invoices', function (Blueprint $table) {
            $table->unsignedTinyInteger('dunning_level')->default(0)->after('status'); // 0 none · 1 warned · 2 suspended
            $table->decimal('vds', 14, 2)->default(0)->after('paid');                  // উৎসে কাটা মূসক (VDS)
        });

        Schema::table('platform_payments', function (Blueprint $table) {
            $table->string('receipt_no', 24)->nullable()->unique()->after('id');
            $table->decimal('vds', 14, 2)->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('platform_payments', fn (Blueprint $t) => $t->dropColumn(['receipt_no', 'vds']));
        Schema::table('platform_invoices', fn (Blueprint $t) => $t->dropColumn(['dunning_level', 'vds']));
        Schema::dropIfExists('platform_document_acceptances');
        Schema::dropIfExists('platform_documents');
        Schema::dropIfExists('platform_settings');
    }
};
