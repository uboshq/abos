<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\Actor;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ S6 ধাপ ৩ — মাঠের সেবা (পরিকল্পনার অংশ ১৪; ServiceM8/Salesforce Field Service-এর মতো সাধারণ ধারা)।
 *
 * ⓘ সময় দেওয়া: খোলা জবে, একজন টেকনিশিয়ান, দিন-সময় আর কতক্ষণ; একই টেকনিশিয়ানের একই সময়ে আরেকটা খোলা যাওয়া থাকলে আটকায়।
 * ⓘ টেকনিশিয়ান: পথে → পৌঁছেছি (ফোনের অবস্থান দিলে বসে) → শেষ, গ্রাহকের নাম আর সই নিয়ে; না পারলে "হয়নি" আর কারণ।
 * ⛔ সই ছাড়া "শেষ" হয় না — এটাই সাইটে কাজ বুঝে পাওয়ার প্রমাণ।
 */
final class FieldService
{
    /** ⓘ সইয়ের ছবির সীমা (base64 PNG) — ফোনের পর্দার সইয়ে ৩০–৮০ KB হয় */
    public const SIGNATURE_MAX = 400000;

    /** @param  array{technician_id: int, address: string, contact_phone?: ?string, scheduled_at: string, duration_minutes?: ?int, purpose?: ?string}  $data */
    public function schedule(JobCard $job, array $data): FieldVisit
    {
        if (! $job->isOpen()) {
            throw ValidationException::withMessages(['scheduled_at' => __('service::validation.job_closed')]);
        }
        $technician = Technician::query()->where('is_active', true)->find($data['technician_id']);
        if ($technician === null) {
            throw ValidationException::withMessages(['technician_id' => __('service::validation.technician_inactive')]);
        }
        $start = Carbon::parse($data['scheduled_at']);
        // ⛔ abos-64 (ফাঁক ৬০) — ছুটির দিনের ভেতরে ভিজিট নয়
        if ($technician->off_until !== null && $technician->onLeave() && $start->copy()->startOfDay()->lte($technician->off_until)) {
            throw ValidationException::withMessages(['technician_id' => __('service::validation.technician_on_leave', ['date' => $technician->off_until->format('d/m/Y')])]);
        }
        $minutes = max(15, min(720, (int) ($data['duration_minutes'] ?? 60)));
        // ⭐ ফাঁক ৩৩৮ — কোম্পানির ছুটির দিনে কেবল জরুরি ভিজিট
        if (! (bool) ($data['emergency'] ?? false) && in_array($start->toDateString(), self::holidays(), true)) {
            throw ValidationException::withMessages(['scheduled_at' => __('service::validation.visit_on_holiday', ['date' => $start->format('d/m/Y')])]);
        }
        $this->assertFree($technician->id, $start, $minutes, null);
        $this->assertRoom($technician, $start, 'technician_id'); // ⭐ ফাঁক ৩৩৬
        // ⭐ ফাঁক ৩২৯ — সহকারী: চালু, প্রধান নন, ছুটিতে নন, সেই সময়ে ফাঁকা
        $helper = null;
        if (($data['helper_technician_id'] ?? null) !== null) {
            $helper = Technician::query()->where('is_active', true)->find($data['helper_technician_id']);
            if ($helper === null || (int) $helper->id === (int) $technician->id) {
                throw ValidationException::withMessages(['helper_technician_id' => __('service::validation.visit_helper_invalid')]);
            }
            if ($helper->off_until !== null && $helper->onLeave() && $start->copy()->startOfDay()->lte($helper->off_until)) {
                throw ValidationException::withMessages(['helper_technician_id' => __('service::validation.technician_on_leave', ['date' => $helper->off_until->format('d/m/Y')])]);
            }
            $this->assertFree((int) $helper->id, $start, $minutes, null, 'helper_technician_id');
            $this->assertRoom($helper, $start, 'helper_technician_id');
        }
        [$surcharge, $reason] = self::surcharge($start, $minutes, (bool) ($data['emergency'] ?? false));

        return DB::transaction(function () use ($job, $technician, $helper, $data, $start, $minutes, $surcharge, $reason): FieldVisit {
            $visit = FieldVisit::query()->create([
                'branch_id' => $job->branch_id, 'job_card_id' => $job->id, 'technician_id' => $technician->id,
                'address' => $data['address'], 'contact_phone' => $data['contact_phone'] ?? null,
                'scheduled_at' => $start, 'duration_minutes' => $minutes, 'state' => FieldVisit::PLANNED,
                'purpose' => $data['purpose'] ?? null, 'created_by' => Actor::userId(),
                'surcharge' => $surcharge, 'surcharge_reason' => $reason, 'helper_technician_id' => $helper?->id,
            ]);
            // ⭐ ফাঁক ৭৯ — ভ্যানওয়ালা টেকনিশিয়ান: কাজের ধরা যন্ত্রাংশ এখন থেকে তাঁর ভ্যানে ([[JobParts::warehouseFor()]])
            if ($technician->van_warehouse_id !== null && $job->sales_invoice_id === null && $job->parts_issued_at === null) {
                app(JobParts::class)->reserve(JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id));
            }

            return $visit;
        });
    }

    /**
     * ⭐ ফাঁক ১২৫ — গ্রাহকের কারণে: ব্যর্থ ভিজিট (বাসায় নেই) = `service.no_show_fee`; বাতিল কেবল ভিজিটের
     *   `service.late_cancel_hours` ঘণ্টার ভেতরে হলে = `service.late_cancel_fee` (আগে জানালে ফি নেই)। ০ = নেই। বসার দিনের দরে লেখা।
     *   ⓘ ফি মাফ করা = ছাড় — তাই মাফের বোতাম নেই; "গ্রাহকের কারণে" টিক না দিলেই ফি বসে না।
     *
     * @return array{0: string, 1: ?string}
     */
    public static function penalty(FieldVisit $visit, bool $cancel): array
    {
        $settings = app(\App\Core\Services\SettingsService::class);
        $money = fn (string $key): string => bcadd(self::nonNegative($settings->get($key, 0)), '0', 4);
        if (! $cancel) {
            $fee = $money('service.no_show_fee');

            return bccomp($fee, '0', 4) > 0 ? [$fee, 'no_show'] : ['0', null];
        }
        $hours = max(0, (int) $settings->get('service.late_cancel_hours', 0));
        $fee = $money('service.late_cancel_fee');
        $late = $hours > 0 && Carbon::now()->gte($visit->scheduled_at->copy()->subHours($hours));

        return $late && bccomp($fee, '0', 4) > 0 ? [$fee, 'late_cancel'] : ['0', null];
    }

    /**
     * ⭐ ফাঁক ১২৩ — বাড়তি চার্জ: জরুরি হলে `service.emergency_fee`; নইলে ভিজিটের কোনো অংশ খোলা সময়ের বাইরে পড়লে
     *   `service.after_hours_fee` ([[OpenHours]] — খোলা সময় ঠিক করা না থাকলে সবই খোলা, চার্জ নেই)। দুটো একসাথে নয়, বড়টা।
     *   ⓘ বসার দিনের দরে লেখা থাকে — পরে সেটিং বদলালে পুরনো ভিজিট বদলায় না।
     *
     * @return array{0: string, 1: ?string}
     */
    public static function surcharge(Carbon $start, int $minutes, bool $emergency): array
    {
        $settings = app(\App\Core\Services\SettingsService::class);
        $money = fn (string $key): string => bcadd(self::nonNegative($settings->get($key, 0)), '0', 4);
        $emergencyFee = $money('service.emergency_fee');
        if ($emergency && bccomp($emergencyFee, '0', 4) > 0) {
            return [$emergencyFee, 'emergency'];
        }
        $late = \App\Modules\Service\Support\OpenHours::secondsBetween($start, $start->copy()->addMinutes($minutes)) < $minutes * 60;
        $lateFee = $money('service.after_hours_fee');

        return $late && bccomp($lateFee, '0', 4) > 0 ? [$lateFee, 'after_hours'] : ['0', null];
    }

    public function start(FieldVisit $visit): void
    {
        $this->move($visit, [FieldVisit::PLANNED], ['state' => FieldVisit::ON_THE_WAY, 'started_at' => Carbon::now()]);
    }

    /** @param  array<int|string, mixed>  $safety  ⭐ ফাঁক ৩২৮ — নিরাপত্তা-তালিকার ক্রম => "1" (নিশ্চিত) */
    public function arrive(FieldVisit $visit, ?string $lat, ?string $lng, array $safety = [], ?string $hazard = null): void
    {
        $fill = ['state' => FieldVisit::ARRIVED, 'arrived_at' => Carbon::now()];
        // ⭐ ফাঁক ৩২৮ — তালিকা থাকলে প্রতিটা কথা নিশ্চিত না করে "পৌঁছেছি" নয়; বিপদের কথা থাকলে লেখা
        $list = self::safetyList();
        foreach ($list as $i => $item) {
            if ((string) ($safety[$i] ?? '') !== '1') {
                throw ValidationException::withMessages(['safety.'.$i => __('service::validation.visit_safety_needed', ['item' => $item])]);
            }
        }
        $hazard = $hazard === null ? null : (trim($hazard) === '' ? null : trim($hazard));
        $fill += ['safety' => $list === [] ? null : $list, 'hazard_note' => $hazard];
        // ⓘ abos-64 (fc20) — অবস্থান লেখা যেমন এসেছে (decimal:7), সীমা bccomp-এ; সংখ্যা না হলে বাদ
        $lat = \App\Core\Support\PlainNumber::from($lat);
        $lng = \App\Core\Support\PlainNumber::from($lng);
        if ($lat !== null && $lng !== null && bccomp(ltrim($lat, '-'), '90', 7) <= 0 && bccomp(ltrim($lng, '-'), '180', 7) <= 0) {
            $fill += ['latitude' => $lat, 'longitude' => $lng];
        }
        $this->move($visit, [FieldVisit::PLANNED, FieldVisit::ON_THE_WAY], $fill);
    }

    /** @param  array<int|string, string>  $checks  ⭐ ফাঁক ৬৮ — চেকলিস্টের ক্রম => ফল ([[JobCard::CHECK_RESULTS]]) */
    public function finish(FieldVisit $visit, string $workDone, string $signer, string $signature, array $checks = [], ?string $listHash = null): void
    {
        if (! self::isSignature($signature)) {
            throw ValidationException::withMessages(['signature' => __('service::validation.signature_needed')]);
        }
        // ⭐ ফাঁক ৬৮ — তালিকার প্রতিটা কথার ফল লাগবে; সেটিং চালু থাকলে "পরের" ছবি ছাড়া শেষ নয়
        // ⓘ ফর্ম খোলার পরে তালিকা বদলালে পুরনো ফর্মের উত্তর ভুল কথায় বসত — তালিকার hash মিলতে হবে (abos-64)
        $list = self::checklist($visit);
        if (($list !== [] || $listHash !== null) && $listHash !== self::checklistHash($list)) {
            throw ValidationException::withMessages(['checks' => __('service::validation.visit_checklist_changed')]);
        }
        $answers = [];
        foreach ($list as $i => $item) {
            $result = $checks[$i] ?? null;
            if (! in_array($result, JobCard::CHECK_RESULTS, true)) {
                throw ValidationException::withMessages(['checks.'.$i => __('service::validation.visit_check_needed', ['item' => $item])]);
            }
            $answers[] = ['item' => $item, 'result' => $result];
        }
        if ((bool) app(\App\Core\Services\SettingsService::class)->get('service.field.after_photo', false) && self::photos($visit)['after'] === 0) {
            throw ValidationException::withMessages(['photo' => __('service::validation.visit_photo_needed')]);
        }
        DB::transaction(function () use ($visit, $answers, $workDone, $signer, $signature): void {
            $this->move($visit, [FieldVisit::ARRIVED], [
                'checks' => $answers === [] ? null : $answers,
                'state' => FieldVisit::DONE, 'finished_at' => Carbon::now(), 'work_done' => $workDone,
                'signer_name' => $signer, 'signature' => $signature, 'finished_by' => Actor::userId(),
            ]);
            $this->partsFollow($visit);
        });
    }

    public function fail(FieldVisit $visit, string $reason, bool $cancel, bool $customerFault = false): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['fail_reason' => __('service::validation.reason_needed')]);
        }
        [$penalty, $why] = $customerFault ? self::penalty($visit, $cancel) : ['0', null];
        DB::transaction(function () use ($visit, $reason, $cancel, $penalty, $why): void {
            $this->move($visit, FieldVisit::OPEN, [
                'state' => $cancel ? FieldVisit::CANCELLED : FieldVisit::FAILED, 'finished_at' => Carbon::now(),
                'fail_reason' => $reason, 'finished_by' => Actor::userId(),
                'penalty' => $penalty, 'penalty_reason' => $why, // ⭐ ফাঁক ১২৫
            ]);
            $this->partsFollow($visit);
        });
    }

    /**
     * ⛔ abos-64 (৭৯ ক/খ) — ভিজিট খোলা না থাকলে ([[JobParts::vanFor()]] কেবল খোলা ভিজিটে ভ্যান দেয়) ভ্যানে ধরা যন্ত্রাংশ
     *   আবার ধরা হয় যেখান থেকে এখন যাবে — নইলে মাল ভ্যানে আটকে থাকত আর বিল আসত শাখার গুদাম থেকে। ⓘ বিল বা দেওয়া হয়ে গেলে কিছু নয়।
     */
    private function partsFollow(FieldVisit $visit): void
    {
        $hadVan = Technician::query()->withoutGlobalScopes()->whereKey((int) $visit->technician_id)->value('van_warehouse_id') !== null;
        /** @var JobCard|null $job */
        $job = JobCard::query()->withoutGlobalScopes()->lockForUpdate()->find((int) $visit->job_card_id);
        if ($hadVan && $job !== null && $job->sales_invoice_id === null && $job->parts_issued_at === null) {
            app(JobParts::class)->reserve($job);
        }
    }

    /**
     * ⭐ ফাঁক ৯৫ (১৯ ডিসেম্বর ২০২৬) — টেকনিশিয়ানের দিনের পথ: স্থানাঙ্কওয়ালা খোলা ভিজিট, প্রথম নির্ধারিতটা থেকে শুরু করে
     *   প্রতিবার সবচেয়ে কাছেরটা (nearest neighbour — ছোট তালিকায় যথেষ্ট ভালো), সর্বোচ্চ ১০টা; ম্যাপে পুরো পথের লিংক।
     *   ⓘ বাইরের কোনো সেবা ডাকা হয় না — কেবল লিংক, খোলেন যিনি চাপেন।
     *
     * @param  iterable<FieldVisit>  $visits
     * @return array{order: list<FieldVisit>, url: ?string}
     */
    public static function route(iterable $visits): array
    {
        // ⓘ রিভিউ (abos-64): স্থানাঙ্ক নেই বা ০,০ — পথে বসে না, কিন্তু কয়টা বাদ গেল তা জানানো হয়
        $left = [];
        $skipped = 0;
        foreach ($visits as $v) {
            if (! in_array($v->state, FieldVisit::OPEN, true)) {
                continue;
            }
            if ($v->latitude === null || $v->longitude === null || (abs((float) $v->latitude) < 0.0001 && abs((float) $v->longitude) < 0.0001)) {
                $skipped++;

                continue;
            }
            $left[] = $v;
        }
        usort($left, fn (FieldVisit $a, FieldVisit $b): int => $a->scheduled_at <=> $b->scheduled_at);
        $left = array_slice($left, 0, 10);
        if ($left === []) {
            return ['order' => [], 'url' => null, 'skipped' => $skipped];
        }
        // ⛔ রিভিউ (abos-64): গ্রাহককে বলা সময় আগে — একই ঘণ্টায় বুক করা ভিজিটগুলোর মধ্যেই কাছেরটা আগে
        $slots = [];
        foreach ($left as $v) {
            $slots[\Illuminate\Support\Carbon::parse($v->scheduled_at)->format('Y-m-d H')][] = $v;
        }
        ksort($slots);
        $order = [];
        foreach ($slots as $slot) {
            while ($slot !== []) {
                $last = $order === [] ? null : $order[count($order) - 1];
                if ($last !== null) {
                    usort($slot, fn (FieldVisit $a, FieldVisit $b): int => self::km($last, $a) <=> self::km($last, $b));
                }
                $order[] = array_shift($slot);
            }
        }
        $url = count($order) < 2 ? null : 'https://www.google.com/maps/dir/'
            .implode('/', array_map(fn (FieldVisit $v): string => round((float) $v->latitude, 6).','.round((float) $v->longitude, 6), $order));

        return ['order' => $order, 'url' => $url, 'skipped' => $skipped];
    }

    /** ⓘ দুই ভিজিটের সরল দূরত্ব, কিমি (haversine) */
    private static function km(FieldVisit $a, FieldVisit $b): float
    {
        [$la1, $lo1, $la2, $lo2] = array_map('deg2rad', [(float) $a->latitude, (float) $a->longitude, (float) $b->latitude, (float) $b->longitude]);
        $h = sin(($la2 - $la1) / 2) ** 2 + cos($la1) * cos($la2) * sin(($lo2 - $lo1) / 2) ** 2;

        return 12742 * asin(min(1.0, sqrt($h)));
    }

    /** ⓘ কেবল পর্দার আঁকা PNG — অন্য কিছু (SVG, লিংক) নয়, যাতে দেখানোর সময় কিছু চলে না */
    /**
     * ⭐ ফাঁক ৬৮ — কোম্পানির ভিজিট-চেকলিস্ট (সেটিং `service.field.checklist`, কমা বা নতুন লাইনে আলাদা; খালি = চেকলিস্ট নেই)
     *
     * @return list<string>
     */
    /**
     * @return list<string> ⭐ ফাঁক ৩৩৮ — কোম্পানির ছুটির দিন (সেটিং `service.field.holidays`, এক লাইনে একটা YYYY-MM-DD; ঈদ, পূজা, বিজয় দিবস …) —
     *   ভুল লেখা লাইন বাদ পড়ে
     */
    public static function holidays(): array
    {
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.field.holidays', '');

        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $raw) ?: []),
            fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4))));
    }

    /** @return list<string> ⭐ ফাঁক ৩২৮ — কোম্পানির নিরাপত্তা-তালিকা (সেটিং `service.field.safety_checks`, এক লাইনে এক কথা; ফাঁকা = বন্ধ) */
    public static function safetyList(): array
    {
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.field.safety_checks', '');
        $items = array_values(array_filter(array_map(fn (string $s): string => mb_substr(trim($s), 0, 100), preg_split('/\R+/', $raw) ?: []), fn (string $s): bool => $s !== ''));

        return array_slice($items, 0, 15);
    }

    public static function checklist(?FieldVisit $visit = null): array
    {
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.field.checklist', '');
        // ⭐ ফাঁক ৩১০ — কাজটা কোনো বসানো যন্ত্রের হলে তার নিজের তালিকা কোম্পানির তালিকার পরে
        $machine = $visit === null ? null : \App\Modules\Service\Models\Equipment::query()
            ->whereKey((int) JobCard::query()->withoutGlobalScopes()->whereKey((int) $visit->job_card_id)->value('equipment_id'))->value('checklist');
        if (is_string($machine) && trim($machine) !== '') {
            $raw .= "\n".$machine;
        }
        // ⓘ কেবল নতুন লাইনে আলাদা — একটা কথার ভেতরে কমা থাকতে পারে (abos-64)
        $items = array_values(array_filter(array_map(fn (string $s): string => mb_substr(trim($s), 0, 100), preg_split('/\R+/', $raw) ?: []), fn (string $s): bool => $s !== ''));

        return array_slice($items, 0, 20);
    }

    /** @param  list<string>  $list */
    public static function checklistHash(array $list): string
    {
        return hash('sha256', (string) json_encode($list, JSON_UNESCAPED_UNICODE));
    }

    /** ⭐ ফাঁক ৬৮ — ভিজিটের নিজের ছবির খাতায় একটা কাগজ যোগ (নাম দিয়ে নয়, নম্বর দিয়ে চেনা; abos-64) */
    public function keepPhoto(FieldVisit $visit, string $when, int $attachmentId): void
    {
        DB::transaction(function () use ($visit, $when, $attachmentId): void {
            /** @var FieldVisit $locked */
            $locked = FieldVisit::acrossBranches()->lockForUpdate()->findOrFail($visit->id);
            $ids = (array) ($locked->photo_ids ?? []);
            $ids[$when] = [...array_map('intval', (array) ($ids[$when] ?? [])), $attachmentId];
            $locked->forceFill(['photo_ids' => $ids])->save();
        });
    }

    /**
     * ⭐ ফাঁক ৬৮ — ভিজিটের আগে/পরের ছবি কয়টা (ভিজিটের নিজের `photo_ids`; নাম কেবল কাজের কাগজের তালিকায় পড়ার সুবিধা)
     *
     * @return array{before: int, after: int}
     */
    public static function photos(FieldVisit $visit): array
    {
        $out = [];
        $ids = (array) ($visit->fresh()?->photo_ids ?? []);
        foreach (['before', 'after'] as $when) {
            // ⓘ ভিজিটের নিজের খাতার নম্বর, আর কাগজটা এখনো আছে (সরানো হলে গোনা নয়)
            $out[$when] = \App\Models\Attachment::query()->where('source_entity', JobCard::drillSourceType())
                ->where('source_entity_id', (int) $visit->job_card_id)->whereKey(array_map('intval', (array) ($ids[$when] ?? [])))->count();
        }

        return $out;
    }

    public static function photoPrefix(FieldVisit $visit, string $when): string
    {
        return 'visit'.$visit->id.'-'.$when.'-';
    }

    public static function isSignature(string $value): bool
    {
        if (strlen($value) > self::SIGNATURE_MAX || ! str_starts_with($value, 'data:image/png;base64,')) {
            return false;
        }
        $raw = base64_decode(substr($value, 22), true);

        return $raw !== false && strlen($raw) > 200 && str_starts_with($raw, "\x89PNG\r\n\x1a\n");
    }

    /** ⭐ ফাঁক ৩৩৬ — সেদিন তাঁর (প্রধান বা সহকারী) চালু ভিজিট সীমায় পৌঁছালে আর নয় */
    private function assertRoom(Technician $technician, Carbon $start, string $field): void
    {
        // ⭐ ফাঁক ৩৩৭ — কাজের দিন নয়
        if (! $technician->worksOn($start)) {
            throw ValidationException::withMessages([$field => __('service::validation.technician_day_off', ['day' => __('service::field.weekday_is.'.$start->dayOfWeekIso)])]);
        }
        $cap = (int) ($technician->max_visits_per_day ?? 0);
        if ($cap < 1) {
            return;
        }
        $n = FieldVisit::query()->where(fn ($q) => $q->where('technician_id', $technician->id)->orWhere('helper_technician_id', $technician->id))
            ->whereNotIn('state', [FieldVisit::CANCELLED, FieldVisit::FAILED])->whereDate('scheduled_at', $start->toDateString())->count();
        if ($n >= $cap) {
            throw ValidationException::withMessages([$field => __('service::validation.technician_day_full', ['n' => $cap, 'date' => $start->format('d/m/Y')])]);
        }
    }

    private function assertFree(int $technicianId, Carbon $start, int $minutes, ?int $except, string $field = 'scheduled_at'): void
    {
        $end = $start->copy()->addMinutes($minutes);
        // ⭐ ফাঁক ৩২৯ — প্রধান বা সহকারী, দুভাবেই তাঁর সময় আটকে থাকে
        $clash = FieldVisit::query()->where(fn ($q) => $q->where('technician_id', $technicianId)->orWhere('helper_technician_id', $technicianId))->whereIn('state', FieldVisit::OPEN)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->where('scheduled_at', '<', $end)
            ->whereBetween('scheduled_at', [$start->copy()->subHours(12), $end])
            ->get()
            ->first(fn (FieldVisit $v) => $v->scheduled_at->copy()->addMinutes($v->duration_minutes)->gt($start));
        if ($clash !== null) {
            throw ValidationException::withMessages([$field => __('service::validation.technician_busy', ['time' => $clash->scheduled_at->format('d/m H:i')])]);
        }
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $fill
     */
    private function move(FieldVisit $visit, array $from, array $fill): void
    {
        DB::transaction(function () use ($visit, $from, $fill): void {
            /** @var FieldVisit $locked */
            $locked = FieldVisit::acrossBranches()->lockForUpdate()->findOrFail($visit->id);
            if (! in_array($locked->state, $from, true)) {
                throw ValidationException::withMessages(['state' => __('service::validation.visit_moved')]);
            }
            $locked->forceFill($fill)->save();
            $visit->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** ⓘ সেটিংয়ের হার/টাকা — ঋণাত্মক বা অঙ্ক নয় এমন হলে শূন্য; float ছাড়াই */
    private static function nonNegative(mixed $value): string
    {
        return is_numeric($value) && bccomp((string) $value, '0', 6) > 0 ? (string) $value : '0';
    }
}
