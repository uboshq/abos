<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ কাউন্টার ও শিফট — POS পরিকল্পনার ধাপ ২ (মালিক, ৪ ডিসেম্বর ২০২৬; abos-82)।
 *
 * ── ⛔ কী ভাঙা ছিল ──────────────────────────────────────────────────────
 * ড্রয়ার খুলত কেবল খোলার মানুষের মুখের কথায়: "হাতে ২,০০০ আছে" লিখলেই হত। কে টাকাটা হাতে দিলেন তার সাক্ষী নেই,
 * গোনার সময় খাতার অঙ্ক চোখের সামনে (তাই "মিলিয়ে" লেখা যেত), দিনের মাঝে ড্রয়ার থেকে টাকা তোলার (pickup) কাগজ নেই,
 * আর বন্ধ শিফটেও পরে লেখা চলত।
 *
 * ⭐ এখন:
 * - `pos_counter_pins` — কাউন্টারের নিজের পিন (পাসওয়ার্ড নয়): টাকা হাতে দেওয়া, তোলা, অনুমোদন — সামনে দাঁড়িয়ে চার-ছয় অঙ্কে।
 *   ⓘ পিন কেবল হ্যাশ; ভুল পাঁচবারে ১৫ মিনিটের তালা।
 * - শিফটে: খোলা আর বন্ধের গণনা (নোট ধরে, না-দেখে — `CashCount`), কে টাকা হাতে দিলেন (পিনে), Z-এর সময় (তারপর আর লেখা নয়),
 *   কয়বার X দেখা হলো।
 * - `sal_shift_movements` — শিফটের মাঝে ড্রয়ার থেকে টাকা তোলা (সেফে/মূল ক্যাশে) আর দিনশেষে ব্যাংকে জমা; প্রতিটা একটা
 *   পাকা কন্ট্রা ভাউচার, দ্বিতীয় জনের পিনে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_counter_pins', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('pin_hash');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('set_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'user_id'], 'uq_pos_pin_one_per_person');
        });

        Schema::table('sal_counter_shifts', function (Blueprint $table): void {
            // ⓘ কে ড্রয়ারের টাকা হাতে দিলেন — তাঁর পিনে, খোলার মানুষ নিজে নন
            $table->foreignId('handed_by')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            // ⓘ না-দেখে গোনা — নোট ধরে; খাতার সাথে না মিললে নগদ গণনার কাগজ (দ্বিতীয় জনের সইয়ে কম-বেশির জাবেদা)
            $table->foreignId('opening_count_id')->nullable()->after('opening_counted')->constrained('cash_counts')->nullOnDelete();
            $table->foreignId('closing_count_id')->nullable()->after('closing_counted')->constrained('cash_counts')->nullOnDelete();
            $table->decimal('opening_expected', 18, 4)->nullable()->after('opening_counted');
            $table->decimal('closing_expected', 18, 4)->nullable()->after('closing_counted');
            // ⓘ Z — শিফটের শেষ কাগজ; এর পরে এই শিফটে আর কিছু লেখা যায় না
            $table->timestamp('z_at')->nullable()->after('closed_at');
            $table->unsignedInteger('x_count')->default(0)->after('z_at');
        });

        Schema::create('sal_shift_movements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('counter_shift_id')->constrained('sal_counter_shifts')->restrictOnDelete();
            // pickup (ড্রয়ার → সেফ/মূল ক্যাশ, শিফট চলাকালীন) · bank_deposit (ড্রয়ার → ব্যাংক)
            $table->string('kind', 16);
            $table->decimal('amount', 18, 4);
            $table->foreignId('to_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // ⓘ ব্যাংকের জমা-স্লিপের নম্বর, বা তোলার খামের নম্বর
            $table->string('reference', 64)->nullable();
            // ⓘ দ্বিতীয় জন — পিনে সই করলেন (তোলার সাক্ষী)
            $table->foreignId('witnessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('narration', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['counter_shift_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_shift_movements');

        Schema::table('sal_counter_shifts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('handed_by');
            $table->dropConstrainedForeignId('opening_count_id');
            $table->dropConstrainedForeignId('closing_count_id');
            $table->dropColumn(['opening_expected', 'closing_expected', 'z_at', 'x_count']);
        });

        Schema::dropIfExists('pos_counter_pins');
    }
};
