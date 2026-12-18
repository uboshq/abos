<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM দ্বিতীয় ফাঁক ৩ (২০ ডিসেম্বর ২০২৬): ওয়েবসাইটের লাইভ চ্যাট (HubSpot chat, Zoho SalesIQ, SF Messaging) — একটা উইজেট
 * এক ওয়েবসাইটের জন্য, এক শাখায় নামে; বার্তা ইনবক্সের 'chat' মাধ্যমে ([[LiveChat]], [[Inbox]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_chat_widgets')) {
            Schema::create('crm_chat_widgets', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcw_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmcw_br_fk')->restrictOnDelete();
                $table->string('name', 120);
                $table->char('token', 40)->unique('crmcw_tok_uq');
                /* ⓘ যে সাইটগুলোতে বসানো যায় — প্রতি লাইনে একটা origin (https://shop.example.com) */
                $table->text('origins');
                $table->string('greeting', 500)->nullable();
                /* ⓘ এক ঘণ্টায় সব দর্শক মিলে সর্বোচ্চ কয়টা বার্তা — বাজে বার্তার বন্যা আটকাতে */
                $table->unsignedSmallInteger('hourly_cap')->default(300);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmcw_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'is_active'], 'crmcw_co_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_chat_widgets');
    }
};
