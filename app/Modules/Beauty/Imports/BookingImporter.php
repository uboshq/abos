<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Support\BranchClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

/**
 * ⭐ পুরনো খাতার আগাম বুকিং (পরিকল্পনা §৭-১৮; ২০ ডিসেম্বর ২০২৬) — সামনের দিনের বুকিং, ডেস্কের একই বুকিং-ইঞ্জিন দিয়ে
 *   ([[BookingEngine::book()]]): খালি সময়, কর্মী, ঘর, সংঘাত — সব একই নিয়মে; বসে না এমন সারি কারণসহ থামে।
 *
 * ⓘ সারি একটা একটা — প্রতিটা বুকিং নিজে দাঁড়ায় (একটার সময় না মিললে বাকিগুলো ঠিকই বসে); প্যাকেজের মতো "সব নয়তো কিছুই না" নয়।
 * ⛔ একবারই — পুরনো বুকিং নম্বর (`ref`) বুকিংয়ের চাবিতে (`import:{ref}`); একই ফাইল আবার দিলে প্রতিটা সারি "আগেই আছে"।
 * ⓘ গ্রাহক আগে — অতিথির আমদানি ([[GuestImporter]]) আগে চালান; ফোন না মিললে সারি থামে।
 * ⓘ সেবা কোড দিয়ে, কয়েকটা হলে "+" দিয়ে জোড়া ("CUT+BLOW") — একটার পর একটা; কর্মী খালি রাখলে ইঞ্জিন খালি যিনি তাঁকে বসায়।
 * ⓘ সময় শাখার নিজের ঘড়িতে ([[BranchClock]]) — খাতায় UTC।
 */
final class BookingImporter implements Importer, ImportNeedsKeys
{
    public function __construct(
        private readonly BookingEngine $booking,
        private readonly CustomerProfiles $profiles,
    ) {}

    public static function requiredPermissions(): array
    {
        return ['beauty.appointment.create'];
    }

    public static function label(): string
    {
        return 'beauty::import.bookings';
    }

    /** @return array<string, array{label: string, required: bool}> */
    public static function columns(): array
    {
        return [
            'ref' => ['label' => 'beauty::import.col.booking_ref', 'required' => true],
            'phone' => ['label' => 'beauty::import.col.phone', 'required' => true],
            'services' => ['label' => 'beauty::import.col.services', 'required' => true],
            'date' => ['label' => 'beauty::import.col.date', 'required' => true],
            'time' => ['label' => 'beauty::import.col.time', 'required' => true],
            'professional' => ['label' => 'beauty::import.col.professional', 'required' => false],
            'branch_code' => ['label' => 'beauty::import.col.branch_code', 'required' => false],
            'note' => ['label' => 'beauty::import.col.note', 'required' => false],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $ref = trim((string) ($row['ref'] ?? ''));
        if ($ref === '' || mb_strlen($ref) > 60) {
            $errors[] = __('beauty::import.err.long', ['column' => 'ref', 'max' => 60]);
        } elseif (Appointment::query()->where('idempotency_key', self::key($ref))->exists()) {
            $errors[] = __('beauty::import.err.booking_known', ['ref' => $ref]);
        }
        if (ImportCells::customerByPhone($row['phone'] ?? null) === null) {
            $errors[] = __('beauty::import.err.no_guest');
        }
        if ($this->services((string) ($row['services'] ?? '')) === null) {
            $errors[] = __('beauty::import.err.services');
        }
        $branchId = ImportCells::branchId($row['branch_code'] ?? null);
        if ($branchId === null) {
            $errors[] = __('beauty::import.err.branch');
        } elseif (($at = $this->startsAt($branchId, (string) ($row['date'] ?? ''), (string) ($row['time'] ?? ''))) === null) {
            $errors[] = __('beauty::import.err.when');
        } elseif ($at->lessThan(CarbonImmutable::now('UTC'))) {
            $errors[] = __('beauty::import.err.when_past');
        }
        $pro = trim((string) ($row['professional'] ?? ''));
        if ($pro !== '' && $this->professional($pro) === null) {
            $errors[] = __('beauty::import.err.professional');
        }
        if (mb_strlen(trim((string) ($row['note'] ?? ''))) > 300) {
            $errors[] = __('beauty::import.err.long', ['column' => 'note', 'max' => 300]);
        }

        return $errors;
    }

    /** @param array<string, string> $row */
    public function import(array $row): void
    {
        $customer = ImportCells::customerByPhone($row['phone']);
        $services = $this->services((string) $row['services']);
        $branchId = ImportCells::branchId($row['branch_code'] ?? null);
        $at = $branchId === null ? null : $this->startsAt($branchId, (string) $row['date'], (string) $row['time']);
        $pro = trim((string) ($row['professional'] ?? ''));
        $proId = $pro === '' ? null : $this->professional($pro);

        if ($customer === null || $services === null || $branchId === null || $at === null || ($pro !== '' && $proId === null)) {
            throw new \RuntimeException(__('beauty::import.err.changed'));
        }

        $note = trim((string) ($row['note'] ?? ''));
        try {
            $this->booking->book(new BookingRequest(
                companyId: (int) CompanyContext::id(),
                branchId: $branchId,
                customerId: $this->profiles->current((int) $customer->id),
                channel: 'desk',
                startsAt: $at,
                lines: array_map(fn (int $id): array => ['service_id' => $id, 'professional_id' => $proId], $services),
                createdBy: Auth::id(),
                notes: trim(__('beauty::import.booking_note', ['ref' => trim((string) $row['ref'])]).($note !== '' ? ' · '.$note : '')),
            ), self::key(trim((string) $row['ref'])));
        } catch (SlotTaken) {
            throw new \RuntimeException(__('beauty::import.err.slot'));
        }
    }

    private static function key(string $ref): string
    {
        return 'import:'.$ref;
    }

    /**
     * সেবার কোড — "+" দিয়ে কয়েকটা, প্রতিটা চালু; অজানা বা বন্ধ একটা থাকলেও null
     *
     * @return list<int>|null
     */
    private function services(string $raw): ?array
    {
        $codes = array_values(array_filter(array_map('trim', explode('+', $raw)), fn ($c) => $c !== ''));
        if ($codes === [] || count($codes) > 6) {
            return null;
        }
        $ids = [];
        foreach ($codes as $code) {
            $id = Service::query()->where('code', $code)->where('active', true)->value('id');
            if ($id === null) {
                return null;
            }
            $ids[] = (int) $id;
        }

        return $ids;
    }

    /** দিন (2027-01-15 বা 15/01/2027) আর সময় (14:30) — শাখার ঘড়িতে, ফেরত UTC-তে */
    private function startsAt(int $branchId, string $date, string $time): ?CarbonImmutable
    {
        $day = ImportCells::date($date);
        if ($day === null || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim($time)) !== 1) {
            return null;
        }

        return CarbonImmutable::parse($day->toDateString().' '.trim($time), BranchClock::zone($branchId))->utc();
    }

    /** কর্মী — দেখানো নাম ধরে, চালু */
    private function professional(string $name): ?int
    {
        $id = Professional::query()->where('display_name', $name)->where('active', true)->value('id');

        return $id === null ? null : (int) $id;
    }
}
