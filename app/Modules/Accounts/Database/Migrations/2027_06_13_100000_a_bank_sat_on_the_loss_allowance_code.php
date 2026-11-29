<?php

declare(strict_types=1);

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ব্যাংকের খাত বসে ছিল "পাওনার সম্ভাব্য ক্ষতির ভাতা"-র কোডে (১১১৯) — সরিয়ে কোডটা খালি করা, তারপর ছকের আসল খাত।
 *
 * ⛔ লাইভে, ২৯ নভেম্বর ২০২৬: রাতের খাতা-যাচাই (`abos:books-check`, [[AccountsChecks::everyStandardCodeHoldsItsAccount()]]) ২৬ নভেম্বর
 * থেকে লাল। ECL-এর ছক (২৩ নভেম্বর) ১১১৯-কে ভাতার খাত করেছে, কিন্তু ADI ("Company Ledger Adj. (Star Line)") আর UB ("Company
 * Account")-তে ওই কোডে আগে থেকেই ব্যাংকের খাত — ব্যাংক দলের (১১০২) নিচে, পুরনো ১১১x ক্রমে। ফলে ভাতা কোড ধরে খুঁজলে থামত
 * ([[StandardChart::accountFor()]]), আর `abos:sync-chart` আসল খাতটা বসাতে পারত না।
 *
 * ⭐ সমাধান ২৫ অক্টোবরের ১১৫১-র মতো: খাতটা একই দলের প্রথম খালি, ছকের বাইরের কোডে (১১১১–১১১৮) সরে। ⓘ লেনদেন, জের, নাম, দল
 * কিছুই বদলায় না — খতিয়ানের সারি খাতের id ধরে বাঁধা, কোড ধরে নয়। তারপর [[StandardChart::install()]] (sync-chart-এর একই কাজ)
 * আসল ১১১৯ বসায়।
 *
 * ⓘ কেবল যে খাত কোডটার মানে ধরে না ([[StandardChart::holdsItsMeaning()]]-এর নিয়ম); ঠিক খাত থাকলে কিছু হয় না, আবার চালালেও না।
 */
return new class extends Migration
{
    private const FREE_CODES = ['1112', '1114', '1116', '1118', '1111', '1113', '1115', '1117'];

    public function up(): void
    {
        $code = StandardChart::LOSS_ALLOWANCE;

        foreach (Company::query()->orderBy('id')->get() as $company) {
            $account = DB::table('accounts')->where('company_id', $company->id)->where('code', $code)->whereNull('deleted_at')->first();

            if ($account === null || StandardChart::meaningFits($code, (string) $account->type, $account->money_kind !== null)) {
                continue;
            }

            // ⓘ মোছা খাতের কোডও ধরা — অনন্য-চাবি মোছা সারিকেও গোনে
            $taken = DB::table('accounts')->where('company_id', $company->id)->whereIn('code', self::FREE_CODES)->pluck('code')->all();
            $to = collect(self::FREE_CODES)->first(fn (string $free): bool => ! in_array($free, $taken, true) && ! StandardChart::isStandardCode($free));

            if ($to === null) {
                throw new RuntimeException("Company {$company->id}: account #{$account->id} sits on {$code} and no free code is left in 1111–1118.");
            }

            DB::table('accounts')->where('id', $account->id)->update(['code' => $to, 'updated_at' => now()]);
            Log::notice('chart: account moved off the loss-allowance code', [
                'company_id' => $company->id, 'account_id' => $account->id, 'name' => $account->name_en, 'from' => $code, 'to' => $to,
            ]);

            CompanyContext::forCompany($company->id, fn () => app(StandardChart::class)->install());
        }
    }

    public function down(): void
    {
        // ⓘ ফেরানো হয় না — আসল ১১১৯-এ ভাতা বসে যেতে পারে; পুরনো কোডটা লগে আছে
    }
};
