<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Booking\StaffTierPrice;
use App\Modules\Beauty\Customers\GuestReferrals;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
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

    /** এক বুকিংয়ে সারির ছাদ — "+ সারি" যত খুশি, তবে একটা ফর্মে অসীম নয় (ইঞ্জিনের প্রতিটা খালি-সময় খোঁজায় সব সারি বসে) */
    private const MAX_LINES = 30;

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

        $serviceRows = Service::query()->where('active', true)->orderBy('name_en')->get(['id', 'name_en', 'name_bn', 'duration_min']);
        $pros = Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all();

        // ⭐ CO 19 Dec (অডিট): এক বুকিংয়ে অনেক সেবা — "+ সারি"-তে যত খুশি সারি, প্রতিটায় সেবা আর কর্মী (যে কেউ বা নির্দিষ্ট), সময় পরপর
        $lines = $this->linesFrom($request);
        if ($request->filled('drop_row')) {
            unset($lines[$request->integer('drop_row')]);
            $lines = array_values($lines);
        }
        if ($request->boolean('add_row') || $lines === []) {
            $lines[] = ['service_id' => null, 'professional_id' => null];
        }
        $chosen = array_values(array_filter($lines, fn (array $l) => $l['service_id'] !== null));

        $date = $request->date('date', 'Y-m-d', $tz) ?? now($tz);
        $starts = [];

        if ($chosen !== [] && ! $request->boolean('add_row') && ! $request->filled('drop_row')) {
            // ⓘ পুরো সারির একসাথে খালি সময় — ইঞ্জিন লাইনগুলো পরপর বসায় ([[BookingEngine::freeStarts()]])
            foreach ($this->engine->freeStarts($branchId, $chosen, CarbonImmutable::parse($date->format('Y-m-d'), 'UTC'), step: 15) as $slot) {
                if ($slot['starts_at']->isFuture()) {
                    $starts[] = [
                        'value' => $slot['starts_at']->toIso8601String(),
                        'label' => $slot['starts_at']->setTimezone($tz)->format('H:i'),
                        'ends' => max(array_map(fn ($l) => $l->endsAt, $slot['lines']))->setTimezone($tz)->format('H:i'),
                        'pro' => collect($slot['lines'])->map(fn ($l) => $pros[$l->professionalId] ?? '')->filter()->unique()->implode(', '),
                        'snug' => (bool) ($slot['snug'] ?? false),
                    ];
                }
            }
        }

        // ⭐ নিচে মোট সময় আর দাম — কর্মী বাছা থাকলে তাঁর স্তরের দাম ([[StaffTierPrice]])
        $minutes = $serviceRows->keyBy('id');
        $tier = app(StaffTierPrice::class);
        $totalMin = 0;
        $totalPrice = '0';
        foreach ($chosen as $l) {
            $totalMin += (int) ($minutes->get($l['service_id'])?->duration_min ?? 0);
            $totalPrice = bcadd($totalPrice, $tier->of((int) $l['service_id'], null, $branchId, $l['professional_id']), 4);
        }

        // ⭐ গ্রাহক প্রথম ধাপেই — খোঁজা (ফোন, নাম বা কোড) অথবা নতুন (নাম আর মোবাইল)
        $guestQ = trim(PhoneInput::text($request, 'guest_q', ''));
        $guest = $request->integer('customer_id') > 0 ? $this->guest($request->integer('customer_id')) : null;
        $found = $guest === null && mb_strlen($guestQ) >= 2 ? $this->findGuests($guestQ) : collect();

        // ⓘ পাতাটা booking/create — 9874e878c কেবল শব্দগুলো beauty::desk-এ সরিয়েছিল, পাতা নয় (ডেমোতে 500, 19 ডিসেম্বর)
        return view('beauty::booking.create', [
            'menu' => $this->menu->forUser($request->user()),
            'services' => $serviceRows->mapWithKeys(fn ($s) => [$s->id => ($bn ? ($s->name_bn ?: $s->name_en) : $s->name_en).' · '.$s->duration_min.' '.__('beauty::desk.min')])->all(),
            'pros' => $pros,
            'lines' => $lines,
            'chosen' => $chosen,
            'date' => $date->format('Y-m-d'),
            'starts' => $starts,
            'totalMin' => $totalMin,
            'totalPrice' => $totalPrice,
            'guestQ' => $guestQ,
            'guest' => $guest,
            'found' => $found,
            'newName' => PhoneInput::text($request, 'name', ''),
            'newPhone' => PhoneInput::text($request, 'phone', ''),
            'formKey' => (string) Str::uuid7(),
            'repeatWeeks' => collect([1, 2, 3, 4, 6, 8, 12])->mapWithKeys(fn (int $w) => [$w => __('beauty::desk.repeat.weeks', ['n' => $w])])->all(),
        ]);
    }

    /**
     * ফর্মের সারিগুলো — নতুন `lines[i][service_id|professional_id]`, আর আগের এক সেবার `service_id`/`professional_id`ও (পুরোনো লিংক, API-র মতো ডাক)।
     *
     * @return list<array{service_id: ?int, professional_id: ?int}>
     */
    private function linesFrom(Request $request): array
    {
        $raw = $request->input('lines');
        if (! is_array($raw)) {
            $raw = $request->filled('service_id') ? [['service_id' => $request->input('service_id'), 'professional_id' => $request->input('professional_id')]] : [];
        }

        $out = [];
        foreach (array_slice(array_values($raw), 0, self::MAX_LINES) as $row) {
            $out[] = [
                'service_id' => is_array($row) && (int) ($row['service_id'] ?? 0) > 0 ? (int) $row['service_id'] : null,
                'professional_id' => is_array($row) && (int) ($row['professional_id'] ?? 0) > 0 ? (int) $row['professional_id'] : null,
            ];
        }

        return $out;
    }

    private function guest(int $id): ?Customer
    {
        // one guest by key (company wall), not a list
        return app()->bound(CustomerByPhone::class) ? Customer::find($id) : null;
    }

    /** @return Collection<int, Customer> */
    private function findGuests(string $q): Collection
    {
        if (! app()->bound(CustomerByPhone::class)) {
            return collect();
        }

        // ⓘ গ্রাহকের নিজের খোঁজা (নাম, কোড, ফোন) — [[Customer::scopeSearch()]]
        // the picker follows the branch chosen in the header (all branches = every guest); a guest of another branch is
        // still found by her phone below ([[CustomerByPhone]], company-wide)
        return Customer::query()->inViewedBranch()->search(mb_substr($q, 0, 60))
            ->orderBy('name_en')->limit(8)->get();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'service_id' => ['required_without:lines', 'nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'lines' => ['nullable', 'array', 'max:'.self::MAX_LINES],
            'lines.*.service_id' => ['required', 'integer'],
            'lines.*.professional_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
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
        $lines = array_values(array_filter($this->linesFrom($request), fn (array $l) => $l['service_id'] !== null));
        abort_if($lines === [], 422);
        $ids = array_unique(array_column($lines, 'service_id'));
        abort_unless(Service::query()->whereKey($ids)->count() === count($ids), 404);

        // ⓘ ফর্মের সময় শাখার নিজের ঘড়িতে লেখা — অ্যাপের ঘড়িতে নয় (বিদেশের শাখা)
        $startsAt = CarbonImmutable::parse($data['starts_at'], $this->tz($branchId))->utc();

        $customerId = null;
        // ⭐ খুঁজে পাওয়া গ্রাহক — এই কোম্পানির হলে তবে (গ্লোবাল স্কোপ কোম্পানি ধরে রাখে)
        if (($data['customer_id'] ?? null) !== null && ($picked = $this->guest((int) $data['customer_id'])) !== null) {
            $customerId = (int) $picked->id;
        } elseif (filled($data['phone'] ?? null) && app()->bound(CustomerByPhone::class)) {
            $customerId = app(CustomerByPhone::class)->forPhone($companyId, (string) $data['phone'], $data['name'] ?? null, $branchId);
        }

        // ⭐ কে নিয়ে এলেন (পরিকল্পনার সারি ৪৫) — অতিথির আগে লেখা না থাকলে; ভুল হলে বুকিংয়ের আগেই থামে ([[\App\Modules\Beauty\Customers\GuestReferrals]])
        if ($customerId !== null && filled($data['referrer_phone'] ?? null)) {
            // the guest just picked or made (one by key, company wall)
            $guest = Customer::find($customerId);
            if ($guest !== null && $guest->referred_by_id === null) {
                app(GuestReferrals::class)->setReferrer($guest, (string) $data['referrer_phone']);
            }
        }

        $book = fn (CarbonImmutable $at, string $key): int => $this->engine->book(new BookingRequest(
            companyId: $companyId,
            branchId: $branchId,
            customerId: $customerId,
            channel: 'desk',
            startsAt: $at,
            lines: $lines,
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
                    $missed[] = $at->setTimezone($this->tz($branchId))->translatedFormat('d M');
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
        return (string) (BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
