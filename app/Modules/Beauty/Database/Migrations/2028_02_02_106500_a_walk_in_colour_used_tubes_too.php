<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — ওয়াক-ইনের সেবাতেও মাল খরচ (abos-64; CO ১৯ ডিসেম্বর): টোকেনের রঙেও টিউব খালি হয়, মজুদ জানত না।
 * ⓘ bw_backbar_uses-এ বুকিং ঐচ্ছিক, টোকেন আর টোকেনের ক্রম (seq) — একই টোকেন-সেবা-মালে একবারই (bwbu_ticket_once)।
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['appointment_id', 'appointment_line_id'] as $col) {
            if (! $this->nullable('bw_backbar_uses', $col)) {
                Schema::table('bw_backbar_uses', function (Blueprint $t) use ($col): void {
                    $t->unsignedBigInteger($col)->nullable()->change();
                });
            }
        }
        if (! Schema::hasColumn('bw_backbar_uses', 'queue_ticket_id')) {
            Schema::table('bw_backbar_uses', function (Blueprint $t): void {
                $t->foreignId('queue_ticket_id')->nullable()->constrained('bw_queue_tickets', 'id', 'bwbu_ticket_fk')->cascadeOnDelete();
            });
        }
        if (! Schema::hasColumn('bw_backbar_uses', 'ticket_seq')) {
            Schema::table('bw_backbar_uses', function (Blueprint $t): void {
                $t->unsignedSmallInteger('ticket_seq')->nullable();
            });
        }
        if (! Schema::hasIndex('bw_backbar_uses', 'bwbu_ticket_once')) {
            Schema::table('bw_backbar_uses', function (Blueprint $t): void {
                $t->unique(['queue_ticket_id', 'ticket_seq', 'product_id'], 'bwbu_ticket_once');
            });
        }
    }

    public function down(): void
    {
        /*
         * ⓘ ক্রম জরুরি: টোকেনের FK (`bwbu_ticket_fk`) ভর দেয় `bwbu_ticket_once`-এর ওপর (প্রথম কলাম queue_ticket_id) — আগে
         *   index ফেললে MySQL ১৫৫৩ দেয় (TheBellMigrationGoesBackCleanly, i24E, ২৪ ডিসেম্বর ২০২৬)। তাই আগে FK, তারপর index,
         *   তারপর কলাম — প্রতিটা ধাপ আলাদা আর পাহারা দেওয়া, যাতে আধা-নামা অবস্থা থেকেও আবার চালানো যায়।
         */
        if (in_array('bwbu_ticket_fk', array_column(Schema::getForeignKeys('bw_backbar_uses'), 'name'), true)) {
            Schema::table('bw_backbar_uses', function (Blueprint $t): void {
                $t->dropForeign('bwbu_ticket_fk');
            });
        }
        if (Schema::hasIndex('bw_backbar_uses', 'bwbu_ticket_once')) {
            Schema::table('bw_backbar_uses', function (Blueprint $t): void {
                $t->dropUnique('bwbu_ticket_once');
            });
        }
        foreach (['queue_ticket_id', 'ticket_seq'] as $col) {
            if (Schema::hasColumn('bw_backbar_uses', $col)) {
                Schema::table('bw_backbar_uses', function (Blueprint $t) use ($col): void {
                    $t->dropColumn($col);
                });
            }
        }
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
