<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Kiosk;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Kiosk\Contracts\KioskStore;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Services\DataScope;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — নিজে চেক-ইনের ডাটা-দরজা ([[\App\Core\Engines\Kiosk\KioskEngine]]): ফোন থেকে আজকের বুকিং (গ্রাহক তৈরি নয়),
 *   সেবার বাধ্যতামূলক ফর্ম, আর কর্মীর ঘণ্টায় খবর ([[NotificationService]], ধরন "beauty.arrived")।
 *
 * ⓘ খবর কার কাছে: বুকিংয়ের কর্মীরা (bw_professionals.user_id); কারো লগইন বাঁধা না থাকলে, বা ওয়াক-ইনে — শাখার লাইন চালানোর চাবিধারীরা।
 */
final class BeautyKioskStore implements KioskStore
{
    public const NOTICE = 'beauty.arrived';

    public const DESK_KEY = 'beauty.queue.manage';

    public function __construct(private readonly NotificationService $notices) {}

    public function bookingsNear(int $branchId, string $phone, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $needle = DuplicateGuard::normalisePhone($phone);
        if (strlen($needle) < 9) {
            return [];
        }
        $customers = Customer::query()->where('phone', 'like', '%'.substr($needle, -4))->orderBy('id')->get(['id', 'phone'])
            ->filter(fn (Customer $c) => DuplicateGuard::normalisePhone($c->phone) === $needle)
            ->map(fn (Customer $c) => app(CustomerProfiles::class)->current((int) $c->id))->unique()->values()->all();
        if ($customers === []) {
            return [];
        }
        $names = Customer::query()->whereKey($customers)->get()->mapWithKeys(fn (Customer $c) => [(int) $c->id => (string) $c->name()]);

        return Appointment::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('branch_id', $branchId)
            ->whereIn('customer_id', $customers)
            ->whereBetween('starts_at', [$from->utc()->format('Y-m-d H:i:s'), $to->utc()->format('Y-m-d H:i:s')])
            ->whereIn('state', [BookingFlow::REQUESTED, BookingFlow::CONFIRMED, BookingFlow::ARRIVED, BookingFlow::IN_SERVICE])
            ->orderBy('starts_at')->orderBy('id')->limit(5)->get(['id', 'state', 'customer_id', 'starts_at'])
            ->map(fn (Appointment $a): array => [
                'id' => (int) $a->id, 'state' => (string) $a->state,
                'customer_id' => $a->customer_id !== null ? (int) $a->customer_id : null,
                'name' => $a->customer_id !== null ? ($names[(int) $a->customer_id] ?? null) : null,
                'starts_at' => CarbonImmutable::parse((string) $a->getRawOriginal('starts_at'), 'UTC'),
            ])->values()->all();
    }

    public function booking(int $bookingId): ?array
    {
        $a = Appointment::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->find($bookingId, ['id', 'state', 'customer_id', 'branch_id']);

        return $a === null ? null : ['id' => (int) $a->id, 'state' => (string) $a->state,
            'customer_id' => $a->customer_id !== null ? (int) $a->customer_id : null, 'branch_id' => (int) $a->branch_id];
    }

    public function requiredForms(int $bookingId): array
    {
        $serviceIds = AppointmentLine::query()->where('appointment_id', $bookingId)->pluck('service_id')->all();

        return Service::query()->whereIn('id', $serviceIds)->whereNotNull('consent_form_id')->orderBy('consent_form_id')
            ->pluck('consent_form_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function unsignedConsent(int $bookingId, int $formId): ?int
    {
        $id = Consent::query()->withoutGlobalScope('user-branch')->where('appointment_id', $bookingId)->where('form_id', $formId)
            ->whereNull('signed_at')->orderByDesc('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    public function tell(int $branchId, ?int $bookingId, ?int $ticketId): void
    {
        if ($bookingId !== null) {
            $booking = Appointment::query()->withoutGlobalScopes()->find($bookingId);
            if ($booking === null) {
                return;
            }
            $name = $booking->customer_id === null ? '' : (string) Customer::query()->find($booking->customer_id)?->name();
            $at = CarbonImmutable::parse((string) $booking->getRawOriginal('starts_at'), 'UTC')->setTimezone($this->tz($branchId))->format('H:i');
            $title = __('beauty::foh.kiosk.notice_arrived', ['name' => $name !== '' ? $name : __('beauty::foh.kiosk.a_guest'), 'at' => $at]);
            $proIds = AppointmentLine::query()->where('appointment_id', $bookingId)->whereNotNull('professional_id')->pluck('professional_id')->unique()->all();
            $users = Professional::query()->whereIn('id', $proIds)->whereNotNull('user_id')->pluck('user_id')->unique()->all();
            $key = self::NOTICE.':booking:'.$bookingId;
            if ($users !== []) {
                foreach (User::query()->whereIn('id', $users)->where('is_active', true)->get() as $user) {
                    $this->notices->send($user, self::NOTICE, $title, null, route('beauty.my_day'), key: $key);
                }

                return;
            }
            $this->toDesk($branchId, $title, route('beauty.today'), $key);

            return;
        }

        $ticket = QueueTicket::query()->withoutGlobalScope('user-branch')->find($ticketId);
        if ($ticket !== null) {
            $this->toDesk($branchId, __('beauty::foh.kiosk.notice_walk_in', ['token' => QueueEngine::token((int) $ticket->number), 'name' => (string) $ticket->name]),
                route('beauty.queue.index'), self::NOTICE.':ticket:'.$ticket->id);
        }
    }

    /** শাখার ডেস্ক — লাইন চালানোর চাবি আর এই শাখা দেখার অধিকার যাঁদের */
    private function toDesk(int $branchId, string $title, string $url, string $key): void
    {
        foreach (User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->where('is_active', true)->get() as $user) {
            if ($user->can(self::DESK_KEY) && app(DataScope::class)->allows($user, \App\Models\UserDataScope::BRANCH, $branchId)) {
                $this->notices->send($user, self::NOTICE, $title, null, $url, key: $key);
            }
        }
    }

    private function tz(int $branchId): string
    {
        return (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
