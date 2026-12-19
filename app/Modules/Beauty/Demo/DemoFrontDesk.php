<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Demo;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Engines\Waitlist\WaitlistEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Beauty\Customers\CorporateAccounts;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\CorporateAccount;
use App\Modules\Beauty\Models\ProfessionalBlock;
use App\Modules\Beauty\Models\SlotHold;
use App\Modules\Beauty\Models\WaitlistEntry;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ ডেস্কের যে তালিকাগুলো ডেমোতে খালি ছিল (abos-64-এর mgo হাঁটা, ২০ ডিসেম্বর ২০২৬; CO: "নিজের ধরনের খালি তালিকা ভরাও") —
 *   অপেক্ষার তালিকা, দলের বুকিং, কর্মীর ব্যস্ত সময়, অনলাইন বুকিংয়ের ব্র্যান্ড, আর প্রতিষ্ঠানের খাতা (কর্পোরেট)।
 *
 * ⓘ প্রতিটা পর্দার নিজের পথে: অপেক্ষা [[WaitlistEngine::add()]], দল [[BookingEngine::book()]] (একসাথে/পরপর — দলের পাতার একই
 *   ধাপ, [[GroupBookingController::store()]]), কর্পোরেট [[CorporateAccounts]]; ব্যস্ত সময় আর ব্র্যান্ডের পর্দাও সরাসরি সারি বসায়,
 *   এখানেও তাই — পর্দার একই পরীক্ষা (ব্যস্ত সময় বুকিংয়ের উপর পড়ে না, ব্র্যান্ডের ঠিকানা অন্য কোম্পানির নয়)।
 * ⛔ কোনোটা বাইরে কিছু পাঠায় না — অপেক্ষার খবর যায় কেবল কেউ বুকিং বাতিল করলে, এখানে কিছু বাতিল হয় না।
 * ⓘ বারবার চালানো নিরাপদ: প্রতিটা ভাগ নিজের চিহ্ন দেখে (নোট "নমুনা …", দলের idempotency key, ব্র্যান্ডের ঠিকানা, খাতার গ্রাহক)।
 */
trait DemoFrontDesk
{
    /**
     * @return array<string, int|string>
     */
    private function frontDesk(Company $company, ?int $by): array
    {
        // ⓘ প্রতিটা ভাগ নিজের savepoint-এ — একটা আটকালে (যেমন সদস্য আগেই অন্য খাতায়) কেবল সেটা ফেরে, কারণসহ; গোটা ডেমো নয়
        $part = function (callable $work): int|string {
            try {
                return DB::transaction($work);
            } catch (\Illuminate\Validation\ValidationException|\App\Core\Engines\Waitlist\WaitlistRefused $e) {
                return 'skipped: '.$e->getMessage();
            }
        };

        return [
            'waitlist' => $part(fn (): int => $this->waitlist($by)),
            'groups' => $part(fn (): int => $this->groups($by)),
            'blocks' => $part(fn (): int => $this->blocks($by)),
            'brand' => $part(fn (): int|string => $this->brand($company)),
            'corporate' => $part(fn (): int => $this->corporate($by)),
        ];
    }

    private function branchTz(int $branch): string
    {
        return (string) (BranchProfile::query()->where('branch_id', $branch)->value('timezone') ?: 'Asia/Dhaka');
    }

