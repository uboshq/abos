<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Services;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Engines\Report\ReportExport;
use App\Core\Engines\Report\ReportResult;
use App\Core\Services\DataScope;
use App\Core\Services\DealerScope;
use App\Core\Services\ListExport;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\ReportRun;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Models\UserDataScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * সূচিমতো রিপোর্ট চালানো — কিন্তু সবসময় একজন মানুষের অনুমতিতে।
 *
 * ── কেন এটাই এই ফিচারের সবচেয়ে বিপজ্জনক অংশ ─────────────────────────
 * ক্রনের নিজের কোনো ব্যবহারকারী নেই। কিছু না ভেবে চালালে যে ক্রয়মূল্য/মুনাফা
 * কেউ পর্দায় দেখতে পান না, সেটাই তাঁর ফাইলে চলে যেত। তাই প্রতিটা সূচি
 * চলে তার নির্মাতার (`created_by`) পরিচয়ে — কলাম-দৃশ্যমানতা আর সারি-স্কোপ
 * দুইটাই তাঁর প্রসঙ্গ থেকে আসে।
 *
 * ⚠️ আর প্রতিটা সূচির পর পরিচয় **অবশ্যই** পরিষ্কার (`finally`) — নাহলে একই
 * প্রসেসে দশম রিপোর্ট প্রথম জনের পরিচয়ে রেন্ডার হয়ে যেত, যা ঠিক সেই ফাঁস
 * যেটা বন্ধ করাই এই কোডের কাজ।
 */
final class ScheduledReportRunner
{
    public function __construct(
        private readonly ReportEngine $reports,
        private readonly ScheduleService $schedules,
        private readonly NotificationService $notify,
    ) {}

    /** যেসব সূচির সময় হয়েছে, সব চালানো — একটার ব্যর্থতা বাকিগুলো থামায় না। */
    public function runDue(): int
    {
        $count = 0;

        foreach (ReportSchedule::query()->due()->get() as $schedule) {
            try {
                $this->runOne($schedule);
            } catch (Throwable $e) {
                report($e);
                $this->schedules->markRan($schedule, 'error');
            }

            $count++;
        }

        return $count;
    }

