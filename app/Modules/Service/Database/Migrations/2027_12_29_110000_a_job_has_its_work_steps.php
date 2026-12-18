<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৭১ — কাজের ধাপের তালিকা (Salesforce Field Service-এর "work plan / work steps", ServiceTitan-এর "tasks"):
 *   প্রতিটা জবে করণীয় ধাপ, কে কবে শেষ করল। খোলা ধাপ থাকলে "মেরামত হয়েছে" বলে প্রস্তুত করা যায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_job_steps')) {
            return;
        }
        Schema::create('svc_job_steps', function (Blueprint $t) {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->string('title', 120);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamp('done_at')->nullable();
            $t->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['job_card_id', 'position'], 'svc_job_step_job');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_steps');
    }
};
