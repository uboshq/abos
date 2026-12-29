<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ কোম্পানির নামে ওঠা বিল, রেফারেলের পুরস্কার আর স্বাগত ছাড় — গ্রাহক বা পণ্যের সারি মুছলেও থাকে: CASCADE → RESTRICT ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['bw_corporate_charges', 'member_customer_id', 'customers'],
        ['bw_referral_rewards', 'referred_customer_id', 'customers'],
        ['bw_referral_rewards', 'referrer_customer_id', 'customers'],
        ['bw_referral_welcomes', 'customer_id', 'customers'],
    ];

    public function up(): void
    {
        SafeForeignKeys::lock(self::LINKS);
    }

    public function down(): void
    {
        SafeForeignKeys::unlock(self::LINKS);
    }
};