    public function runOne(ReportSchedule $schedule): ?ReportRun
    {
        $owner = User::query()->withoutGlobalScope('company')->withTrashed()->find($schedule->created_by);

        // পাহারা ১: মালিক চলে গেছেন বা নিষ্ক্রিয় → পাঠাবে না, সূচি নিষ্ক্রিয়
        if ($owner === null || $owner->trashed() || $owner->is_active === false) {
            $this->schedules->deactivate($schedule);
            $schedule->forceFill(['last_status' => 'owner_gone'])->save();

            return null;
        }

        // পাহারা ২: রিপোর্টটাই আর নেই
        if (! in_array($schedule->report_key, $this->reports->keys(), true)) {
            $this->schedules->markRan($schedule, 'unknown_report');

            return null;
        }

        // পাহারা ৩: মালিক ওই রিপোর্টের অনুমতি হারিয়েছেন
        $definition = $this->reports->get($schedule->report_key);

        /*
         * ── ⛔ প্রশ্নটা **ওই কোম্পানির ভেতরে**, ৭ সেপ্টেম্বর ২০২৬ ──────────
         *
         * ⓘ এই লাইনটা ক্রনে চলে, যেখানে কোনো কোম্পানি-প্রসঙ্গ নেই। teams
         * চালু হওয়ার আগে রোল বিশ্বজনীন ছিল, তাই প্রশ্নটার উত্তর প্রসঙ্গ
         * ছাড়াও ঠিক আসত।
         *
         * ⛔ এখন প্রসঙ্গ ছাড়া `can()` **সবসময় "না"** বলে — আর ফলটা নীরব:
         * প্রতিটা সূচি `owner_no_permission` লেখা হয়ে থেমে যেত, কোনো
         * ত্রুটি ছাড়াই। ⚠️ মালিক কেবল দেখতেন রিপোর্ট আর আসছে না।
         *
         * ⭐ ধরা পড়েছে পূর্ণ সুইটে, একটামাত্র টেস্টে — আর সেই টেস্টটার
         * নামই *"পরপর দুই কোম্পানি একে অন্যের প্রসঙ্গ বয়ে নেয় না"*।
         */
        /*
         * ⛔ null আর "সবাই" নয় — ২৭ সেপ্টেম্বর ২০২৬। ⓘ আগে এখানে
         * `$permission === null ||` ছিল, আর কোনো রিপোর্টই চাবি ঘোষণা করত না:
         * কেবল সূচির চাবি হাতে যে কেউ লাভ-ক্ষতি পেতেন। উত্তর এখন কেবল
         * [[ReportDefinition::allows()]]-এ — দুই-চাবির রিপোর্টে দুইটাই।
         */
        $allowed = CompanyContext::forCompany(
            (int) $schedule->company_id,
            // ⓘ ফাইলের চাবিসহ (ec, রিপোর্ট লাইন-নিরীক্ষা ⚠️১০, ১৪ অক্টোবর ২০২৬)
            fn (): bool => $definition->allowsFile($owner->fresh()),
        );

        if (! $allowed) {
            $this->schedules->markRan($schedule, 'owner_no_permission');

            return null;
        }

        /*
         * ⛔ পাহারা ৪: প্রাপকের **নিজের** অনুমতি — চালানোর মুহূর্তে, ২৬ সেপ্টেম্বর ২০২৬।
         *
         * ── কী ফাঁস হচ্ছিল ────────────────────────────────────────────
         * ⓘ অনুমতি যাচাই হত কেবল সূচি **বানানোর** দিনে
         * ([[ScheduleService::assertRecipientsAllowed()]])। ⚠️ তারপর কারও
         * রোল বদলালে — বিক্রয়কর্মী থেকে সরানো হলো, বা চাবিটা কেড়ে নেওয়া
         * হলো — তিনি প্রতিদিন রিপোর্টটা পেতেই থাকতেন: খবর, ফাইল নামানোর
         * অধিকার, সব। ⛔ আর রিপোর্টটা চলে **মালিকের** পরিচয়ে, অর্থাৎ
         * মালিকের চোখের গোটা কোম্পানির সংখ্যা।
         *
         * ⭐ মালিকের নিয়ম: প্রত্যেকে কেবল নিজেরটা পাবেন। মালিকের অনুমতি
         * প্রাপককে **ধার দেওয়া হয় না**।
         *
         * ⓘ যিনি বাদ পড়লেন তাঁকে সূচি থেকে মোছা হয় না — চাবি ফেরত পেলে
         * পরের দিন থেকে আবার পান। বাদ পড়াটা কেবল এই রানের।
         */
        $recipients = $this->recipientsWhoMaySee($schedule, $definition);

        /*
         * ⭐ দেয়ালের ভিতরের প্রাপক — মালিকের উত্তর ৬ (২৬ সেপ্টেম্বর ২০২৬): *"প্রত্যেকে কেবল
         * নিজেরটা"* (⛔১৬, ২ অক্টোবর ২০২৬)।
         *
         * ⛔ ভাগের ফাইলটা সূচির মালিকের চোখে বানানো; একজন বিক্রয়কর্মী প্রাপক থাকলে তিনি গোটা
         * কোম্পানির বকেয়া পেতেন — কোনো পর্দা না খুলেই। তাই তাঁকে ভাগের ফাইল থেকে সরিয়ে তাঁর
         * **নিজের** পরিচয়ে আলাদা একটা ফাইল, যেটা কেবল তিনিই নামাতে পারেন।
         */
        /*
         * ⛔ শাখায় সীমিত প্রাপকও দেয়ালের ভিতরে — অডিট ⛔৬ (৬ অক্টোবর ২০২৬)। ভাগের ফাইল বানানো মানুষের নাগালে, তাই
         * এক শাখার মানুষ রোজ সব শাখার সংখ্যা পেতেন। ⓘ এখন তিনিও নিজের পরিচয়ে নিজের ফাইল পান, নিজের শাখায়
         * ([[hasBranchLimit()]] — রিপোর্ট-ইঞ্জিনের একই নিয়ম: সব শাখা যাঁর হাতে তিনি সীমিত নন)।
         */
        $walled = CompanyContext::forCompany(
            (int) $schedule->company_id,
            fn (): Collection => $recipients
                ->filter(fn (User $user): bool => app(DealerScope::class)->walled($user->fresh())
                    || self::hasBranchLimit($user->fresh(), (int) $schedule->company_id)
                    || self::hasWarehouseLimit($user->fresh())
                    || self::readsPerPerson((string) $schedule->report_key))
                ->values(),
        );
        $recipients = $recipients->reject(fn (User $user): bool => $walled->contains('id', $user->id))->values();

        $run = $this->generate($schedule, $owner, $recipients);

        $this->schedules->markRan($schedule, $run->status);
        $this->notifyReady($schedule, $run, $owner, $recipients);

        foreach ($walled as $person) {
            try {
                $own = $this->generate($schedule, $person, collect());
                $this->notifyReady($schedule, $own, $person, collect());
            } catch (AuthorizationException) {
                // ⓘ রিপোর্টটা ডিলারের দেয়াল বসায় না — তাঁর জন্য কোনো ফাইলই নয়, ফাঁস নয়
            } catch (Throwable $e) {
                /*
                 * ⛔ একজনের ব্যর্থতা বাকিদের থামায় না (ec, রিপোর্ট লাইন-নিরীক্ষা ⚠️৭, ১৪ অক্টোবর ২০২৬)। ⓘ আগে সূচির শাখা তাঁর নাগালের
                 * বাইরে হলে (ValidationException) বা অন্য কোনো ভুলে লুপটাই ভাঙত: পরের প্রাপকেরা ফাইল পেতেন না, আর ভাগের রানের "ok"
                 * মুছে সূচি "error" লিখত। এখন লগে যায়, আর ব্যর্থতাটা কেবল তাঁর নামে একটা ফাইলহীন "error" রান — সূচির অবস্থা ভাগের রানেরই।
                 */
                report($e);
                CompanyContext::forCompany((int) $schedule->company_id, fn () => $this->store($schedule, null, 0, [(int) $person->id]));
            }
        }

        return $run;
    }

