<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\LeadIntake;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\DealRegistration;
use App\Modules\Crm\Models\Partner;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনার পোর্টাল আর ডিল রেজিস্ট্রেশন (Salesforce PRM, HubSpot partner deal registration)।
 *
 * ── দরজা ──────────────────────────────────────────────────────────────
 * পার্টনারের ব্যক্তিগত লিংক (৪০ অক্ষর; ডাটাবেজে কেবল sha256) কোম্পানি চেনায়, নিজের পাসওয়ার্ড মানুষটাকে।
 * প্রথম পাসওয়ার্ড পার্টনার নিজে বসান, আমন্ত্রণ ৭ দিনের; কর্মী কখনো পাসওয়ার্ড দেখেন না। নতুন লিংক দিলে আগের লিংক আর
 * পাসওয়ার্ড দুটোই বাতিল, আর খোলা সেশনও (সেশনে পাসওয়ার্ডের ছাপ রাখা, না মিললে বের করে দেওয়া)।
 *
 * ── রেজিস্ট্রেশন ──────────────────────────────────────────────────────
 * জমার সময় একই ফোন মেলানো (অঙ্কের শেষ ১০টা): অন্য পার্টনারের খোলা বা সুরক্ষিত রেজিস্ট্রেশন, খোলা লিড, বা চেনা গ্রাহক —
 * পতাকা বসে, কর্মী দেখে সিদ্ধান্ত নেন। অনুমোদন সারি তালা দিয়ে: লিড খোলে ([[LeadIntake]], মালিক = পার্টনারের দেখভালকারী)
 * আর ৯০ দিনের সুরক্ষা। সুরক্ষার মধ্যে একই ফোনের দ্বিতীয় অনুমোদন হয় না — প্রথম রেজিস্ট্রেশনই জেতে।
 */
final class PartnerDesk
{
    public const INVITE_DAYS = 7;

    public const SESSION = 'crm.partner';

