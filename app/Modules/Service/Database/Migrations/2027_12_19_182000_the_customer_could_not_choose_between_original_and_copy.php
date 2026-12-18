<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৬২ — কোটেশনে বিকল্প (আসল/কপি যন্ত্রাংশ ইত্যাদি; ServiceM8-এর "quote options")। ⓘ বিকল্প নম্বর ছাড়া সারি সবসময়;
 *   নম্বর থাকা সারি সেই বিকল্পের। গ্রাহক "হ্যাঁ"-র সাথে একটা বাছেন, বাকিগুলো মুছে যায় ([[JobWorkflow::consent()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_quote_lines', 'option_no')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->unsignedTinyInteger('option_no')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_quote_lines', 'option_no')) {
            return;
        }
        Schema::table('svc_job_quote_lines', function (Blueprint $table) {
            $table->dropColumn('option_no');
        });
    }
};
