<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রান্নাঘরের টিকিটের `document_no` টিকিটের নিজের নম্বর নয় — যে অর্ডার/বিল থেকে এল, তার নম্বর (১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ একটা অর্ডারে কয়েকটা পদ = কয়েকটা টিকিট, সবকটায় একই অর্ডার নম্বর (রান্নাঘর ঐ নম্বর ধরেই পরিবেশন করে)।
 * ⛔ ২৭ নভেম্বরের মাইগ্রেশন (uniqueness_that_three_screens_believed_in…) এখানে company+document_no অদ্বিতীয় বসিয়েছিল — দ্বিতীয় পদেই
 *   "Duplicate entry 'RO-…'" (Mac tg19d, TheOrderLivedOnAWaitersNotepadTest)। তাই সেটা সরিয়ে সাধারণ সূচক — খোঁজা দ্রুত থাকে।
 * ⓘ একবারই পাঠানোর পাহারা [[KitchenTicketService::raise()]]-এ (উৎস ধরে), নম্বরে নয়।
 */
return new class extends Migration
{
    private const UNIQUE = 'inv_kitchen_tickets_company_document_unique';

    private const PLAIN = 'inv_kitchen_tickets_company_document_index';

    public function up(): void
    {
        if (! Schema::hasTable('inv_kitchen_tickets')) {
            return;
        }

        if (! Schema::hasIndex('inv_kitchen_tickets', self::PLAIN)) {
            Schema::table('inv_kitchen_tickets', fn (Blueprint $t) => $t->index(['company_id', 'document_no'], self::PLAIN));
        }

        // ⓘ সাধারণ সূচক আগে — company_id-এর foreign key একটা সূচক চায়; তারপর অদ্বিতীয়টা সরানো।
        // ⓘ আগে দেখে নেওয়া — লাইভে নকল থাকলে আগের মাইগ্রেশন সূচকটা বসায়ইনি
        if (Schema::hasIndex('inv_kitchen_tickets', self::UNIQUE)) {
            Schema::table('inv_kitchen_tickets', fn (Blueprint $t) => $t->dropUnique(self::UNIQUE));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('inv_kitchen_tickets', self::PLAIN)) {
            Schema::table('inv_kitchen_tickets', fn (Blueprint $t) => $t->dropIndex(self::PLAIN));
        }
    }
};
