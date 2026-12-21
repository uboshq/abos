<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\Services\SettingsService;
use App\Models\User;
use App\Modules\Executive\Notifications\DailySummaryMail;
use App\Modules\Executive\Services\CompanyLens;
use App\Modules\Executive\Services\DailySummary;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * ⭐ প্রতিদিনের সারাংশ রাতে মালিকের ইমেইলে — মালিক, ৭ নভেম্বর ২০২৬ ("email e daw", নমুনা "ok")।
 *
 * মালিক যতগুলো কোম্পানির মালিক, প্রতিটার আলাদা ইমেইল, সাথে A4 PDF ([[DailySummary]], [[DailySummaryMail]])।
 * ঠিকানা: ABOS_DAILY_SUMMARY_MAIL_TO, নয়তো ABOS_EXECUTIVE_MAIL_TO, নয়তো মালিকের লগইনের ইমেইল।
 * ⓘ কনসোলে কেউ লগইন নেই — শাখার দেয়াল আর অনুমোদনের তালিকা মালিকের চোখে দেখতে [[CompanyLens::within()]]-এর ভেতরে।
 * ⓘ সময় রাত ১০টা (ABOS_DAILY_SUMMARY_MAIL_AT; routes/console.php)।
 */
final class DailySummaryMailCommand extends Command
{
    protected $signature = 'abos:daily-summary-mail {--date= : কোন দিনের হিসাব (Y-m-d); না দিলে আজ}';

    protected $description = 'প্রতিদিনের সারাংশ (A4 PDF সহ) মালিকের ইমেইলে পাঠায় — প্রতিটা কোম্পানি আলাদা';

    public function handle(CompanyLens $lens, DailySummary $summary, PrintEngine $print): int
    {
        $owner = $this->owner();

        if ($owner === null) {
            $this->warn('কোনো সক্রিয় মালিক নেই — সারাংশ বানানো গেল না।');

            return self::SUCCESS;
        }

        $day = Carbon::parse((string) ($this->option('date') ?: Carbon::today(config('app.timezone'))->toDateString()))->startOfDay();
        $sent = 0;

        foreach ($lens->companies($owner) as $company) {
            // ⓘ কোম্পানির নিজের সুইচ আর ঠিকানা (Control Panel → সাধারণ; executive.daily_mail_*)
            [$on, $to] = $lens->within($owner, $company['id'], null, fn () => [
                (bool) app(SettingsService::class)->get('executive.daily_mail_enabled', true),
                $this->recipients($owner, (string) app(SettingsService::class)->get('executive.daily_mail_to', '')),
            ]);

            if (! $on || $to === []) {
                continue;
            }

            [$data, $pdf] = $lens->within($owner, $company['id'], null, fn () => [
                $data = $summary->for($day),
                $print->render(template: 'print.daily-summary', data: ['s' => $data], paper: PaperSize::A4_LANDSCAPE, scale: 100),
            ]);

            $url = route('executive.daily_summary', ['date' => $day->toDateString()]);

            foreach ($to as $address) {
                Notification::route('mail', $address)->notify(new DailySummaryMail($data, $pdf, $url));
            }
            $sent++;
        }

        /*
         * ⭐ প্ল্যাটফর্মের গ্রাহক কোম্পানি (Mr Gadget City …) — মালিকের নিজের কোম্পানির তালিকায় নেই, তাই আগে কখনো যেত না
         *   (মালিক, ২১ ডিসেম্বর ২০২৬: "তার ব্যবসার সারাংশটা তার মেইলে যায়")। সারাংশ বানায় সেই কোম্পানিরই একজন যিনি সারাংশ দেখতে
         *   পারেন (তাঁর চোখে, তাঁর সীমায়); ⛔ ঠিকানা কেবল কোম্পানির নিজের সেটিং — না বসালে যায় না, প্ল্যাটফর্মের মালিকের কাছেও নয়।
         */
        if (\App\Core\Platform\PlatformRole::enabled()) {
            $done = array_column($lens->companies($owner), 'id');

            foreach (\App\Models\Company::query()->where('is_active', true)->whereNotIn('id', $done)->orderBy('id')->get(['id']) as $company) {
                $cid = (int) $company->id;
                $viewer = User::query()->where('is_active', true)
                    ->whereHas('companies', fn ($q) => $q->where('companies.id', $cid))
                    ->orderBy('id')->get()
                    ->first(fn (User $u) => $u->canInCompany($cid, CompanyLens::KEY));

                if ($viewer === null) {
                    continue;
                }

                [$on, $to, $pageOn] = $lens->within($viewer, $cid, null, fn () => [
                    (bool) app(SettingsService::class)->get('executive.daily_mail_enabled', true),
                    array_values(array_filter(array_map('trim', explode(',', (string) app(SettingsService::class)->get('executive.daily_mail_to', ''))))),
                    (bool) app(SettingsService::class)->get('executive.enabled', true),
                ]);

                if (! $on || $to === []) {
                    continue;
                }

                [$data, $pdf] = $lens->within($viewer, $cid, null, fn () => [
                    $data = $summary->for($day),
                    $print->render(template: 'print.daily-summary', data: ['s' => $data], paper: PaperSize::A4_LANDSCAPE, scale: 100),
                ]);

                /*
                 * ⛔ সারাংশের পাতা বন্ধ (MRG-তে executive বন্ধ) হলে "অনলাইনে দেখুন" বোতাম 404-এ যেত — তখন বোতাম নেই, PDF-টাই সারাংশ
                 *   (পুরো-সফটওয়্যার অডিট, ২১ ডিসেম্বর ২০২৬)।
                 */
                $url = $pageOn ? route('executive.daily_summary', ['date' => $day->toDateString()]) : null;

                foreach ($to as $address) {
                    Notification::route('mail', $address)->notify(new DailySummaryMail($data, $pdf, $url));
                }
                $sent++;
            }
        }

        $this->info($sent.'টি কোম্পানির প্রতিদিনের সারাংশ পাঠানো হলো।');

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function recipients(User $owner, string $company = ''): array
    {
        foreach ([$company, config('abos.executive.daily_mail_to'), config('abos.executive.mail_to'), $owner->email] as $list) {
            $to = array_values(array_filter(array_map('trim', explode(',', (string) $list))));

            if ($to !== []) {
                return $to;
            }
        }

        return [];
    }

    private function owner(): ?User
    {
        // ⓘ সকালের মেইলের একই মালিক — একই নিয়ম এক জায়গায় ([[OwnerMorningMail::ownerForMail()]])
        return app(OwnerMorningMail::class)->ownerForMail();
    }
}