    /** তিনজন অতিথি অপেক্ষায় — চাওয়া সেবা, পছন্দের দিন-সময়; প্রতিটা শাখার নিজের তালিকায় */
    private function waitlist(?int $by): int
    {
        $made = 0;
        $wants = [[0, 3, 'FACIAL', 2, '16:00', '19:00', 'নমুনা — সন্ধ্যায় হলে ভালো'], [0, 4, 'KERATIN', 3, '11:00', '15:00', 'নমুনা — শনিবার ছুটি'],
            [1, 5, 'MASSAGE', 2, '12:00', '18:00', 'নমুনা — যেকোনো কর্মী চলবে']];
        foreach ($wants as [$branchIndex, $guest, $code, $days, $from, $to, $note]) {
            $branch = $this->branches[$branchIndex] ?? null;
            if ($branch === null || WaitlistEntry::query()->withoutGlobalScope('user-branch')->where('note', $note)->exists()) {
                continue;
            }
            $tz = $this->branchTz($branch);
            $day = CarbonImmutable::today($tz)->addDays($days)->toDateString();
            CompanyContext::inBranch($branch, fn (): int => app(WaitlistEngine::class)->add($branch, $this->customers[$guest], $this->services[$code], null,
                CarbonImmutable::parse($day.' '.$from, $tz), CarbonImmutable::parse($day.' '.$to, $tz), $by, $note));
            $made++;
        }

        return $made;
    }

    /** দুইটা দলের বুকিং — বিয়ের কনের দল একসাথে, আর দুই বান্ধবী পরপর; অতিথির নাম প্রতিটা লাইনে */
    private function groups(?int $by): int
    {
        $made = 0;
        $groups = [
            ['নমুনা — কনের দল (রিয়া)', 'together', 2, 6, [['রিয়া (কনে)', 'BLOW'], ['মিম (বোন)', 'MANI'], ['তিশা (বান্ধবী)', 'FACIAL']]],
            ['নমুনা — দুই বান্ধবী', 'sequential', 3, 7, [['সাদিয়া', 'CUT'], ['নিপা', 'CUT']]],
        ];
        foreach ($groups as $n => [$name, $mode, $days, $guest, $people]) {
            $key = 'bwdemo:group:'.$n;
            if (Appointment::query()->where('idempotency_key', $key)->exists()) {
                continue;
            }
            $branch = $this->branches[0];
            $lines = array_map(fn (array $p): array => ['service_id' => $this->services[$p[1]]], $people);
            $together = $mode === 'together';
            $free = $this->booking->freeStarts($branch, $lines, CarbonImmutable::today($this->branchTz($branch))->addDays($days), $together, 15, 60);
            if ($free === []) {
                continue;
            }
            $pick = $free[min(count($free) - 1, 4)];
            $placed = array_map(fn ($l, array $p): array => ['service_id' => $this->services[$p[1]], 'professional_id' => $l->professionalId], $pick['lines'], $people);
            try {
                DB::transaction(function () use ($branch, $guest, $pick, $placed, $together, $by, $key, $people, $name, $mode): void {
                    $id = $this->booking->book(new BookingRequest(companyId: (int) CompanyContext::id(), branchId: $branch, customerId: $this->customers[$guest],
                        channel: 'desk', startsAt: $pick['starts_at'], lines: $placed, parallel: $together, createdBy: $by, notes: 'demo'), $key);
                    foreach (AppointmentLine::query()->where('appointment_id', $id)->orderBy('id')->pluck('id')->values() as $i => $lineId) {
                        AppointmentLine::query()->whereKey($lineId)->update(['guest_name' => $people[$i][0] ?? null]);
                    }
                    Appointment::query()->whereKey($id)->update(['group_name' => $name, 'group_mode' => $mode]);
                });
            } catch (SlotTaken) {
                continue;
            }
            $made++;
        }

        return $made;
    }

