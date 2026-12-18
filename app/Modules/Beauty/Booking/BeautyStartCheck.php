<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Booking;

use App\Core\Engines\Booking\Contracts\StartCheck;
use App\Core\Engines\Consent\ConsentEngine;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\ConsentForm;
use App\Modules\Beauty\Models\Service;

/**
 * ⭐ "সেবা শুরু"-র আগের বাধা (BookingFlow → in_service) — বুকিংয়ের সেবাগুলোর বাধ্যতামূলক সম্মতি ফর্ম সই হয়েছে কি না
 *   ([[ConsentEngine::missingBeforeStart()]]); নমুনা ট্যাব ৮: "বাধ্যতামূলক ফর্ম পূরণ না হলে সেবা শুরু বোতাম কাজ করে না"।
 * ⓘ Booking ইঞ্জিন Consent-এর নাম জানে না — এই বাঁধন module.php-র 'bindings'-এ।
 */
final class BeautyStartCheck implements StartCheck
{
    public function __construct(private readonly ConsentEngine $consent) {}

    public function blockers(int $bookingId): array
    {
        $serviceIds = AppointmentLine::query()->where('appointment_id', $bookingId)->pluck('service_id')->all();
        $formIds = Service::query()->whereIn('id', $serviceIds)->whereNotNull('consent_form_id')->pluck('consent_form_id')
            ->map(fn ($id) => (int) $id)->all();

        $missing = $this->consent->missingBeforeStart($bookingId, $formIds);
        if ($missing === []) {
            return [];
        }

        return ConsentForm::query()->whereIn('id', $missing)->orderBy('name')->pluck('name')
            ->map(fn ($name) => __('beauty::foh.consent.blocks_start', ['form' => $name]))->values()->all();
    }
}
