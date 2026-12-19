<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beauty digital D5 (19 Dec 2026): web orders - a package, membership, wallet top-up or gift card bought on the brand's site.
 * Paid through a pay link (bw_pay_links gains web_order_id; appointment_id becomes optional), fulfilled from the receipted
 * advance: packages / memberships / wallets through the Prepaid engine (VAT at sale), gift cards through GiftCardIssuer.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_web_orders')) {
            Schema::create('bw_web_orders', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id')->index();
                $t->string('kind', 12);
                $t->unsignedBigInteger('plan_id')->nullable();
                $t->string('label', 160);
                $t->decimal('net', 18, 4);
                $t->decimal('vat', 18, 4)->default(0);
                $t->decimal('total', 18, 4);
                $t->string('recipient_name', 120)->nullable();
                $t->string('recipient_phone', 20)->nullable();
                $t->string('message', 200)->nullable();
                $t->string('state', 12)->default('open');
                $t->unsignedBigInteger('holding_id')->nullable();
                $t->unsignedBigInteger('gift_card_id')->nullable();
                $t->string('failed_reason', 255)->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->timestamp('fulfilled_at')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'state'], 'bwwo_state_ix');
            });
        }

        if (Schema::hasTable('bw_pay_links')) {
            if (! $this->nullable('bw_pay_links', 'appointment_id')) {
                Schema::table('bw_pay_links', function (Blueprint $t): void {
                    $t->unsignedBigInteger('appointment_id')->nullable()->change();
                });
            }
            if (! Schema::hasColumn('bw_pay_links', 'web_order_id')) {
                Schema::table('bw_pay_links', function (Blueprint $t): void {
                    $t->foreignId('web_order_id')->nullable()->constrained('bw_web_orders', 'id', 'bwpl_web_order_fk')->cascadeOnDelete();
                });
            }
}
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_pay_links', 'web_order_id')) {
            Schema::table('bw_pay_links', function (Blueprint $t): void {
                $t->dropForeign('bwpl_web_order_fk');
                $t->dropColumn('web_order_id');
            });
        }

        Schema::dropIfExists('bw_web_orders');
    }

    /** ⓘ ->change() ধাপের পাহারা: কলামটা এখনো null নিতে না পারলে তবেই বদলাও */
    private function nullable(string $table, string $column): bool
    {
        foreach (Schema::getColumns($table) as $c) {
            if ($c['name'] === $column) {
                return (bool) $c['nullable'];
            }
        }

        return false;
    }
};