    /** তিনজন কর্মীর ব্যস্ত সময় (প্রশিক্ষণ, ডাক্তার, পণ্যের প্রদর্শনী) — যেখানে আগে থেকে বুকিং আছে সেখানে নয় (পর্দার একই পরীক্ষা) */
    private function blocks(?int $by): int
    {
        $made = 0;
        $plan = [[0, 9, '10:00', '12:00', 'নমুনা — কেরাটিনের প্রশিক্ষণ'], [1, 10, '15:00', '16:30', 'নমুনা — ডাক্তারের কাছে'], [2, 11, '11:00', '13:00', 'নমুনা — নতুন পণ্যের প্রদর্শনী']];
        $people = array_values($this->people);
        foreach ($plan as [$who, $days, $from, $to, $reason]) {
            $pro = $people[$who] ?? null;
            if ($pro === null || ProfessionalBlock::query()->where('professional_id', $pro)->where('reason', $reason)->exists()) {
                continue;
            }
            $tz = $this->branchTz($this->branches[0]);
            $day = CarbonImmutable::today($tz)->addDays($days)->toDateString();
            $start = CarbonImmutable::parse($day.' '.$from, $tz)->utc();
            $end = CarbonImmutable::parse($day.' '.$to, $tz)->utc();
            $clash = SlotHold::query()->where('holder', 'pro')->where('holder_id', $pro)
                ->where('slot_minute', '>=', $start->toDateTimeString())->where('slot_minute', '<', $end->toDateTimeString())
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()->utc()->toDateTimeString()))
                ->exists();
            if ($clash) {
                continue;
            }
            ProfessionalBlock::query()->create(['professional_id' => $pro, 'starts_at' => $start->toDateTimeString(), 'ends_at' => $end->toDateTimeString(),
                'reason' => $reason, 'created_by' => $by]);
            $made++;
        }

        return $made;
    }

    /**
     * অনলাইন বুকিংয়ের ব্র্যান্ড — নিজের ঠিকানা (/book/{ঠিকানা}), দুই শাখা তার নিচে। ⓘ ঠিকানা সব কোম্পানিতে একটাই হয় — অন্য কোম্পানির
     * হলে বাদ (কারণসহ); শাখায় আগে থেকে অন্য ব্র্যান্ড থাকলে সেটা বদলায় না।
     *
     * @return int|string
     */
    private function brand(Company $company): int|string
    {
        $slug = 'demo-'.strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($company->code ?? $company->id)));
        $slug = trim($slug, '-');
        $other = Brand::query()->withoutGlobalScopes()->where('booking_slug', $slug)->first();
        if ($other !== null && (int) $other->company_id !== (int) $company->id) {
            return 'skipped: the booking address '.$slug.' belongs to another company';
        }
        $made = 0;
        $brand = $other;
        if ($brand === null) {
            $brand = Brand::query()->create(['name_en' => (string) $company->name_en, 'name_bn' => $company->name_bn ?? null, 'booking_slug' => $slug, 'active' => true]);
            $made = 1;
        }
        foreach ($this->branches as $branch) {
            BranchProfile::query()->where('branch_id', $branch)->whereNull('brand_id')->update(['brand_id' => $brand->id]);
        }

        return $made;
    }

    /** একটা প্রতিষ্ঠানের খাতা (কর্মীদের সাজ, মাসে জনপ্রতি সীমা) আর তার তিনজন সদস্য */
    private function corporate(?int $by): int
    {
        $branch = $this->branches[0];

        return (int) CompanyContext::inBranch($branch, function () use ($branch, $by): int {
            // ⓘ সেলুনের ডেমো বিজনেসে প্রতিষ্ঠানটা আগেই আছে (salon.php-র SHB-C-011); নমুনা সালনে নেই — তখন নিজের নম্বরে খোলা হয়
            $companyId = Customer::query()->where('code', 'SHB-C-011')->value('id')
                ?? app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), $this->phone('5550901'), 'Meghna Software Ltd (staff grooming)', $branch);
            if ($companyId === null || CorporateAccount::query()->where('customer_id', $companyId)->exists()) {
                return 0;
            }
            $customer = Customer::query()->withoutGlobalScopes()->find($companyId);
            if ($customer === null) {
                return 0;
            }
            $corporate = app(CorporateAccounts::class);
            $account = $corporate->open($customer, '3000', $by);
            foreach ([6, 7, 8] as $guest) {
                $phone = (string) Customer::query()->withoutGlobalScopes()->whereKey($this->customers[$guest])->value('phone');
                if ($phone !== '') {
                    $corporate->addMember($account, $phone, null, $by);
                }
            }

            return 1;
        });
    }
}