    /**
     * ⭐ এই রানে কোন প্রাপক রিপোর্টটা পাবেন — যাঁর নিজের অনুমতি **এখন** আছে।
     *
     * ⓘ প্রশ্নটা ঐ কোম্পানির ভিতরে, মালিকের প্রশ্নের অবিকল একই কারণে
     * (উপরে, পাহারা ৩): প্রসঙ্গ ছাড়া `can()` সবসময় "না" বলে।
     *
     * ⚠️ ঘোষিত অনুমতি নেই এমন রিপোর্ট মালিক ছাড়া কেউ পান না — সূচি
     * বানানোর নিয়মটাই ([[ScheduleService::assertRecipientsAllowed()]]),
     * চালানোর সময় আবার।
     *
     * @return Collection<int, User>
     */
    /**
     * ⓘ প্রাপক কোনো শাখায় সীমিত কি না — কোম্পানির সব শাখা যাঁর হাতে তিনি সীমিত নন ([[ReportEngine::normaliseFilters()]]-এর
     * একই নিয়ম, তাই "সীমিত" মানে দুই জায়গায় এক)।
     */
    /**
     * ⛔ ডকুমেন্টের রিপোর্ট প্রত্যেক প্রাপক নিজের পরিচয়ে পান (১১ অক্টোবর ২০২৬, documents রিভিউ ⚠️৬)।
     *
     * ⓘ কাগজের দেয়াল শাখা বা ডিলারের নয় — গোপনীয়তার ধাপ, বিভাগ আর কাগজ-ধরে অধিকার, মানুষ ভেদে আলাদা। ভাগের ফাইল সূচির মালিকের চোখে
     * বানানো, তাই "সংরক্ষিত" চাবি ছাড়া বা অন্য বিভাগের প্রাপকও গোপন কাগজের নাম পেতেন। প্রতিজনের নিজের ফাইল — ডিলারের দেয়ালের মতোই।
     */
    private static function readsPerPerson(string $reportKey): bool
    {
        return str_starts_with($reportKey, 'documents.');
    }

