<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ফোনের অ্যাপে Google / Microsoft / অফিসের SSO (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬: খোলা লগইনের কাজ, দফা ২;
 * RFC 8252 — ফোনের নিজের browser, অ্যাপের নিজের PKCE; [[SingleSignOn::APP]])।
 *
 *   sso_tickets.app_challenge  অ্যাপের S256 challenge — টিকিট কেবল সেই verifier দিয়ে খোলে; ব্রাউজারের টিকিটে খালি
 *   sso_tickets.device_id      কোন ফোন যাত্রা শুরু করেছিল — অন্য ফোনে টিকিট খোলে না
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sso_tickets', 'app_challenge')) {
            return;
        }

        Schema::table('sso_tickets', function (Blueprint $table): void {
            $table->char('app_challenge', 43)->nullable();
            $table->string('device_id', 64)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('sso_tickets', 'app_challenge')) {
            Schema::table('sso_tickets', function (Blueprint $table): void {
                $table->dropColumn(['app_challenge', 'device_id']);
            });
        }
    }
};
