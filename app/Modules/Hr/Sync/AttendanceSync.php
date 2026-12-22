<?php

declare(strict_types=1);

namespace App\Modules\Hr\Sync;

use App\Core\Contracts\SyncsToDevices;
use App\Core\Engines\Sync\PushedChange;
use App\Core\Engines\Sync\SyncBatch;
use App\Core\Engines\Sync\SyncPosition;
use App\Core\Engines\Sync\SyncRecord;
use App\Core\Engines\Sync\SyncRejection;
use App\Models\User;
use App\Modules\Hr\Models\Attendance;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveApplication;
use App\Modules\Hr\Services\AttendanceService;
use Illuminate\Support\Carbon;

/**
 * মাঠের হাজিরা — নেট ছাড়া বসানো, নেট এলে সার্ভারে।
 *
 * ── কেন এটা push-যোগ্য ──────────────────────────────────────────────
 * স্পেক §৫.১০ অফলাইনে হাজিরা চায়। মাঠকর্মী নেট ছাড়াই নিজের উপস্থিতি
 * তোলেন; সেটা ফোনে বসে থাকে, নেট এলে আসে।
 *
 * ── ⚠️ কার হাজিরা — নিজেরটাই ─────────────────────────────────────────
 * ফোন থেকে একজন **কেবল নিজের** হাজিরা বসায় (`user_id` ধরে তার নিজের
 * কর্মী-রেকর্ড)। অন্যের হাজিরা বসানো অফিসের কাজ, ওয়েব থেকে — নাহলে
 * একজন মাঠকর্মী আরেকজনকে উপস্থিত দেখিয়ে দিতে পারতেন।
 *
 * ── ⚠️ ঘড়ি কার — ফোনের, আর সেটা মেনে নেওয়া হয় চিহ্নসহ ─────────────────
 * অফলাইনে হাজিরার সময়টা **ফোনের ঘড়ির**, সার্ভারের নয় — মাঠে আর কোনো
 * ঘড়ি নেই। কিন্তু ফোনের ঘড়ি বদলানো যায়। সার্ভার নিজে যখন সারিটা পায়
 * (`created_at`) সেটাও বসে, তাই দাবি-করা দিন আর পাওয়ার দিনের ফাঁক থেকে
 * যায়। দেরিতে আসা একটা সৎ সিঙ্ক আর বদলানো একটা ঘড়ি বাইরে থেকে একরকম
 * দেখায়, তাই এটা **শাস্তি নয়, চিহ্ন**: ফাঁকটা বড় হলে একটা মন্তব্য বসে,
 * যা হাজিরার পর্দায় দেখা যায় — কেবল কলামে চাপা থাকে না।
 * (তুলনীয়: [[NobodyAsksTheDatabaseWhatDayItIs]] — কার ঘড়ি সত্যি।)
 */
