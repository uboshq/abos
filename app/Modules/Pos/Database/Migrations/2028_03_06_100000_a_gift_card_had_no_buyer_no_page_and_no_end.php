<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ গিফট কার্ডের পুরো জীবন (CO/মালিক, ২০ ডিসেম্বর ২০২৬; Shopify POS / Square / Lightspeed-এর মান):
 *   কোথা থেকে এল (বেচা / বিনামূল্যে / একসাথে অনেক), কে কিনলেন আর কে পাবেন, বার্তা, ছাপা না ই-গিফট,
 *   বিনামূল্যের কার্ডের সই, আর বন্ধ/আটকানোর সময়।
 * ⓘ প্রতিটা ধাপ আলাদা পাহারায় — আধা চলা মাইগ্রেশন আবার চালালে বাকিটুকুই বসে। ⛔ `after()` নেই।
 */
return new class extends Migration
{
    /** @return array<string, \Closure(Blueprint): mixed> */
    private function columns(): array
    {
        return [
            'origin' => fn (Blueprint $t) => $t->string('origin', 10)->nullable(),
            'batch_no' => fn (Blueprint $t) => $t->string('batch_no', 24)->nullable(),
            'buyer_name' => fn (Blueprint $t) => $t->string('buyer_name', 120)->nullable(),
            'buyer_mobile' => fn (Blueprint $t) => $t->string('buyer_mobile', 20)->nullable(),
            'buyer_email' => fn (Blueprint $t) => $t->string('buyer_email', 160)->nullable(),
            'recipient_name' => fn (Blueprint $t) => $t->string('recipient_name', 120)->nullable(),
            'recipient_mobile' => fn (Blueprint $t) => $t->string('recipient_mobile', 20)->nullable(),
            'recipient_email' => fn (Blueprint $t) => $t->string('recipient_email', 160)->nullable(),
            'message' => fn (Blueprint $t) => $t->string('message', 500)->nullable(),
            'delivery' => fn (Blueprint $t) => $t->string('delivery', 10)->nullable(),
            'reason' => fn (Blueprint $t) => $t->string('reason', 300)->nullable(),
            'approval_id' => fn (Blueprint $t) => $t->unsignedBigInteger('approval_id')->nullable(),
            'blocked_at' => fn (Blueprint $t) => $t->timestamp('blocked_at')->nullable(),
            'closed_at' => fn (Blueprint $t) => $t->timestamp('closed_at')->nullable(),
        ];
    }

    public function up(): void
    {
        foreach ($this->columns() as $name => $add) {
            if (! Schema::hasColumn('pos_gift_cards', $name)) {
                Schema::table('pos_gift_cards', function (Blueprint $table) use ($add): void {
                    $add($table);
                });
            }
        }

        if (! Schema::hasIndex('pos_gift_cards', 'pos_gift_cards_batch_idx')) {
            Schema::table('pos_gift_cards', function (Blueprint $table): void {
                $table->index(['company_id', 'batch_no'], 'pos_gift_cards_batch_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('pos_gift_cards', 'pos_gift_cards_batch_idx')) {
            Schema::table('pos_gift_cards', function (Blueprint $table): void {
                $table->dropIndex('pos_gift_cards_batch_idx');
            });
        }

        foreach (array_keys($this->columns()) as $name) {
            if (Schema::hasColumn('pos_gift_cards', $name)) {
                Schema::table('pos_gift_cards', function (Blueprint $table) use ($name): void {
                    $table->dropColumn($name);
                });
            }
        }
    }
};
