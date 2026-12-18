<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৯ — সম্ভাব্য দ্বিগুণ গ্রাহক/কন্টাক্টের রিপোর্ট ([[PossibleDuplicates]])।
 * ⓘ কোনো কিছু নিজে এক হয় না; এই টেবিলে শুধু "এরা আলাদা" বলা জোড়া থাকে, যাতে আর না আসে। জোড়া সবসময় একই শাখার।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_not_duplicates')) {
            Schema::create('crm_not_duplicates', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmnd_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'crmnd_br_fk')->nullOnDelete();
                $table->string('kind', 10);
                $table->unsignedBigInteger('first_id');
                $table->unsignedBigInteger('second_id');
                $table->foreignId('dismissed_by')->nullable()->constrained('users', 'id', 'crmnd_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'kind', 'first_id', 'second_id'], 'crmnd_pair_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_not_duplicates');
    }
};
