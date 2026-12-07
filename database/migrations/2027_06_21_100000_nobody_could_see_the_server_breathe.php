<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ The server dashboard (owner, 7 Dec 2026) — what the server watch reads, and who looked.
 *
 * ── srv_readings ───────────────────────────────────────────────────────────────────
 * One row per thing read per run (every five minutes): a number, or a fact with its verdict, or "this host does not give
 * this" with the reason. The newest run per host is the screen's "now"; the numbers of earlier runs are the charts.
 * ⓘ No company: a disk or a CPU belongs to a machine, not to a company's books. Who may see which host is decided by
 *   [[ServerAccess]], not by a column here.
 * ⓘ Machine-written and never edited, so not audited (EveryChangeableRowRemembersWhoChangedItTest::EXEMPT).
 * ⓘ Trimmed by the collector: facts after 2 days, numbers after 31 days.
 *
 * ── srv_views ──────────────────────────────────────────────────────────────────────
 * ⛔ Every look at the screen (owner: "প্রতিটা দেখা লগে থাকে") — who, as what (platform admin, super admin, the owner), which
 * host, from where. It fills "এই পর্দা কে দেখেছে". Written once, never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('srv_readings', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->nullable()->unique();
            $table->string('host', 40);
            $table->string('key', 60);
            $table->string('subject', 190)->default('');
            $table->decimal('value', 24, 4)->nullable();
            $table->string('unit', 12)->nullable();
            $table->string('state', 12);
            $table->string('reason', 60)->nullable();
            $table->json('detail')->nullable();
            $table->timestamp('taken_at');

            $table->index(['host', 'key', 'subject', 'taken_at'], 'srv_readings_series');
            $table->index(['host', 'taken_at'], 'srv_readings_run');
        });

        Schema::create('srv_views', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->nullable()->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('as_level', 16);
            $table->string('host', 40)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('viewed_at');

            $table->index(['company_id', 'viewed_at'], 'srv_views_company');
            $table->index(['user_id', 'viewed_at'], 'srv_views_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('srv_views');
        Schema::dropIfExists('srv_readings');
    }
};
