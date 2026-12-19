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
    /** দলের সঙ্গী অতিথি সর্বোচ্চ (প্রধান অতিথি বাদে) — বিয়ের দল */
    private const MAX_GUESTS = 7;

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
            'form_key' => ['required', 'string', 'max:80'],
            // ⭐ নিয়মিত বুকিং (পরিকল্পনা §13 সারি ৭) — প্রতি N সপ্তাহে, মোট কতবার
            'repeat_weeks' => ['nullable', 'integer', 'min:1', 'max:12'],
            'repeat_times' => ['nullable', 'integer', 'min:2', 'max:'.self::MAX_REPEATS, 'required_with:repeat_weeks'],
            // ⭐ দলগত/কাপল বুকিং (পরিকল্পনা §13 সারি ৮ আর ৯) — সঙ্গী অতিথিরা একই সময়ে, প্রত্যেকে নিজের বুকিং; নিয়মিত-বুকিংয়ের সাথে মেশে না
            'guests' => ['nullable', 'array', 'max:'.self::MAX_GUESTS],
            'guests.*.service_id' => ['nullable', 'integer'],
            'guests.*.professional_id' => ['nullable', 'integer'],
            'guests.*.name' => ['nullable', 'string', 'max:160'],
            'guests.*.phone' => ['nullable', 'string', 'max:30'],
            'same_room' => ['nullable', 'boolean'],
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

        $guests = array_values(array_filter($data['guests'] ?? [], fn ($g): bool => filled($g['service_id'] ?? null)));
        if ($guests !== []) {
            // ⛔ ফর্ম সবসময় খালি সঙ্গী-সারি পাঠায় — তাই নিয়ম এখানে, খালি সারি বাদ দেওয়ার পরে
            if (filled($data['repeat_weeks'] ?? null)) {
                throw ValidationException::withMessages(['guests' => __('beauty::desk.group.no_repeat')]);
            }

            return $this->bookTogether($request, $data, $guests, $companyId, $branchId, $customerId, $startsAt);
        }

        try {
            $firstId = $book($startsAt, 'desk:'.$data['form_key']);
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['starts_at' => __('beauty::desk.slot_taken')]);
        }

        $day = $startsAt->setTimezone($this->tz($branchId))->toDateString();
        $saved = __('beauty::desk.saved');

        // ⭐ বাকি বারগুলো — প্রতিটা আলাদা বুকিং, একই ইঞ্জিন আর দেয়াল; যেদিন খালি নেই সেদিন বাদ, ডেস্ক তালিকা দেখে নিজে সাজায়
        if (filled($data['repeat_weeks'] ?? null) && filled($data['repeat_times'] ?? null)) {
            $series = 'desk:'.$data['form_key'];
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

    /**
     * ⭐ সবাই একসাথে, নয়তো কেউ না — ইঞ্জিনের [[BookingEngine::bookGroup()]]; কাপল হলে একই রুম (রুমের capacity ≥ অতিথি)।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $guests
     */
    private function bookTogether(Request $request, array $data, array $guests, int $companyId, int $branchId, ?int $customerId, CarbonImmutable $startsAt): RedirectResponse
    {
        abort_unless(Service::query()->whereKey(array_map(fn ($g): int => (int) $g['service_id'], $guests))->count()
            === count(array_unique(array_map(fn ($g): int => (int) $g['service_id'], $guests))), 404);

        $group = 'desk:'.$data['form_key'];
        $make = fn (?int $customer, array $line, ?string $note): BookingRequest => new BookingRequest(
            companyId: $companyId, branchId: $branchId, customerId: $customer, channel: 'desk', startsAt: $startsAt,
            lines: [$line], createdBy: (int) $request->user()->id, notes: $note, groupKey: $group,
        );

        $all = [$make($customerId, ['service_id' => (int) $data['service_id'], 'professional_id' => $data['professional_id'] ?? null], $data['notes'] ?? null)];
        foreach ($guests as $g) {
            $guestCustomer = null;
            if (filled($g['phone'] ?? null) && app()->bound(CustomerByPhone::class)) {
                $guestCustomer = app(CustomerByPhone::class)->forPhone($companyId, (string) $g['phone'], $g['name'] ?? null, $branchId);
            }
            // ⓘ ফোন ছাড়া সঙ্গী (বিয়ের দলের কনের বোন) — নামটা নোটে থাকে, প্রধান অতিথির খাতায় নয়
            $all[] = $make($guestCustomer, ['service_id' => (int) $g['service_id'], 'professional_id' => $g['professional_id'] ?? null],
                $guestCustomer === null && filled($g['name'] ?? null) ? __('beauty::desk.group.guest_of', ['name' => $g['name']]) : null);
        }

        try {
            $this->engine->bookGroup($all, (bool) ($data['same_room'] ?? false), $group);
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['starts_at' => __((bool) ($data['same_room'] ?? false) ? 'beauty::desk.group.no_room' : 'beauty::desk.group.taken')]);
        }

        return redirect()->route('beauty.calendar', ['date' => $startsAt->setTimezone($this->tz($branchId))->toDateString()])
            ->with('saved', __('beauty::desk.group.saved', ['n' => count($all)]));
    }

    private function tz(int $branchId): string
    {
        return (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
