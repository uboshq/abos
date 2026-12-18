<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM ধাপ C4 (১৬ ডিসেম্বর ২০২৬): এক ইনবক্স — SMS, WhatsApp, ইমেইল, ওয়েব-চ্যাট, ফেসবুকের বার্তা এক জায়গায়,
 * আর তৈরি উত্তর। NEXUS-এর crm_conversations ও crm_conversation_messages-এর গড়ন থেকে (nexus-kit/crm)।
 *
 * ⓘ পাঠানো CRM নিজে করে না: SMS যায় ABOS-এর SmsOutbox দিয়ে (ইঞ্জিন একটাই); অন্য মাধ্যমের সংযোগ পরে।
 * ⛔ শাখা: কথোপকথন শাখার — গ্রাহক মেলে শুধু সেই শাখার গ্রাহক-ID-তে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_conversations')) {
            Schema::create('crm_conversations', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcv_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmcv_br_fk')->restrictOnDelete();
                $table->string('channel', 20);
                $table->string('address', 320);
                $table->string('contact_name', 200)->nullable();
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmcv_cus_fk')->nullOnDelete();
                $table->foreignId('ticket_id')->nullable()->constrained('crm_tickets', 'id', 'crmcv_tk_fk')->nullOnDelete();
                $table->foreignId('owner_user_id')->nullable()->constrained('users', 'id', 'crmcv_own_fk')->nullOnDelete();
                $table->string('status', 10)->default('open');
                $table->unsignedInteger('unread')->default(0);
                $table->timestamp('last_in_at')->nullable();
                $table->timestamp('last_message_at')->nullable();
                $table->string('last_text', 300)->nullable();
                $table->timestamp('waiting_since')->nullable();
                $table->timestamp('first_human_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'branch_id', 'channel', 'address'], 'crmcv_addr_ix');
                $table->index(['company_id', 'status', 'waiting_since'], 'crmcv_wait_ix');
            });
        }

        if (! Schema::hasTable('crm_conversation_messages')) {
            Schema::create('crm_conversation_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcvm_co_fk')->cascadeOnDelete();
                $table->foreignId('conversation_id')->constrained('crm_conversations', 'id', 'crmcvm_cv_fk')->cascadeOnDelete();
                $table->string('direction', 4);
                $table->string('kind', 10)->default('text');
                $table->text('body');
                $table->string('subject', 500)->nullable();
                $table->string('external_id', 200)->nullable();
                $table->foreignId('sent_by_user_id')->nullable()->constrained('users', 'id', 'crmcvm_by_fk')->nullOnDelete();
                $table->foreignId('canned_reply_id')->nullable();
                $table->unsignedBigInteger('sms_outbox_id')->nullable();
                $table->string('status', 10)->default('received');
                $table->timestamp('at');
                $table->timestamps();

                $table->unique(['company_id', 'conversation_id', 'external_id'], 'crmcvm_ext_uq');
                $table->index(['conversation_id', 'at'], 'crmcvm_at_ix');
            });
        }

        if (! Schema::hasTable('crm_canned_replies')) {
            Schema::create('crm_canned_replies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcr_co_fk')->cascadeOnDelete();
                $table->string('shortcut', 30);
                $table->string('title', 150);
                $table->text('body');
                $table->string('category', 60)->nullable();
                $table->foreignId('owner_user_id')->nullable()->constrained('users', 'id', 'crmcr_own_fk')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('uses')->default(0);
                $table->timestamps();

                $table->unique(['company_id', 'shortcut'], 'crmcr_short_uq');
            });
        }

        if (! collect(Schema::getForeignKeys('crm_conversation_messages'))->contains(fn (array $fk): bool => ($fk['name'] ?? null) === 'crmcvm_cr_fk')) {
            Schema::table('crm_conversation_messages', function (Blueprint $table) {
                $table->foreign('canned_reply_id', 'crmcvm_cr_fk')->references('id')->on('crm_canned_replies')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_conversation_messages');
        Schema::dropIfExists('crm_canned_replies');
        Schema::dropIfExists('crm_conversations');
    }
};
