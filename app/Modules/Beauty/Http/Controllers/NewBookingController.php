<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ রিসেপশন থেকে নতুন বুকিং (মালিকের নমুনা B0, ট্যাব ৪) — সেবা আর কর্মী বেছে দিনের খালি সময় দেখা, এক ক্লিকে বুক।
 *
 * ⓘ খালি সময় আর বুক — শুধু বুকিং ইঞ্জিন ([[BookingEngine]]); গ্রাহক — [[CustomerByPhone]] (কোম্পানিতে একটাই প্রোফাইল)।
 * ⛔ একই ফর্ম দুবার জমা পড়লে একটাই বুকিং — ফর্মের নিজের চাবি (idempotency) ইঞ্জিনে যায়।
 */
class NewBookingController extends Controller implements HasMiddleware
{
    /** ⓘ ফর্ম খোলা থেকে জমা পর্যন্ত কয়েক মিনিট পেরোতে পারে — এর বেশি পেছনে হলে তবে নিয়মের বাইরে */
    private const PAST_GRACE_MIN = 15;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly BookingEngine $engine,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:beauty.appointment.create')];
    }

    public function create(Request $request): View
    {
        $branchId = (int) CompanyContext::branchId();
        $tz = $this->tz($branchId);
        $bn = app()->getLocale() === 'bn';

        $services = Service::query()->where('active', true)->orderBy('name_en')->get(['id', 'name_en', 'name_bn', 'duration_min']);
        $pros = Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all();

        $serviceId = $request->integer('service_id') ?: null;
        $proId = $request->integer('professional_id') ?: null;
        $date = $request->date('date', 'Y-m-d', $tz) ?? now($tz);
        $starts = [];

        if ($serviceId !== null) {
            $line = ['service_id' => $serviceId, 'professional_id' => $proId];
            foreach ($this->engine->freeStarts($branchId, [$line], CarbonImmutable::parse($date->format('Y-m-d'), 'UTC'), step: 15) as $slot) {
                if ($slot['starts_at']->isFuture()) {
                    $starts[] = [
                        'value' => $slot['starts_at']->toIso8601String(),
                        'label' => $slot['starts_at']->setTimezone($tz)->format('H:i'),
                        'pro' => $pros[$slot['lines'][0]->professionalId] ?? '',
                    ];
                }
            }
        }

        // ⓘ পাতাটা booking/create — 9874e878c কেবল শব্দগুলো beauty::desk-এ সরিয়েছিল, পাতা নয় (ডেমোতে 500, 19 ডিসেম্বর)
        return view('beauty::booking.create', [
            'menu' => $this->menu->forUser($request->user()),
            'services' => $services->mapWithKeys(fn ($s) => [$s->id => ($bn ? ($s->name_bn ?: $s->name_en) : $s->name_en).' · '.$s->duration_min.' '.__('beauty::desk.min')])->all(),
            'pros' => $pros,
            'serviceId' => $serviceId,
            'proId' => $proId,
            'date' => $date->format('Y-m-d'),
            'starts' => $starts,
            'formKey' => (string) Str::uuid7(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'starts_at' => ['required', 'date'],
            'phone' => ['nullable', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'form_key' => ['required', 'string', 'max:80'],
        ]);

        // ⭐ পেছনের সময়ে বুকিং (কাগজের খাতা থেকে তোলা) নিয়মের বাইরে — কেবল beauty.appointment.override-এ (CO, ১৯ ডিসেম্বর ২০২৬)
        abort_if(CarbonImmutable::parse($data['starts_at'])->lt(CarbonImmutable::now()->subMinutes(self::PAST_GRACE_MIN))
            && ! $request->user()->can('beauty.appointment.override'), 403);

        $companyId = (int) CompanyContext::id();
        $branchId = (int) CompanyContext::branchId();
        abort_unless(Service::query()->whereKey($data['service_id'])->exists(), 404);

        $customerId = null;
        if (filled($data['phone'] ?? null) && app()->bound(CustomerByPhone::class)) {
            $customerId = app(CustomerByPhone::class)->forPhone($companyId, (string) $data['phone'], $data['name'] ?? null, $branchId);
        }

        try {
            $this->engine->book(new BookingRequest(
                companyId: $companyId,
                branchId: $branchId,
                customerId: $customerId,
                channel: 'desk',
                startsAt: CarbonImmutable::parse($data['starts_at'])->utc(),
                lines: [['service_id' => (int) $data['service_id'], 'professional_id' => $data['professional_id'] ?? null]],
                createdBy: (int) $request->user()->id,
                notes: $data['notes'] ?? null,
            ), 'desk:'.$data['form_key']);
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['starts_at' => __('beauty::desk.slot_taken')]);
        }

        $day = CarbonImmutable::parse($data['starts_at'])->setTimezone($this->tz($branchId))->toDateString();

        return redirect()->route('beauty.calendar', ['date' => $day])->with('saved', __('beauty::desk.saved'));
    }

    private function tz(int $branchId): string
    {
        return (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
