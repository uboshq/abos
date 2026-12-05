<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Purchase\Models\CompanyLink\CompanyLink;
use App\Modules\Purchase\Services\CompanyLink\TheDayGoesToTheCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ দিনশেষে কোম্পানিতে — ডিস্ট্রিবিউটরের ABOS থেকে কোম্পানির সেলস ইন্টেলিজেন্সে (নমুনা v5 পর্দা ২৩; পরিকল্পনা §১০; ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ১৫ মিনিটে একবার চলে, কিন্তু প্রতিটা সংযোগ কেবল তার নিজের সময় পেরোলে সেদিনেরটা পাঠায় ([[TheDayGoesToTheCompany::dueDays()]])।
 * ⓘ নেট না থাকলে (`failed`) সেই দিন "শেষ পাঠানো" হয় না — পরের বার আবার; ফেরানো (`refused`) খাতায় থাকে, হাতে ঠিক করে আবার।
 * ⛔ কোম্পানির প্রসঙ্গ `forCompany()` দিয়ে — শেষে আগেরটা ফেরে ([[ApprovalsDue]]-এর একই শিক্ষা)।
 */
final class SendTheDayToTheCompany extends Command
{
    protected $signature = 'abos:send-to-company {--date= : কেবল এই দিন (YYYY-MM-DD), সময় না দেখে}';

    protected $description = 'কোম্পানির সাথে সংযোগ আছে এমন সরবরাহকারীর দিনের কেনা, বেচা আর পরিশোধ কোম্পানিতে পাঠায়';

    public function handle(TheDayGoesToTheCompany $sender): int
    {
        $only = $this->option('date') ? Carbon::parse((string) $this->option('date'))->startOfDay() : null;
        $sent = 0;
        $problems = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($sender, $only, &$sent, &$problems) {
                foreach (CompanyLink::query()->where('is_active', true)->get() as $link) {
                    foreach ($only !== null ? [$only] : $sender->dueDays($link, now()) as $day) {
                        $rows = $sender->send($link, $day);
                        $sent += count(array_filter($rows, fn ($r) => $r->status === 'sent'));
                        $problems += count(array_filter($rows, fn ($r) => $r->status !== 'sent'));

                        // ⓘ পৌঁছায়নি এমন কিছু থাকলে দিনটা "শেষ" নয় — পরের বার আবার এই দিন থেকে
                        if (collect($rows)->contains(fn ($r) => $r->status === 'failed')) {
                            break;
                        }
                        if ($only === null && ($link->last_sent_on === null || $day->gt($link->last_sent_on))) {
                            $link->forceFill(['last_sent_on' => $day->toDateString()])->save();
                        }
                    }
                }
            });
        }

        $this->info("গেছে {$sent}, আটকেছে {$problems}");

        return self::SUCCESS;
    }
}