    public function __construct(
        private readonly LeadIntake $leads,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  array{name: string, contact_name?: ?string, email: string, phone?: ?string, branch_id: int, owner_user_id: int}  $data
     * @return array{0: Partner, 1: string}  পার্টনার আর লিংকের চাবি (একবারই দেখানো)
     */
    public function invite(array $data, User $actor): array
    {
        $door = Str::random(40);
        $partner = Partner::query()->create([
            ...$data,
            'company_id' => CompanyContext::id(),
            'door_hash' => hash('sha256', $door),
            'invite_until' => now()->addDays(self::INVITE_DAYS),
            'is_active' => true,
            'created_by' => $actor->id,
        ]);

        return [$partner, $door];
    }

    /** নতুন লিংক — আগের লিংক, পাসওয়ার্ড আর খোলা সেশন সব বাতিল; আবার ৭ দিনের আমন্ত্রণ */
    public function newDoor(Partner $partner): string
    {
        $door = Str::random(40);
        DB::transaction(function () use ($partner, $door): void {
            $row = Partner::acrossBranches()->whereKey($partner->id)->lockForUpdate()->firstOrFail();
            $row->forceFill(['door_hash' => hash('sha256', $door), 'password' => null, 'invite_until' => now()->addDays(self::INVITE_DAYS)])->save();
        });

        return $door;
    }

    /** লিংক থেকে পার্টনার — কোম্পানি এখনো বসেনি, তাই সব স্কোপ ছাড়া; বন্ধ পার্টনার নেই */
    public function byDoor(string $door): ?Partner
    {
        $partner = Partner::query()->withoutGlobalScopes()->where('door_hash', hash('sha256', $door))->first();

        return $partner !== null && $partner->is_active ? $partner : null;
    }

    public function setPassword(Partner $partner, string $password): void
    {
        DB::transaction(function () use ($partner, $password): void {
            $row = Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if (! $row->awaitsPassword()) {
                throw new LogicException('no invite');
            }
            $row->forceFill(['password' => Hash::make($password), 'invite_until' => null])->save();
        });
    }

    public function attempt(Partner $partner, string $password): bool
    {
        if (! $partner->is_active || $partner->password === null || ! Hash::check($password, $partner->password)) {
            return false;
        }
        $partner->forceFill(['last_login_at' => now()])->save();

        return true;
    }

    /** সেশনে রাখা ছাপ — পাসওয়ার্ড বা লিংক বদলালে মেলে না */
    public function fingerprint(Partner $partner): string
    {
        return hash('sha256', $partner->door_hash.'|'.(string) $partner->password);
    }

    /**
     * @param  array{prospect: string, contact_person?: ?string, phone: string, email?: ?string, expected_value?: ?string, expected_close?: ?string, notes?: ?string}  $data
     */
    public function register(Partner $partner, array $data): DealRegistration
    {
        $digits = $this->digits($data['phone']);

        $reg = DB::transaction(function () use ($partner, $data, $digits): DealRegistration {
            /* ⓘ পার্টনারের সারি তালা — একই ফর্ম দু'বার চাপলে দুটো রেজিস্ট্রেশন নয় */
            Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->firstOrFail();
            $twin = DealRegistration::query()->withoutGlobalScopes()->where('partner_id', $partner->id)
                ->where('phone_digits', $digits)->where('status', DealRegistration::PENDING)->first();
            if ($twin !== null) {
                return $twin;
            }

            return DealRegistration::query()->create([
                ...$data,
                'company_id' => $partner->company_id,
                'branch_id' => $partner->branch_id,
                'partner_id' => $partner->id,
                'phone_digits' => $digits,
                'status' => DealRegistration::PENDING,
                'clash' => $this->clashOf($digits, $partner->id),
            ]);
        });

        if ($reg->wasRecentlyCreated && ($owner = User::query()->find($partner->owner_user_id)) !== null) {
            $this->notifications->send($owner, 'crm.partner_deal', __('crm::partners.notice_title', ['partner' => $partner->name]),
                $reg->prospect, route('crm.partners.registrations', ['status' => DealRegistration::PENDING]));
        }

        return $reg;
    }

    /** কার সাথে মেলে: অন্য পার্টনার, খোলা লিড, না চেনা গ্রাহক — না মিললে null */
    public function clashOf(string $digits, int $partnerId, ?int $exceptId = null): ?string
    {
        if (strlen($digits) < 6) {
            return null;
        }
        $other = DealRegistration::query()->withoutGlobalScope('user-branch')
            ->where('phone_digits', $digits)->where('partner_id', '!=', $partnerId)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(fn ($q) => $q->where('status', DealRegistration::PENDING)
                ->orWhere(fn ($q) => $q->where('status', DealRegistration::APPROVED)->whereDate('protected_until', '>=', today())))
            ->exists();
        if ($other) {
            return 'partner';
        }
        if ($this->leads->openLeadWithPhone($digits) !== null) {
            return 'lead';
        }

        $customer = Customer::query()->withoutGlobalScope('user-branch')
            ->where('phone', 'like', '%'.substr($digits, -4).'%')->limit(500)->get(['id', 'phone'])
            ->first(fn (Customer $c) => substr($this->digits((string) $c->phone), -10) === substr($digits, -10));

        return $customer !== null ? 'customer' : null;
    }

    /** অনুমোদন: লিড খোলা আর ৯০ দিনের সুরক্ষা — সারি তালা দিয়ে, একবারই */
    public function approve(DealRegistration $reg, User $actor, ?string $note): DealRegistration
    {
        return DB::transaction(function () use ($reg, $actor, $note): DealRegistration {
            $row = DealRegistration::acrossBranches()->whereKey($reg->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== DealRegistration::PENDING) {
                throw new LogicException('decided');
            }
            $taken = DealRegistration::query()->withoutGlobalScope('user-branch')
                ->where('phone_digits', $row->phone_digits)->whereKeyNot($row->id)
                ->where('status', DealRegistration::APPROVED)->whereDate('protected_until', '>=', today())
                ->lockForUpdate()->exists();
            if ($taken) {
                throw new LogicException('protected');
            }
            $partner = Partner::query()->withoutGlobalScope('user-branch')->findOrFail($row->partner_id);

            $leadId = $this->leads->open([
                'name' => $row->prospect,
                'contact_person' => $row->contact_person,
                'phone' => $row->phone,
                'email' => $row->email,
                'expected_value' => $row->expected_value !== null ? (string) $row->expected_value : null,
                'notes' => trim(__('crm::partners.lead_note', ['partner' => $partner->name])."\n".(string) $row->notes),
            ], (int) $row->branch_id, (int) $partner->owner_user_id);

            $row->forceFill([
                'status' => DealRegistration::APPROVED,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $note,
                'protected_until' => today()->addDays(DealRegistration::PROTECTED_DAYS),
                'lead_id' => $leadId,
            ])->save();

            return $row;
        });
    }

    public function reject(DealRegistration $reg, User $actor, string $note): DealRegistration
    {
        return DB::transaction(function () use ($reg, $actor, $note): DealRegistration {
            $row = DealRegistration::acrossBranches()->whereKey($reg->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== DealRegistration::PENDING) {
                throw new LogicException('decided');
            }
            $row->forceFill(['status' => DealRegistration::REJECTED, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note])->save();

            return $row;
        });
    }

    /** ⓘ CRM-এর একটাই ছাঁচ ([[ConsentRegister::phone()]]) — "+880 1711…" আর "01711…" একই নম্বর; আগে 880 থেকে যেত, তাই দু'বার চাপা আর
     *   দুই পার্টনারের একই ক্রেতা ধরা পড়ত না (crmr3: APartnerRegistersADealTest) */
    public function digits(string $phone): string
    {
        return substr(ConsentRegister::phone($phone) ?? '', -20);
    }
}
