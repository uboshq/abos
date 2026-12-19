<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — কর্মীর ব্যক্তিগত ব্লক সময় (পরিকল্পনা §13 সারি ১৩): ডাক্তার, প্রশিক্ষণ, ব্যক্তিগত কাজ।
 * শিফটের বিরতি রোজের নিয়ম; ব্লক একবারের, যেকোনো দিনে, যেকোনো সময়ে। সময় UTC-তে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_professional_blocks')) {
            Schema::create('bw_professional_blocks', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', indexName: 'bwpb_company_fk')->cascadeOnDelete();
                $t->foreignId('professional_id')->constrained('bw_professionals', indexName: 'bwpb_pro_fk')->cascadeOnDelete();
                $t->dateTime('starts_at');
                $t->dateTime('ends_at');
                $t->string('reason', 120);
                $t->foreignId('created_by')->nullable()->constrained('users', indexName: 'bwpb_user_fk')->nullOnDelete();
                $t->uuid('public_id')->unique('bwpb_public_uq');
                $t->timestamps();
                $t->index(['professional_id', 'starts_at'], 'bwpb_pro_start_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_professional_blocks');
    }
};
