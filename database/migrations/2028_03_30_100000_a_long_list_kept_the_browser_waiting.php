<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বড় তালিকার ফাইল পেছনে তৈরি হয় — কে কোন তালিকা চাইলেন, কতদূর হলো, ফাইলটা কোথায় ([[ExportDesk]]; ৩০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ `seen_branch_id` আর `all_branches` চাওয়ার মুহূর্তের দেখা — পরে শাখা বদলালেও ফাইলে সেই তালিকাই ওঠে। ⓘ কে কী নামালেন তার স্থায়ী
 *   খাতা আলাদা (`export_log`); এই সারি আর ফাইল সাত দিন পরে মোছে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('export_files')) {
            return;
        }

        Schema::create('export_files', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('seen_branch_id')->nullable();
            $table->boolean('all_branches')->default(true);
            $table->unsignedBigInteger('user_id');
            $table->text('url');
            $table->string('route', 191);
            $table->string('title', 191);
            $table->string('format', 10);
            $table->string('permission', 100)->nullable();
            $table->string('status', 20)->default('waiting');
            $table->string('reason', 30)->nullable();
            $table->unsignedInteger('pages_done')->default(0);
            $table->unsignedInteger('pages_total')->default(0);
            $table->unsignedInteger('row_count')->default(0);
            $table->longText('state')->nullable();
            $table->string('file_name', 191)->nullable();
            $table->string('file_path', 191)->nullable();
            $table->unsignedBigInteger('bytes')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'user_id', 'status'], 'expfile_owner_idx');
            $table->index('created_at', 'expfile_age_idx');
            $table->foreign('company_id', 'expfile_company_fk')->references('id')->on('companies')->cascadeOnDelete();
            $table->foreign('seen_branch_id', 'expfile_branch_fk')->references('id')->on('branches')->nullOnDelete();
            $table->foreign('user_id', 'expfile_user_fk')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_files');
    }
};
