<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Api;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\Digital\ApiBookings;
use App\Modules\Beauty\Services\Digital\BeautyWebhooks;
use App\Modules\Beauty\Services\Digital\BookingCatalog;
use App\Modules\Beauty\Services\Digital\WebBookings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Beauty digital D7 (19 Dec 2026) - API v1 for the company's own software (Bearer company key, scope 'beauty'; every write
 * needs an Idempotency-Key and a repeat gives the first answer). Only the brand's branches (a branch with a brand), only
 * online-bookable services, prices from the one pricing engine, times from the one booking engine. Ids are public ids.
 */
final class BookingApiController extends Controller
{
    public function __construct(
        private readonly BookingCatalog $catalog,
        private readonly WebBookings $web,
        private readonly ApiBookings $bookings,
    ) {}

    public function branches(): JsonResponse
    {
        $profiles = BranchProfile::query()->whereNotNull('brand_id')->get()->keyBy('branch_id');
        $brands = Brand::query()->where('active', true)->get()->keyBy('id');
        $rows = Branch::query()->whereIn('id', $profiles->keys())->orderBy('name_en')->get()
            ->filter(fn (Branch $b) => $brands->has($profiles[$b->id]->brand_id))
            ->map(fn (Branch $b) => [
                'id' => $b->public_id,
                'name' => $b->name(),
                'brand' => $brands[$profiles[$b->id]->brand_id]->booking_slug,
                'timezone' => $profiles[$b->id]->timezone ?: 'Asia/Dhaka',
                'booking_lead_min' => (int) $profiles[$b->id]->booking_lead_min,
                'booking_horizon_days' => (int) $profiles[$b->id]->booking_horizon_days,
            ])->values();

        return response()->json(['data' => $rows]);
    }

    public function services(Request $request): JsonResponse
    {
        [$profile, $brand] = $this->branchOf(PhoneInput::text($request, 'branch', ''));

        return response()->json(['data' => $this->catalog->services($brand, (int) $profile->branch_id)->map(fn (array $r) => [
            'id' => $r['service']->public_id,
            'name' => $r['service']->name_en,
            'duration_min' => (int) $r['service']->duration_min,
            'price' => bcadd((string) $r['price'], '0', 2),
            'category' => $r['category'],
            'request_only' => $r['request_only'],
        ])->values()]);
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch' => ['required', 'uuid'],
            'services' => ['required', 'array', 'min:1', 'max:'.WebBookings::MAX_SERVICES],
            'services.*' => ['uuid'],
            'professional' => ['nullable', 'uuid'],
            'day' => ['required', 'date_format:Y-m-d'],
        ]);
        [$profile] = $this->branchOf($data['branch']);
        $tz = $profile->timezone ?: 'Asia/Dhaka';

        $starts = $this->web->freeStarts($profile, $this->servicesOf($data['services']), $this->professionalOf($data['professional'] ?? null, (int) $profile->branch_id),
            CarbonImmutable::parse($data['day'], $tz)->startOfDay());

        return response()->json(['data' => array_map(fn (array $s) => $s['starts_at']->utc()->toIso8601String(), $starts)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch' => ['required', 'uuid'],
            'services' => ['required', 'array', 'min:1', 'max:'.WebBookings::MAX_SERVICES],
            'services.*' => ['uuid'],
            'professional' => ['nullable', 'uuid'],
            'starts_at' => ['required', 'date'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        [$profile] = $this->branchOf($data['branch']);

        $appointment = $this->bookings->book($profile, $this->servicesOf($data['services']),
            $this->professionalOf($data['professional'] ?? null, (int) $profile->branch_id), CarbonImmutable::parse($data['starts_at'])->utc(),
            $data['name'], $data['phone'], $data['notes'] ?? null, $this->key($request)->id, (string) $request->header('Idempotency-Key'));

        return response()->json(['data' => BeautyWebhooks::booking($appointment)], 201);
    }

    public function show(string $booking): JsonResponse
    {
        return response()->json(['data' => BeautyWebhooks::booking($this->bookingOf($booking))]);
    }

    public function cancel(Request $request, string $booking): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => BeautyWebhooks::booking($this->bookings->cancel($this->bookingOf($booking), $data['reason'] ?? null))]);
    }

    /** @return array{0: BranchProfile, 1: Brand} the company's branch that wears an active brand, or 404 */
    private function branchOf(string $publicId): array
    {
        $branch = preg_match('/^[0-9a-f-]{36}$/i', $publicId) === 1 ? Branch::query()->where('public_id', $publicId)->first() : null;
        $profile = $branch !== null ? BranchProfile::query()->where('branch_id', $branch->id)->whereNotNull('brand_id')->first() : null;
        $brand = $profile !== null ? Brand::query()->where('active', true)->find($profile->brand_id) : null;
        abort_if($brand === null, 404);

        return [$profile, $brand];
    }

    /**
     * @param  list<string>  $publicIds
     * @return list<Service>
     */
    private function servicesOf(array $publicIds): array
    {
        $found = Service::query()->where('active', true)->where('online_bookable', true)->whereIn('public_id', $publicIds)->get()->keyBy('public_id');
        $out = [];
        foreach ($publicIds as $id) {
            $service = $found->get($id);
            if ($service === null) {
                throw ValidationException::withMessages(['services' => __('validation.exists', ['attribute' => 'services'])]);
            }
            $out[] = $service;
        }

        return $out;
    }

    private function professionalOf(?string $publicId, int $branchId): ?int
    {
        if ($publicId === null) {
            return null;
        }

        $pro = $this->catalog->professionals($branchId)->first(fn (Professional $p) => (string) $p->public_id === $publicId);
        if ($pro === null) {
            throw ValidationException::withMessages(['professional' => __('validation.exists', ['attribute' => 'professional'])]);
        }

        return (int) $pro->id;
    }

    private function bookingOf(string $publicId): Appointment
    {
        $appointment = Appointment::query()->where('public_id', $publicId)->first();
        abort_if($appointment === null || ! AppointmentLine::query()->where('appointment_id', $appointment->id)->exists(), 404);

        return $appointment;
    }

    private function key(Request $request): CompanyApiKey
    {
        /** @var CompanyApiKey $key */
        $key = $request->attributes->get('company_api_key');

        return $key;
    }
}
