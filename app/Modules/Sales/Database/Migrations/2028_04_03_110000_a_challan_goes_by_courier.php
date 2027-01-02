<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * সাধারণ চালানের পার্সেল, কুরিয়ারের হাতে (মালিকের "গ", ২ জানুয়ারি ২০২৭)।
 *
 * ⓘ কুরিয়ারের হিসাব আর চাবি কমার্সের; এখানে কেবল পার্সেলের সারি, তাই `courier_id`-তে বাইরের-মডিউলের FK নেই।
 * ⓘ `sending` = পাঠানো হয়েছে, উত্তর আসেনি — সারিটা কুরিয়ারকে ডাকার আগেই বসে, তাই উত্তর হারালেও পার্সেল হারায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sal_parcels')) {
            return;
        }

        Schema::create('sal_parcels', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('delivery_challan_id')->constrained('sal_challans')->restrictOnDelete();
            $t->foreignId('cod_invoice_id')->nullable()->constrained('sal_invoices')->restrictOnDelete();
            $t->unsignedBigInteger('courier_id');
            $t->string('courier', 16);
            $t->string('our_ref', 60);
            $t->string('consignment_id', 80)->nullable();
            $t->string('tracking_code', 80)->nullable();
            $t->string('status', 16)->default('sending');
            $t->string('said', 191)->nullable();
            $t->string('ship_name', 120);
            $t->string('ship_phone', 20);
            $t->string('ship_address', 250);
            $t->decimal('cod_amount', 18, 4)->default(0);
            $t->decimal('collected', 18, 4)->default(0);
            $t->decimal('courier_fee', 18, 4)->nullable();
            $t->unsignedInteger('weight_grams')->default(500);
            $t->unsignedBigInteger('cod_voucher_id')->nullable();
            $t->string('books_note', 255)->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'our_ref'], 'salpar_ref_uq');
            $t->unique(['courier_id', 'consignment_id'], 'salpar_cons_uq');
            $t->index(['company_id', 'status'], 'salpar_status_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_parcels');
    }
};