final class AttendanceSync implements SyncsToDevices
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public static function module(): string
    {
        return 'hr';
    }

    public static function entityType(): string
    {
        return 'Attendance';
    }

    /**
     * *নিজের* হাজিরা দেওয়ার চাবি — "সবার হাজিরা দেখা" নয়।
     *
     * ⭐ দুইটা আলাদা কর্তৃত্ব: `hr.attendance.view` গোটা দলের হাজিরা দেখায়
     * (কে দেরি করেছে, কে ছুটিতে), আর সেটা মাঠকর্মীকে দিলে সুবিধার জন্য
     * গোপনীয়তা বিক্রি করা হত। `hr.attendance.self` কেবল নিজেরটা — প্রতিটা
     * ক্রেতার মাঠকর্মীর ঠিক এটাই দরকার, তাই এটা আলাদা চাবি।
     */
    public static function requiredPermission(): string
    {
        return 'hr.attendance.self';
    }

    /** ⛔ ফোন থেকে লেখার চাবি — নিজের হাজিরা, ওয়েবের একই চাবি ([[SyncsToDevices::requiredPushPermission()]]) */
    public static function requiredPushPermission(): ?string
    {
        return 'hr.attendance.self';
    }

    /**
     * ফোনে নিজের হাজিরাগুলো ফিরে আসে — কোন দিনগুলো পৌঁছেছে তা দেখা যায়।
     *
     * @return list<SyncRecord>
     */
    public function pull(User $user, ?Carbon $since, int $limit, ?SyncPosition $after = null): SyncBatch
    {
        $employee = $this->ownEmployee($user);

        if ($employee === null) {
            return SyncBatch::empty();
        }

        $query = Attendance::query()
            ->where('employee_id', $employee->id)
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit($limit);

        if ($since !== null) {
            $query->where('updated_at', '>', $since);
        }

        // ⭐ পরের পাতা — (সময়, id) জোড়ার পর থেকে ([[SyncPosition]], গ১৮)
        $after?->after($query, $query->qualifyColumn('updated_at'), $query->qualifyColumn('id'));

        $rows = $query->get();

        return SyncBatch::of($rows->map(fn (Attendance $attendance) => new SyncRecord(
            entityType: self::entityType(),
            entityId: (string) $attendance->public_id,
            payload: [
                'id' => (string) $attendance->public_id,
                'workDate' => $attendance->work_date->toDateString(),
                'status' => $attendance->status,
                'inTime' => $attendance->in_time,
                'outTime' => $attendance->out_time,
                'isLate' => (bool) $attendance->is_late,
                'remarks' => $attendance->remarks,
            ],
            updatedAt: $attendance->updated_at ?? $attendance->created_at ?? now(),
        ))->all(), $rows->count(), $limit, $rows->isEmpty() ? null : SyncPosition::of($rows->last()->updated_at, $rows->last()->id));
    }

    public function acceptsPush(): bool
    {
        return true;
    }

    /**
     * ফোনের তোলা এক দিনের হাজিরা — নিজের, আর কেবল একবার।
     *
     * ── কেন কেবল CREATE ─────────────────────────────────────────────
     * অফিস কোনো দিনের হাজিরা শুধরে থাকলে (যেমন অনুমোদিত ছুটি বসানো) একটা
     * পুরনো অফলাইন সারি সেটা নীরবে চাপা দিত। তাই ওই দিনের সারি থাকলে এটা
     * প্রত্যাখ্যান — সংশোধন নেটওয়ার্কে।
     */
    public function apply(User $user, PushedChange $change): string
    {
        if (! $change->isCreate()) {
            throw SyncRejection::conflict(__('hr::sync.attendance_edit_needs_network'));
        }

        $payload = $change->payload();

        $employee = $this->ownEmployee($user);

        if ($employee === null) {
            throw new SyncRejection(__('hr::sync.not_an_employee'));
        }

        /*
         * ⛔ চলে যাওয়া বা নিষ্ক্রিয় কর্মীর হাজিরা নয় — ec, Hr লাইন-নিরীক্ষা, ১৪ অক্টোবর ২০২৬ ([[AttendanceSyncTest]])। ⓘ লগইন খোলা
         * থাকলে ছাড়ার পরেও ফোন থেকে "উপস্থিত" বসত; দাবির একই নিয়ম ([[ExpenseClaimService::submit()]]): ছাড়ার দিন পর্যন্ত চলে।
         */
        if (! $employee->is_active || ($employee->leaving_date !== null && $employee->leaving_date->lt(Carbon::today()))) {
            throw new SyncRejection(__('hr::sync.employee_gone'));
        }

        /*
         * ⛔ মন্তব্য কেবল লেখা — একই নিরীক্ষা। ⓘ ফাইলটা `strict_types`, আর মন্তব্যের ঘর `?string`; ফোন সংখ্যা বা তালিকা পাঠালে
         * TypeError-এ পুরো সিঙ্ক ৫০০ দিত, বাকি সারিগুলোও আটকাত।
         */
        $remarks = $payload['remarks'] ?? null;

        if ($remarks !== null && ! is_string($remarks)) {
            throw new SyncRejection(__('hr::sync.attendance_remarks_text'));
        }

        /*
         * ⛔ কেবল নিজেরটা — চাবিটা (`hr.attendance.self`) ঠিক এটাই বলে।
         *
         * ফোন যদি অন্য কারো employee পাঠায়, চুপচাপ নিজেরটা বসিয়ে দেওয়া
         * হয় না — প্রত্যাখ্যান। নীরব সংশোধন পরে "আমার হাজিরা কে দিল"
         * প্রশ্নের জন্ম দিত। কিছু না পাঠালে নিজেরটাই ধরা হয়।
         */
        $claimed = trim((string) ($payload['employeeId'] ?? ''));

        if ($claimed !== '' && $claimed !== (string) $employee->public_id) {
            throw new SyncRejection(__('hr::sync.only_own_attendance'));
        }

        $date = trim((string) ($payload['workDate'] ?? ''));

        if ($date === '') {
            throw new SyncRejection(__('hr::sync.attendance_needs_date'));
        }

        /*
         * ⛔ কেবল আজকের দিন — পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬ (HR ৭; [[ThePhoneMarksOnlyTodayTest]])।
         * ⓘ ফোন যেকোনো দিন পাঠাতে পারত — গত মাসের কামাইয়ের দিন "উপস্থিত" বা আগামী সপ্তাহ আগেভাগে; বেতন সেই হাজিরা ধরেই কাটে।
         * পেছনের দিনের কোনো ছাড় (ব্যাক-উইন্ডো) এখনো কোথাও বসানো নেই, তাই কেবল সার্ভারের আজ; পুরনো দিন অফিস ওয়েবে বসান।
         */
        try {
            $day = Carbon::parse($date)->startOfDay();
        } catch (\Throwable) {
            throw new SyncRejection(__('hr::sync.attendance_needs_date'));
        }

        if (! $day->isSameDay(Carbon::today())) {
            throw new SyncRejection(__('hr::sync.attendance_only_today'));
        }

        $date = $day->toDateString();

        // ওই দিনের সারি আগে থেকে থাকলে সংশোধন নেটওয়ার্কে (mark() নিজে
        // upsert করত, তাই আগে দেখে নেওয়া — নাহলে অফিসের সংশোধন চাপা পড়ত)
        $already = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $date)
            ->exists();

        if ($already) {
            throw SyncRejection::conflict(__('hr::sync.attendance_already_marked'));
        }

        $status = (string) ($payload['status'] ?? Attendance::PRESENT);

        /*
         * ⛔ অবস্থা: উপস্থিত বা অনুপস্থিত; "ছুটি" কেবল অনুমোদিত ছুটির দিনে; "সাপ্তাহিক/সরকারি ছুটি" অফিস বসায় — একই পুনঃঅডিট (HR ৭)।
         * ⓘ আগে ফোন যা বলত তাই বসত; "ছুটি" বা "ছুটির দিন" বেতনে কাটে না, তাই কামাইয়ের দিনও নিজেই বেতনসহ করা যেত।
         */
        if (! in_array($status, [Attendance::PRESENT, Attendance::ABSENT, Attendance::LEAVE], true)) {
            throw new SyncRejection(__('hr::sync.attendance_status_office_only'));
        }

        if ($status === Attendance::LEAVE && ! LeaveApplication::query()->approved()
            ->where('employee_id', $employee->id)
            ->whereDate('from_date', '<=', $date)->whereDate('to_date', '>=', $date)->exists()) {
            throw new SyncRejection(__('hr::sync.attendance_leave_needs_approval'));
        }

        /*
         * ⛔ সময় সার্ভারের ঘড়িতে, দেরি সার্ভার বলে — একই পুনঃঅডিট (HR ৭)। ⓘ ফোনের পাঠানো ঢোকার-বেরোনোর সময় আর "দেরি নয়" ঘড়ি বদলে
         * যা খুশি বলা যেত। এখন ঢোকার সময় সার্ভার যখন পেল; বেরোনোর সময় অফিস বসায়। অফিসের শুরুর সময় কোথাও বসানো নেই, তাই দেরি
         * সার্ভার বিচার করতে পারে না — "দেরি নয়" বসে, অফিস ওয়েবে বদলায় ([[AttendanceService::markDay()]])।
         */
        $attendance = $this->attendance->mark($employee, $date, $status, [
            'in_time' => $status === Attendance::PRESENT ? now()->format('H:i:s') : null,
            'out_time' => null,
            'is_late' => false,
            // ⓘ ৫০০ অক্ষরে — ঘরের মাপ (Api/Sync নিরীক্ষা, ১৪ অক্টোবর ২০২৬); অ্যারে উপরে কারণসহ ফেরে
            'remarks' => $this->clockStampedRemark($remarks === null ? null : mb_substr($remarks, 0, 500), $date),
        ]);

        return (string) $attendance->public_id;
    }

    /** নিজের কর্মী-রেকর্ড — চলতি কোম্পানির scope-এ, `user_id` ধরে। */
    private function ownEmployee(User $user): ?Employee
    {
        return Employee::acrossBranches()->where('user_id', $user->id)->first();
    }

    /**
     * দাবি-করা দিন আর আজকের দিনের ফাঁক বড় হলে একটা মন্তব্য জুড়ে দেওয়া,
     * যাতে দেরিতে সিঙ্ক হওয়া হাজিরাটা পর্দায় চোখে পড়ে (কলামে চাপা না থাকে)।
     * কর্মীর নিজের মন্তব্য মুছি না — জুড়ি।
     */
    private function clockStampedRemark(?string $own, string $workDate): ?string
    {
        $daysLate = Carbon::parse($workDate)->startOfDay()->diffInDays(now()->startOfDay(), false);

        $note = $daysLate >= 1
            ? __('hr::sync.synced_days_late', ['days' => $daysLate])
            : null;

        $combined = trim(implode(' · ', array_filter([$own, $note])));

        return $combined !== '' ? $combined : null;
    }
}