    private static function hasBranchLimit(User $user, int $companyId): bool
    {
        $allowed = app(DataScope::class)->idsFor($user, UserDataScope::BRANCH);

        if ($allowed === null) {
            return false;
        }

        $every = DB::table('branches')->where('company_id', $companyId)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $every === [] || array_diff($every, $allowed) !== [];
    }

    /**
     * ⛔ গুদামে সীমিত প্রাপকও দেয়ালের ভিতরে (ec, রিপোর্ট লাইন-নিরীক্ষা ⛔২, ১৪ অক্টোবর ২০২৬)।
     *
     * ⓘ ভাগের ফাইল মালিকের চোখে বানানো, আর মালিকের গুদামের সীমা নেই — তাই এক গুদামের ভাণ্ডারী রোজ সব গুদামের লট, চলাচল
     * আর মূল্য পেতেন, যা পর্দা তাঁকে দেয় না। এখন তিনিও নিজের পরিচয়ে নিজের ফাইল পান; রিপোর্ট-ইঞ্জিনের একই প্রশ্ন
     * ([[ReportEngine::normaliseFilters()]]-এর `warehouse_ids`) — সীমা থাকলেই সীমিত।
     */
    private static function hasWarehouseLimit(User $user): bool
    {
        return app(DataScope::class)->idsFor($user, UserDataScope::WAREHOUSE) !== null;
    }

    private function recipientsWhoMaySee(ReportSchedule $schedule, ReportDefinition $definition): Collection
    {
        return CompanyContext::forCompany(
            (int) $schedule->company_id,
            fn (): Collection => $schedule->recipientUsers()
                ->filter(fn (User $user): bool => $user->is_active !== false && $definition->allowsFile($user->fresh()))
                ->values(),
        );
    }

    /**
     * মালিকের পরিচয়ে রিপোর্ট চালিয়ে ফাইল বানানো — শেষে পরিচয় পরিষ্কার।
     *
     * @param  Collection<int, User>  $recipients  যাঁরা এই রানে পাবেন
     */
    /**
     * ⭐ সূচির ছাঁকনি, সংরক্ষিত সময়কালসহ — শুরু না থাকলে সূচিতে লেখা সময়কালের শুরু, রিপোর্টের আজকের ডিফল্ট নয় (১৭ অক্টোবর ২০২৬)।
     * ⓘ লুকানো চাবিটা ইঞ্জিনে যায় না।
     *
     * @return array<string, mixed>
     */
    public static function filtersOf(ReportSchedule $schedule): array
    {
        /** @var array<string, mixed> $filters ⓘ filters JSON-cast array; (array) কাস্টে গড়ন হারায় */
        $filters = (array) ($schedule->filters ?? []);
        $period = $filters[\App\Core\Engines\Report\ReportDefinition::SCHEDULE_PERIOD] ?? null;
        unset($filters[\App\Core\Engines\Report\ReportDefinition::SCHEDULE_PERIOD]);

        if (is_string($period) && ($filters['from'] ?? '') === '') {
            $to = (string) ($filters['to'] ?? \Illuminate\Support\Carbon::today()->toDateString());
            $filters['from'] = \App\Core\Engines\Report\ReportDefinition::periodStart($period, $to);
        }

        return $filters;
    }

