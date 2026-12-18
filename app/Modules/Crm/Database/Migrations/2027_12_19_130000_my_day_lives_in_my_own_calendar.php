<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "আমার দিন" নিজের Google বা Outlook ক্যালেন্ডারে, দুই দিকে (CRM ফাঁক-তালিকা: ক্যালেন্ডারের মিল, ১৯ ডিসেম্বর ২০২৬)।
 *
 *  - crm_calendar_links: একজনের এক মাধ্যমের জোড়া — টোকেন এনক্রিপ্ট করা (credentials), শেষ মিল আর শেষ টানা।
 *  - crm_calendar_events: কোন কাজ কোন ক্যালেন্ডার-ঘটনা, আর শেষ যা পাঠানো হয়েছিল তার ছাপ (একই জিনিস দুবার পাঠানো হয় না)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_calendar_links')) {
            Schema::create('crm_calendar_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcl_co_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmcl_user_fk')->cascadeOnDelete();
                $table->string('provider', 16);
                $table->string('calendar_id', 255)->default('primary');
                $table->text('credentials')->nullable();
                $table->boolean('enabled')->default(true);
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamp('last_pulled_at')->nullable();
                $table->string('last_error', 500)->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'user_id', 'provider'], 'crmcl_user_uq');
            });
        }

        if (! Schema::hasTable('crm_calendar_events')) {
            Schema::create('crm_calendar_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmce_co_fk')->cascadeOnDelete();
                $table->foreignId('link_id')->constrained('crm_calendar_links', 'id', 'crmce_link_fk')->cascadeOnDelete();
                $table->foreignId('activity_id')->constrained('crm_activities', 'id', 'crmce_act_fk')->cascadeOnDelete();
                $table->string('external_id', 255);
                $table->char('pushed_hash', 64)->nullable();
                $table->timestamps();
                $table->unique(['link_id', 'activity_id'], 'crmce_act_uq');
                $table->index(['link_id', 'external_id'], 'crmce_ext_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_calendar_events');
        Schema::dropIfExists('crm_calendar_links');
    }
};
