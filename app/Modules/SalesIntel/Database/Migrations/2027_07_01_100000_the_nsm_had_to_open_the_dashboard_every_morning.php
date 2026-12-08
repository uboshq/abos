<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ রোজ সকালের সারাংশ ইমেইল — পরিকল্পনার গ-১০ (নমুনা v6: "রোজ সকালে ইমেইলে সারাংশ"; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * - `si_morning_mails`  কাকে কোন দিনের সারাংশ গেছে — দিন + মানুষ একবারই (শিডিউল বারবার চললেও দুটো মেইল নয়)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('si_morning_mails', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_member_id')->constrained('si_team_members')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('for_date');
            $table->timestamps();

            $table->unique(['company_id', 'team_member_id', 'for_date'], 'si_morning_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_morning_mails');
    }
};