    private function generate(ReportSchedule $schedule, User $owner, Collection $recipients): ReportRun
    {
        $previous = Auth::user();
        /*
         * ⛔ পরিচয় কেবল বসানো, লগইন নয় (ec, রিপোর্ট লাইন-নিরীক্ষা ⚠️৯, ১৪ অক্টোবর ২০২৬)। ⓘ আগে `Auth::login()`/`logout()` —
         * আর logout মালিকের (আর প্রতিটা দেয়ালের প্রাপকের) remember_token বদলে দিত: প্রতিদিন সকালের রানের পর "মনে রাখুন"
         * দিয়ে খোলা ব্রাউজার আবার লগইন চাইত। `setUser()` সেশন বা টোকেন ছোঁয় না, লগইনের ঘটনাও ছোড়ে না।
         */
        /*
         * ⛔ ফাইল হেডারের শেষ বাছা শাখায় নয়, গোটা নাগালে (ec, রিপোর্ট লাইন-নিরীক্ষা ⚠️৮, ১৪ অক্টোবর ২০২৬)। ⓘ দেখার শাখা পড়ে
         * `view_all_branches` থেকে ([[DataScope::viewsOneBranch()]]) — মালিক কাল সন্ধ্যায় হেডারে নেত্রকোনা বেছে বাড়ি গেলে সকালের
         * "গোটা কোম্পানি" ফাইলে কেবল একটা শাখা, প্রধান অফিসের সারিও নয়, আর কোথাও লেখা নেই। এখন একটা নকলে "সব শাখা" — কেবল
         * স্মৃতিতে, সংরক্ষণ নয়; শাখায় সীমিত মানুষের নিজের ফাইল তবু তাঁর নাগালেই (`branch_ids`)।
         */
        $viewer = clone $owner;
        $viewer->view_all_branches = true;
        Auth::setUser($viewer);

        try {
            return CompanyContext::forCompany($schedule->company_id, function () use ($schedule, $owner, $recipients): ReportRun {
                CompanyContext::set($schedule->company_id, $this->ownerBranch($owner, $schedule->company_id));

                $result = $this->reports->run($schedule->report_key, self::filtersOf($schedule), 1, ReportEngine::wholeDocumentRows());

                /*
                 * ⛔ ছাদের বেশি সারি — ফাইল নয়, অবস্থায় স্পষ্ট লেখা (ec, রিপোর্ট লাইন-নিরীক্ষা ⚠️১৩, ১৪ অক্টোবর ২০২৬)। ⓘ আগে ফাইল চুপচাপ
                 * এক লাখে কাটা হত, অথচ নিচের মোট গোটা ফলের — দুইটা মিলত না, আর কেউ জানত না। ফোনের রপ্তানিও এখানে ফেরায় (৪২২)।
                 */
                if ($result->totalRows > ReportEngine::wholeDocumentRows()) {
                    return $this->store($schedule, null, 0, [(int) $owner->id], 'too_many_rows');
                }

                $export = new ListExport;
                $columns = $this->mutuallyVisibleColumns($result, $owner, $recipients);
                ReportExport::into($export, $result, $columns);

                $bytes = match ($schedule->format) {
                    // ⛔ "PDF" বাছলে আগে CSV-র বাইট `.pdf` নামে যেত — খুললে নষ্ট ফাইল (পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬)
                    'pdf' => ReportExport::pdf($export, $columns, (string) __($result->report->title), $result->filters),
                    'xlsx' => $export->xlsx(),
                    'json' => $export->json(),
                    default => $export->csv(),
                };

                // কারা এই ফাইলটা নামাতে পারবেন — এখনকার ছবি (মালিক + যে
                // প্রাপকদের নিজের অনুমতি আছে; সূচির কাঁচা তালিকা নয়)
                $snapshot = collect([$owner->id])
                    ->concat($recipients->pluck('id'))
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                return $this->store($schedule, $bytes, $export->rowCount(), $snapshot);
            });
        } finally {
            // ⚠️ পরের সূচি যেন এঁর পরিচয়ে না চলে
            if ($previous !== null) {
                Auth::setUser($previous);
            } else {
                Auth::forgetUser();
            }

            CompanyContext::clear();
        }
    }

    /**
     * যে কলামগুলো মালিক **আর** প্রতিটা প্রাপক — সবাই দেখতে পান।
     *
     * অনুমতি বলে কে কাগজটা পাবে; এই intersection বলে কাগজে কী থাকবে। একজন
     * প্রাপকের যদি ক্রয়মূল্য দেখার অনুমতি না থাকে, কলামটা ফাইলেই বসে না —
     * তাই কেউ পর্দায় না-দেখা সংখ্যা ইমেইলে পান না।
     *
     * @param  Collection<int, User>  $recipients
     * @return list<ReportColumn>
     */
    private function mutuallyVisibleColumns(ReportResult $result, User $owner, Collection $recipients): array
    {
        $columns = $result->columnsFor($owner);

        foreach ($recipients as $recipient) {
            $visible = array_map(fn ($c) => $c->key, $result->columnsFor($recipient));
            $columns = array_values(array_filter($columns, fn ($c) => in_array($c->key, $visible, true)));
        }

        return $columns;
    }

