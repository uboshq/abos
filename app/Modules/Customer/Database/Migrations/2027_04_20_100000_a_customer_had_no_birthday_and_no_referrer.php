<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ Retail-এর লয়্যালটি (১৮ ডিসেম্বর ২০২৬) — জন্মদিনের উপহার আর রেফারেল।
 * ⓘ জন্মতারিখ ঐচ্ছিক (দিলে জন্মদিনের অফার খোলে); কে নিয়ে এলেন = আরেক ক্রেতা (একই কোম্পানির), ঐচ্ছিক।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('customers', 'birth_date')) {
            return;
        }
        Schema::table('customers', function (Blueprint $t): void {
            $t->date('birth_date')->nullable();
            $t->foreignId('referred_by_id')->nullable()->constrained('customers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('customers', 'birth_date')) {
            return;
        }
        Schema::table('customers', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('referred_by_id');
            $t->dropColumn('birth_date');
        });
    }
};
