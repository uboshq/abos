<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * সেলস ইন্টেলিজেন্সের মাস্টার তালিকা — ধাপ ২ (পরিকল্পনা §৩, মালিক ২৮ নভেম্বর ও ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা ছিল: ডিস্ট্রিবিউটরের রিপোর্ট আসত হোয়াটসঅ্যাপে আর Excel-এ — কোন এলাকা, কোন SR, কোন দোকান, তার
 * কোনো খাতা ছিল না, তাই "ঢাকা বিভাগে কত" প্রশ্নের উত্তর হাতে যোগ করে দিতে হত।
 *
 * ── পাঁচটা তালিকা ─────────────────────────────────────────────────────
 * - `si_geo_units`     — বিভাগ → অঞ্চল → এলাকা → টেরিটরি, একটাই গাছ (নিজের দিকে `parent_id`)।
 * - `si_team_members`  — বিক্রয় দল: SR → AM → RSM → DSM/DDSM → NSM → GM → CEO, কার অধীনে কে।
 * - `si_distributors`  — ডিস্ট্রিবিউটর, টেরিটরিতে বাঁধা; ABOS-সংযোগ আছে কি না; শুরুর বকেয়া আর বাকির সীমা।
 * - `si_routes`        — রুট: কোন ডিস্ট্রিবিউটরের, কোন SR-এর, সপ্তাহের কোন দিন।
 * - `si_outlets`       — দোকান: কোন ডিস্ট্রিবিউটরের, কোন রুটে, রুটে কত নম্বরে।
 *
 * ⓘ পণ্য আলাদা তালিকা নয় — ABOS-এর পণ্যই ([[products]])।
 * ⓘ টাকা `decimal(18,4)` — পুরো ERP-এর মাপ (Money::SCALE = 4); পর্দায় দুই ঘর দেখায়।
 * ⛔ মুছলে cascade নয়: যে টেরিটরিতে ডিস্ট্রিবিউটর আছে, যে ডিস্ট্রিবিউটরের দোকান আছে — সেটা মোছা যায় না
 *    (`restrictOnDelete`); বন্ধ করা যায় (`is_active`), আর soft delete।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('si_geo_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->foreignId('parent_id')->nullable()->constrained('si_geo_units')->restrictOnDelete();
            // division · region · area · territory
            $table->string('level', 12);
            $table->string('code', 20);
            $table->string('name_bn')->nullable();
            $table->string('name_en')->nullable();
            $table->foreignId('manager_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'level', 'parent_id']);
        });

        Schema::create('si_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            // ⓘ লগইন না থাকা SR-ও তালিকায় থাকে — তাঁর এন্ট্রি ডিস্ট্রিবিউটর বা অফিস দেয়
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('phone', 20)->nullable();
            // sr · am · rsm · dsm · ddsm · nsm · gm · ceo
            $table->string('position', 8);
            $table->foreignId('reports_to_id')->nullable()->constrained('si_team_members')->restrictOnDelete();
            $table->foreignId('geo_unit_id')->nullable()->constrained('si_geo_units')->restrictOnDelete();
            $table->date('joined_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->unique(['company_id', 'user_id']);
            $table->index(['company_id', 'position']);
        });

        Schema::create('si_distributors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('code', 20);
            $table->string('name');
            $table->string('owner_name')->nullable();
            $table->string('phone', 20)->nullable();
            $table->text('address')->nullable();
            $table->foreignId('territory_id')->constrained('si_geo_units')->restrictOnDelete();
            // ⓘ ডিস্ট্রিবিউটর নিজে ABOS চালালে তার প্রাইমারি/সেকেন্ডারি/আদায় নিজে আসে (পরিকল্পনা §১০)
            $table->boolean('abos_linked')->default(false);
            $table->string('abos_link_ref', 64)->nullable();
            $table->decimal('opening_due', 18, 4)->default(0);
            // ⓘ null = সীমা বসানো নেই (শূন্য মানে "এক টাকাও বাকি নয়" — দুটো আলাদা কথা)
            $table->decimal('credit_limit', 18, 4)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'territory_id']);
        });

        Schema::create('si_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->foreignId('distributor_id')->constrained('si_distributors')->restrictOnDelete();
            $table->foreignId('sr_member_id')->nullable()->constrained('si_team_members')->nullOnDelete();
            $table->string('code', 20);
            $table->string('name');
            // ISO-8601 সপ্তাহের দিন: 1 = সোমবার … 7 = রবিবার; null = নির্দিষ্ট দিন নেই
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'distributor_id']);
        });

        Schema::create('si_outlets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('code', 20);
            $table->string('name');
            $table->string('keeper_name')->nullable();
            $table->string('phone', 20)->nullable();
            // grocery · supershop · pharmacy · wholesale · other
            $table->string('kind', 12)->default('grocery');
            $table->text('address')->nullable();
            $table->foreignId('distributor_id')->constrained('si_distributors')->restrictOnDelete();
            $table->foreignId('route_id')->nullable()->constrained('si_routes')->nullOnDelete();
            $table->unsignedSmallInteger('route_sequence')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'distributor_id']);
            $table->index(['company_id', 'route_id', 'route_sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_outlets');
        Schema::dropIfExists('si_routes');
        Schema::dropIfExists('si_distributors');
        Schema::dropIfExists('si_team_members');
        Schema::dropIfExists('si_geo_units');
    }
};
