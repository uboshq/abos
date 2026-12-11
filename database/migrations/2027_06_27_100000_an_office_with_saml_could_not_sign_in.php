<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ অফিসের SSO SAML 2.0-তেও (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬: "SAML 2.0 sign-in for companies" — ADFS, Shibboleth, Okta-র
 * SAML অ্যাপ …)। অফিসের SSO-র একই ঘর, একই বোতাম ([[SsoApp::OIDC]]); কোম্পানি বাছে কোন ভাষায় তার IdP কথা বলে।
 *
 *   sso_apps.protocol         oidc (আগের মতো) · saml
 *   sso_apps.saml_sso_url     IdP-র SSO ঠিকানা (HTTP-Redirect) — https; IdP-র entity ID থাকে `issuer`-এ, জোড়ার issuer-ও সেটাই
 *   sso_apps.saml_cert        IdP-র সই যাচাইয়ের x509 সনদ (PEM বা খালি base64) — ⛔ এটা গোপন নয়, তবু পর্দায় কেবল ছাপ
 *   sso_apps.saml_email_attr  কোন attribute-এ ইমেইল ("email", "http://schemas.xmlsoap.org/…/emailaddress") — খালি হলে NameID
 *   sso_apps.client_id/secret SAML-এ লাগে না, তাই খালি চলে
 *   sso_states.answer         ACS যাচাই করা উত্তর (issuer, subject, email) — ব্রাউজার তারপর নিজের সেশনসহ ফেরার পাতায়
 *   saml_assertions           ⛔ একবারই: প্রতিটা assertion-এর ID, মেয়াদ পর্যন্ত — একই উত্তর আবার পাঠালে ফেরে (replay)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sso_apps', 'protocol')) {
            Schema::table('sso_apps', function (Blueprint $table): void {
                $table->string('protocol', 8)->default('oidc');
                $table->string('saml_sso_url', 500)->nullable();
                $table->text('saml_cert')->nullable();
                $table->string('saml_email_attr', 191)->nullable();
            });

            Schema::table('sso_apps', function (Blueprint $table): void {
                $table->string('client_id', 200)->nullable()->change();
                $table->text('client_secret')->nullable()->change();
            });
        }

        if (! Schema::hasColumn('sso_states', 'answer')) {
            Schema::table('sso_states', function (Blueprint $table): void {
                $table->text('answer')->nullable();
            });
        }

        if (! Schema::hasTable('saml_assertions')) {
            Schema::create('saml_assertions', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('assertion_id', 191);
                // ⓘ assertion-এর নিজের NotOnOrAfter — তার পরে সারিটা মোছা চলে, তখন পুরনো উত্তর এমনিতেই মেয়াদোত্তীর্ণ
                $table->timestamp('expires_at');
                $table->timestamp('created_at')->useCurrent();

                // ⛔ একই কোম্পানিতে একই assertion দুবার নয় — দুই অনুরোধ একসাথে এলেও একটাই জেতে
                $table->unique(['company_id', 'assertion_id']);
                $table->index(['company_id', 'expires_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saml_assertions');

        if (Schema::hasColumn('sso_states', 'answer')) {
            Schema::table('sso_states', function (Blueprint $table): void {
                $table->dropColumn('answer');
            });
        }

        if (Schema::hasColumn('sso_apps', 'protocol')) {
            Schema::table('sso_apps', function (Blueprint $table): void {
                $table->dropColumn(['protocol', 'saml_sso_url', 'saml_cert', 'saml_email_attr']);
            });
        }
    }
};
