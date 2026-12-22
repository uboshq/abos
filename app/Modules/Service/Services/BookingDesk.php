<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\NotificationService;
use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ অনলাইনে মেরামতের অনুরোধ (১৮ ডিসেম্বর ২০২৬) — ServiceTitan/Zoho FSM-এর "online booking"-এর মতো।
 *
 * ⓘ গ্রাহক লগইন ছাড়া পাঠান ([[BookingController::store()]]); কাউন্টার "নেওয়া" দিলে ভরা জমার ফর্ম খোলে
 *   (`source = online.booking`), জব জমা হলে অনুরোধে বাঁধা ([[attach()]]); "না" দিলে কারণ, গ্রাহককে SMS।
 * ⛔ এক ফোনে দিনে [[PER_PHONE_PER_DAY]]টার বেশি খোলা অনুরোধ নয় — পাতাটা খোলা, তাই ভরে ফেলা ঠেকাতে।
 */
class BookingDesk
{
    public const PER_PHONE_PER_DAY = 3;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly SmsOutboxService $sms,
    ) {}

    /** @param  array<string, mixed>  $data  যাচাই করা ফর্ম */
    public function submit(array $data, ?string $ip): Booking
    {
        $phone = PartyMessages::phone((string) $data['phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('service::validation.booking_phone')]);
        }

        return DB::transaction(function () use ($data, $phone, $ip): Booking {
            $today = Booking::acrossBranches()->where('phone', $phone)->where('state', Booking::NEW)
                ->where('created_at', '>=', Carbon::now()->subDay())->lockForUpdate()->count();
            if ($today >= self::PER_PHONE_PER_DAY) {
                throw ValidationException::withMessages(['phone' => __('service::validation.booking_too_many')]);
            }

            // ⭐ সার্ভিসের ফাঁক ১০ (১৮ ডিসেম্বর ২০২৬) — এক দিনের এক বেলায় কতজন নেওয়া যায় (সেটিং `service.booking.per_slot`, ০ = সীমা নেই)।
            //   RepairDesk / Zoho FSM-এর "appointment capacity": ভরা বেলা গ্রাহককে তখনই বলা, পরে ফোনে না করার চেয়ে ভালো।
            //   ⓘ না-করা অনুরোধ গোনা হয় না; শাখা ধরে গোনা; lockForUpdate — একসাথে দুজন শেষ জায়গাটা পাবেন না।
            // ⭐ ফাঁক ৫৭ — দোকানে দাঁড়িয়ে QR থেকে: আজকের, বেলা নেই, বাড়িতে নয়
            $walkIn = (bool) ($data['walk_in'] ?? false);
            if ($walkIn) {
                // ⓘ একই ফোনে আজকের খোলা walk-in থাকলে সেটাই (দোকানে বারবার খবর নয়; Service Mgt)
                $same = Booking::acrossBranches()->where('phone', $phone)->where('state', Booking::NEW)->where('walk_in', true)
                    ->whereDate('preferred_on', Carbon::today())->first();
                if ($same !== null) {
                    return $same;
                }
                $data = [...$data, 'preferred_on' => Carbon::today()->toDateString(), 'preferred_slot' => null, 'home_visit' => false, 'address' => null];
            }
            $this->assertSlotFree((int) CompanyContext::branchId(), $data['preferred_on'] ?? null, $data['preferred_slot'] ?? null, null);

            $booking = Booking::query()->create([
                'branch_id' => CompanyContext::branchId(), 'name' => $data['name'], 'phone' => $phone,
                'device_type' => $data['device_type'] ?? null, 'brand' => $data['brand'] ?? null, 'model' => $data['model'] ?? null,
                'problem' => $data['problem'], 'preferred_on' => $data['preferred_on'] ?? null, 'preferred_slot' => $data['preferred_slot'] ?? null,
                'home_visit' => (bool) ($data['home_visit'] ?? false), 'address' => $data['address'] ?? null, 'state' => Booking::NEW, 'ip' => $ip,
                'manage_token' => Str::random(40), 'walk_in' => $walkIn,
                // ⭐ abos-64 (ফাঁক ৫৪) — গ্রাহক যে ভাষায় পাতা খুলে বুকিং করলেন, SMS সেই ভাষায়
                'sms_locale' => in_array(app()->getLocale(), JobCard::SMS_LOCALES, true) ? app()->getLocale() : null,
            ]);
            // ⓘ ফাঁক ৫৭ — দোকানে দাঁড়ানো গ্রাহককে SMS নয় (খোলা পাতা থেকে অন্যের নম্বরে SMS-এর খরচ আর স্প্যাম; লিংক পাতাতেই)
            if (! $walkIn) {
                $this->text($booking, 'service::sms.booking_received', ['link' => $this->manageUrl($booking)]);
            }
            // ⭐ ফাঁক ৫৭ — গ্রাহক কাউন্টারের সামনেই আছেন: দোকানকে তখনই জানানো
            if ($walkIn) {
                $this->tellShop($booking, 'service::notify.booking_walk_in');
            }

            return $booking;
        });
    }

    /** ⓘ জমার ফর্মের ঘর — [[JobCardController::from()]] যেমন পড়ে */
    public function prefill(Booking $booking): array
    {
        $device = trim(implode(' ', array_filter([$booking->brand, $booking->model])));

        return ['source' => JobCard::FROM_BOOKING, 'source_ref' => $booking->public_id, 'name' => $booking->name, 'phone' => $booking->phone,
            'problem' => trim(($device === '' ? '' : $device.' — ').$booking->problem)];
    }

    /** ⭐ জব জমা হলো — অনুরোধ "নেওয়া", জবে বাঁধা। ⓘ খোলা না থাকলে কিছুই নয় (দুবার জমা দিলেও প্রথমটাই) */
    public function attach(string $publicId, JobCard $job): void
    {
        $booking = Booking::acrossBranches()->where('public_id', $publicId)->where('state', Booking::NEW)->lockForUpdate()->first();
        if ($booking === null) {
            return;
        }
        $booking->fill(['state' => Booking::ACCEPTED, 'job_card_id' => $job->id, 'handled_by' => Actor::userId(), 'handled_at' => Carbon::now()])->save();
        $booking->auditAction('booking_accepted', __('service::message.booking_accepted', ['no' => $job->document_no]));
    }

    public function decline(Booking $booking, string $reason): void
    {
        DB::transaction(function () use ($booking, $reason): void {
            $locked = Booking::acrossBranches()->lockForUpdate()->findOrFail($booking->id);
            if (! $locked->isNew()) {
                throw ValidationException::withMessages(['reason' => __('service::validation.booking_handled')]);
            }
            $locked->fill(['state' => Booking::DECLINED, 'decline_reason' => $reason, 'handled_by' => Actor::userId(), 'handled_at' => Carbon::now()])->save();
            $locked->auditAction('booking_declined', $reason);
            $this->text($locked, 'service::sms.booking_declined', ['reason' => $reason]);
        });
    }

    /**
     * ⭐ ফাঁক ১০ — এক দিনের এক বেলায় কতজন (সেটিং `service.booking.per_slot`, ০ = সীমা নেই); না-করা আর বাতিল গোনা হয় না;
     *   শাখা ধরে; lockForUpdate — একসাথে দুজন শেষ জায়গাটা পাবেন না। ⓘ ফাঁক ৩৯ — দিন বদলে নিজের সারি বাদ দিয়ে গোনা।
     */
    private function assertSlotFree(int $branchId, mixed $on, mixed $slot, ?int $exceptId): void
    {
        $perSlot = (int) $this->settings->get('service.booking.per_slot', 0);
        if ($perSlot <= 0 || empty($on) || empty($slot)) {
            return;
        }
        $taken = Booking::acrossBranches()
            ->where('branch_id', $branchId)
            ->whereDate('preferred_on', (string) $on)
            ->where('preferred_slot', $slot)
            ->whereNotIn('state', [Booking::DECLINED, Booking::CANCELLED])
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->lockForUpdate()->count();
        if ($taken >= $perSlot) {
            throw ValidationException::withMessages(['preferred_slot' => __('service::validation.booking_slot_full')]);
        }
    }

    /** ⓘ ফাঁক ৩৯ — গ্রাহকের নিজের পাতার ঠিকানা (SMS-এ যায়) */
    public function manageUrl(Booking $booking): string
    {
        $code = strtolower((string) Company::query()->find($booking->company_id)?->code);

        return route('service.book.mine', ['company' => $code, 'token' => (string) $booking->manage_token]);
    }

    /** ⭐ ফাঁক ৩৯ — গ্রাহক নিজে দিন বা বেলা বদলান; কেবল দোকান হাত দেওয়ার আগে (নতুন অবস্থায়) */
    public function change(Booking $booking, string $on, string $slot): Booking
    {
        return DB::transaction(function () use ($booking, $on, $slot): Booking {
            $locked = Booking::acrossBranches()->lockForUpdate()->findOrFail($booking->id);
            if (! $locked->isNew()) {
                throw ValidationException::withMessages(['preferred_on' => __('service::validation.booking_handled')]);
            }
            $this->assertSlotFree((int) $locked->branch_id, $on, $slot, (int) $locked->id);
            // ⓘ দোকানের QR-এর অনুরোধ অন্য দিনে সরালে আর "দোকানে আছেন" নয় — সাধারণ অনুরোধ (abos-64)
            $locked->fill(['preferred_on' => $on, 'preferred_slot' => $slot, 'walk_in' => false])->save();
            $locked->auditAction('booking_self_moved', $on.' '.$slot);
            $this->tellShop($locked, 'service::notify.booking_moved');

            return $locked;
        });
    }

    /** ⭐ ফাঁক ৩৯ — গ্রাহক নিজে বাতিল; বেলাটা আবার খালি হয় */
    public function cancel(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking): Booking {
            $locked = Booking::acrossBranches()->lockForUpdate()->findOrFail($booking->id);
            if (! $locked->isNew()) {
                throw ValidationException::withMessages(['preferred_on' => __('service::validation.booking_handled')]);
            }
            $locked->fill(['state' => Booking::CANCELLED, 'cancelled_at' => Carbon::now()])->save();
            $locked->auditAction('booking_self_cancelled', __('service::field.booking_state_is.cancelled'));
            $this->tellShop($locked, 'service::notify.booking_cancelled');

            return $locked;
        });
    }

    /** ⓘ abos-64 (১৯ ডিসেম্বর) — গ্রাহক বদলালে বা বাতিল করলে দোকানকে ঘণ্টি; বাড়িতে যাওয়ার কাজে কেউ যেন বাতিল ঠিকানায় না যান */
    private function tellShop(Booking $booking, string $key): void
    {
        $title = __($key, ['name' => $booking->name, 'date' => $booking->preferred_on?->format('d/m/Y') ?? '—',
            'slot' => $booking->preferred_slot ? __('service::field.slot_is.'.$booking->preferred_slot) : '']);
        $url = Route::has('service.booking.index') ? route('service.booking.index') : null;
        $notify = app(NotificationService::class);

        User::query()->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->get()->filter(fn (User $u): bool => $u->can('service.job.create'))
            ->each(fn (User $u) => $notify->send($u, 'service.booking', $title, null, $url,
                priority: $booking->home_visit || $booking->walk_in ? 'high' : 'normal', key: 'svc-booking:'.$booking->id.':'.md5($title), about: $booking));
    }

    /** @param  array<string, string>  $extra */
    private function text(Booking $booking, string $key, array $extra = []): void
    {
        if (! (bool) $this->settings->get('service.sms.on_intake', true) || ! $this->sms->hasPhone()) {
            return;
        }
        $company = (string) Company::query()->find($booking->company_id)?->name();
        $replace = ['company' => $company, 'name' => $booking->name, ...$extra];
        // ⭐ ফাঁক ৫৯ — কোম্পানির নিজের লেখা থাকলে সেটা
        $this->sms->queue($booking->phone, str_starts_with($key, 'service::sms.')
            ? app(SmsTemplates::class)->render(substr($key, strlen('service::sms.')), $replace, $booking->sms_locale)
            : (string) __($key, $replace, $booking->sms_locale), SmsOutbox::PARTY);
    }
}
