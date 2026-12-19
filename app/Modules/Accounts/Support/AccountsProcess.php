<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Support;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Models\Cheque;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ "পূর্ণ হিসাব পদ্ধতি" (accounts.full_process) — Managio-র ছাঁটা হিসাবের মেনু (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কেবল মেনু আর দরজা — কোনো দাখিলা, ভাউচারের ধরন বা খাতার নিয়ম বদলায় না। বন্ধ থাকলে দোকানের ২৪টা সারি: পাঁচ ভাউচার, সব
 *   ভাউচার, খাতের তালিকা, তেরো রিপোর্ট, ক্যাশ টিল, বছর বন্ধ, সেটিং। ডিফল্ট: ABOS/আদিতে চালু, Managio-তে বন্ধ।
 * ⛔ চেকের পর্দা নিজে থেকে ফেরে ([[chequesShown()]]) — চালু চেক-পদ্ধতি বা ঝুলে থাকা চেক থাকলে, নইলে কেউ চেক ভাঙাতে পারত না।
 */
final class AccountsProcess
{
    public const SETTING = 'accounts.full_process';

    public static function full(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, true);
    }

    /** ⓘ চেকের চার পর্দা আর চেকের খাতা — পূর্ণ পদ্ধতিতে, নয়তো চেক সত্যিই চলছে এমন দোকানে */
    public static function chequesShown(): bool
    {
        return self::full()
            // ⓘ পদ্ধতির তালিকা মাস্টার ডেটার — হিসাব ওই মডিউল চেনে না (সীমানা), তাই টেবিল ধরে, কোম্পানির নামে
            || DB::table('mdm_payment_methods')->where('company_id', CompanyContext::id())
                ->where('kind', 'cheque')->where('is_active', true)->whereNull('deleted_at')->exists()
            || Cheque::query()->open()->exists();
    }
}
