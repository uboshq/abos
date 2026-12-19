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
use App\Modules\Beauty\Models\Appointment;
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

    /** নিয়মিত বুকিংয়ে মোট সর্বোচ্চ কতবার (১২ বার × ৪ সপ্তাহ ≈ এক বছর) */
    private const MAX_REPEATS = 12;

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
                        'snug' => (bool) ($slot['snug'] ?? false),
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
            'repeatWeeks' => collect([1, 2, 3, 4, 6, 8, 12])->mapWithKeys(fn (int $w) => [$w => __('beauty::desk.repeat.weeks', ['n' => $w])])->all(),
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
            'referrer_phone' => ['nullable', 'string', 'max:20'],
            'form_key' => ['required', 'string', 'max:75'],
            // ⭐ নিয়মিত বুকিং (পরিকল্পনা §13 সারি ৭) — প্রতি N সপ্তাহে, মোট কতবার
            'repeat_weeks' => ['nullable', 'integer', 'min:1', 'max:12'],
            'repeat_times' => ['nullable', 'integer', 'min:2', 'max:'.self::MAX_REPEATS, 'required_with:repeat_weeks'],
        ]);

        // ⭐ পেছনের সময়ে বুকিং (কাগজের খাতা থেকে তোলা) নিয়মের বাইরে — কেবল beauty.appointment.override-এ (CO, ১৯ ডিসেম্বর ২০২৬)
        abort_if(CarbonImmutable::parse($data['starts_at'])->lt(CarbonImmutable::now()->subMinutes(self::PAST_GRACE_MIN))
            && ! $request->user()->can('beauty.appointment.override'), 403);

        $companyId = (int) CompanyContext::id();
        $branchId = (int) CompanyContext::branchId();
        abort_unless(Service::query()->whereKey($data['service_id'])->exists(), 404);

        // ⓘ ফর্মের সময় শাখার নিজের ঘড়িতে লেখা — অ্যাপের ঘড়িতে নয় (বিদেশের শাখা)
        $startsAt = CarbonImmutable::parse($data['starts_at'], $this->tz($branchId))->utc();

        $customerId = null;
        if (filled($data['phone'] ?? null) && app()->bound(CustomerByPhone::class)) {
            $customerId = app(CustomerByPhone::class)->forPhone($companyId, (string) $data['phone'], $data['name'] ?? null, $branchId);
        }

        // ⭐ কে নিয়ে এলেন (পরিকল্পনার সারি ৪৫) — অতিথির আগে লেখা না থাকলে; ভুল হলে বুকিংয়ের আগেই থামে ([[\App\Modules\Beauty\Customers\GuestReferrals]])
        if ($customerId !== null && filled($data['referrer_phone'] ?? null)) {
            $guest = \App\Modules\Customer\Models\Customer::query()->withoutGlobalScopes()->where('company_id', $companyId)->find($customerId);
            if ($guest !== null && $guest->referred_by_id === null) {
                app(\App\Modules\Beauty\Customers\GuestReferrals::class)->setReferrer($guest, (string) $data['referrer_phone']);
            }
        }

        $book = fn (CarbonImmutable $at, string $key): int => $this->engine->book(new BookingRequest(
            companyId: $companyId,
            branchId: $branchId,
            customerId: $customerId,
            channel: 'desk',
            startsAt: $at,
            lines: [['service_id' => (int) $data['service_id'], 'professional_id' => $data['professional_id'] ?? null]],
            createdBy: (int) $request->user()->id,
            notes: $data['notes'] ?? null,
        ), $key);

        try {
            $firstId = $book($startsAt, 'desk:'.$data['form_key']);
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['starts_at' => __('beauty::desk.slot_taken')]);
        }

        $day = $startsAt->setTimezone($this->tz($branchId))->toDateString();
        $saved = __('beauty::desk.saved');

        // ⭐ বাকি বারগুলো — প্রতিটা আলাদা বুকিং, একই ইঞ্জিন আর দেয়াল; যেদিন খালি নেই সেদিন বাদ, ডেস্ক তালিকা দেখে নিজে সাজায়
        if (filled($data['repeat_weeks'] ?? null) && filled($data['repeat_times'] ?? null)) {
            // ⓘ series_key string(40): ফর্মের চাবির হ্যাশ থেকে ৩৭ অক্ষর ('desk:'+৩২) — uuid-এর ফর্ম চাবিতে 'desk:'+চাবি ৪১ হয়ে ৫০০ দিত
            $series = 'desk:'.substr(hash('sha256', (string) $data['form_key']), 0, 32);
            Appointment::query()->whereKey($firstId)->update(['series_key' => $series]);
            $missed = [];
            for ($i = 1; $i < (int) $data['repeat_times']; $i++) {
                $at = $startsAt->addWeeks($i * (int) $data['repeat_weeks']);
                try {
                    $id = $book($at, $series.':r'.$i);
                    Appointment::query()->whereKey($id)->update(['series_key' => $series]);
                } catch (SlotTaken) {
                    $missed[] = $at->setTimezone($this->tz($branchId))->format('d M');
                }
            }
            $saved = $missed === []
                ? __('beauty::desk.repeat.saved', ['n' => (int) $data['repeat_times']])
                : __('beauty::desk.repeat.saved_some', ['n' => (int) $data['repeat_times'] - count($missed), 'of' => (int) $data['repeat_times'], 'days' => implode(', ', $missed)]);
        }

        return redirect()->route('beauty.calendar', ['date' => $day])->with('saved', $saved);
    }

    private function tz(int $branchId): string
    {
        return (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