    /**
     * @param  list<int>  $recipients  কারা নামাতে পারবেন — রেন্ডারের ছবি
     */
    private function store(ReportSchedule $schedule, ?string $bytes, int $rowCount, array $recipients, ?string $status = null): ReportRun
    {
        $status ??= $bytes === null ? 'error' : ($rowCount === 0 ? 'empty' : 'ok');

        $run = ReportRun::create([
            'company_id' => $schedule->company_id,
            'report_schedule_id' => $schedule->id,
            'format' => $schedule->format,
            'recipients' => $recipients,
            'row_count' => $rowCount,
            'status' => $status,
            'ran_at' => now(),
        ]);

        if ($bytes !== null) {
            // private ডিস্ক — download-রুট ছাড়া নামানো যায় না
            $path = 'report-runs/'.$schedule->public_id.'/'.$run->public_id.'.'.$schedule->format;
            Storage::disk('local')->put($path, $bytes);
            $run->forceFill(['file_path' => $path])->save();
        }

        return $run;
    }

    /**
     * খবর মালিক ও প্রাপকদের — নিজ নিজ কোম্পানি-প্রসঙ্গে।
     *
     * পরিচয় ইতিমধ্যে পরিষ্কার (generate-এর finally), তাই এখানে auth নেই —
     * ফলে NotificationService মালিককেও পায় (নিজের খবর নিজে skip করার নিয়মটা
     * এখানে বাধা দেয় না)।
     */
    /**
     * @param  Collection<int, User>  $recipients
     */
    private function notifyReady(ReportSchedule $schedule, ReportRun $run, User $owner, Collection $recipients): void
    {
        if (! $run->hasFile()) {
            return;
        }

        CompanyContext::forCompany($schedule->company_id, function () use ($schedule, $run, $owner, $recipients): void {
            $url = Route::has('system_admin.reports.download')
                ? route('system_admin.reports.download', $run)
                : null;

            $title = __('system_admin::schedule.notify.title');
            $body = __('system_admin::schedule.notify.body', [
                'report' => $this->reports->get($schedule->report_key)->title,
            ]);

            $told = collect([$owner])->concat($recipients)->unique('id');

            foreach ($told as $user) {
                // ⭐ একই চালানোর খবর একবারই (বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ১)
                $this->notify->send($user, 'report_ready', $title, $body, $url, key: 'report:run:'.$run->getKey());
            }
        });
    }

    /**
     * পুরনো ফাইল সরানো — নাহলে ছয় মাসে private ডিস্কে হাজারটা রিপোর্ট,
     * প্রতিটাতে কারো না কারো ক্রয়মূল্য।
     *
     * সব কোম্পানি জুড়ে (ক্রনের প্রসঙ্গ নেই), তাই company scope সরানো।
     * ফাইল ও সারি দুইটাই যায়; ReportRun soft-delete নয় বলে সারিটা সত্যিই মোছে।
     *
     * @return int কতগুলো রান মুছল
     */
    public function prune(int $days): int
    {
        $cutoff = now()->subDays(max(1, $days));
        $count = 0;

        ReportRun::query()
            ->withoutGlobalScope('company')
            ->where('ran_at', '<', $cutoff)
            ->chunkById(200, function ($runs) use (&$count): void {
                foreach ($runs as $run) {
                    if ($run->file_path !== null && Storage::disk('local')->exists($run->file_path)) {
                        Storage::disk('local')->delete($run->file_path);
                    }

                    $run->delete();
                    $count++;
                }
            });

        return $count;
    }

    private function ownerBranch(User $owner, int $companyId): ?int
    {
        $branch = $owner->companies()->whereKey($companyId)->first()?->pivot->getAttribute('default_branch_id');

        return $branch === null ? null : (int) $branch;
    }
}
