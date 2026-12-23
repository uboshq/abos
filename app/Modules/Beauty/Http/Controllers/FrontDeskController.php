<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Core\Support\OneBranchPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\SmsOutbox;
use App\Modules\Beauty\Customers\GuestFlags;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BackbarUse;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ রিসেপশনের আজকের দিন (বিউটি B0, abos-64) — বুকিংগুলো সময়ের ক্রমে: এসেছেন (চেক-ইন) → সেবা শুরু → শেষ ও বিল;
 *   আসেননি / বাতিল কারণসহ; আর দিনের তালিকা ছাপা (বুকিং + ওয়াক-ইন)।
 *
 * ⓘ অবস্থা বদলায় কেবল [[BookingFlow::move()]] — "সেবা শুরু"-র আগে সম্মতির বাধা সেখানেই ([[BeautyStartCheck]])।
 */
final class FrontDeskController extends Controller
{
    /** কোন বোতাম কোন অবস্থায় যায় */
    public const ACTIONS = [
        'arrive' => BookingFlow::ARRIVED,
        'start' => BookingFlow::IN_SERVICE,
        'no_show' => BookingFlow::NO_SHOW,
        'cancel' => BookingFlow::CANCELLED,
    ];

    /** দেরির বাছাই (মিনিট) */
    public const LATE_MINUTES = [10, 15, 20, 30, 45, 60];

    public function __construct(private readonly MenuBuilder $menu) {}

    public function today(Request $request): View
    {
        return view('beauty::foh.today.index', [
            'menu' => $this->menu->forUser($request->user()),
            ...$this->day($this->branch(), $this->dayOf($request)),
            // ⚠️ ব্যাকবারের মাল কম ছিল — সেবা থামেনি, মজুদ থেকে বেরোয়নি; গুদামে খোঁজ নিতে (abos-64)
            'shortages' => BackbarUse::query()->where('branch_id', $this->branch())
                ->where('state', BackbarUse::SHORT)->where('created_at', '>=', now()->subDays(7))
                ->orderByDesc('id')->limit(20)->get(),
            // ⚠️ নিশ্চিত বিলে আটকে থাকা প্যাকেজ কাটা বা টিপের ভাউচার — কারণসহ, "আবার চালাও" (abos-64)
            'stuck' => app(BeautyCheckout::class)->stuck($this->branch()),
        ]);
    }

    /** দিনের তালিকা ছাপা — একই তথ্য, কাগজের রূপে (মেনু নেই) */
    public function print(Request $request): View
    {
        $branch = $this->branch();

        return view('beauty::foh.today.print', [
            ...$this->day($branch, $this->dayOf($request)),
            'branchName' => (string) Branch::query()->find($branch)?->name(),
        ]);
    }

    public function move(Request $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        abort_unless((int) $appointment->branch_id === $this->branch(), 404);

        app(BookingFlow::class)->move((int) $appointment->id, self::ACTIONS[$data['action']], $request->user()?->id, $data['reason'] ?? null);

        return back()->with('status', __('beauty::foh.today.moved.'.$data['action']));
    }

    /**
     * ⭐ কর্মী দেরিতে (পরিকল্পনা §13 সারি ১৬) — এই বুকিংয়ের কর্মীদের আজকের পরের পাকা বুকিংয়ের গ্রাহককে SMS: "প্রায় N মিনিট দেরি"।
     * ⓘ সেবার খবর, বিজ্ঞাপন নয়; একই বুকিংয়ে ৩০ মিনিটে একবারের বেশি নয় (দুবার চাপলেও একটা SMS)।
     */
    public function late(Request $request, Appointment $appointment, SmsOutboxService $sms): RedirectResponse
    {
        $data = $request->validate(['minutes' => ['required', 'integer', Rule::in(self::LATE_MINUTES)]]);
        abort_unless((int) $appointment->branch_id === $this->branch(), 404);
        abort_unless(in_array($appointment->state, [BookingFlow::ARRIVED, BookingFlow::IN_SERVICE], true), 404);

        $tz = self::tz((int) $appointment->branch_id);
        $pros = AppointmentLine::query()->where('appointment_id', $appointment->id)->whereNotNull('professional_id')->pluck('professional_id')->unique();
        $endOfDay = Carbon::now($tz)->endOfDay()->utc()->toDateTimeString();
        $told = 0;

        foreach ($pros as $proId) {
            $next = Appointment::query()->where('branch_id', $appointment->branch_id)->whereKeyNot($appointment->id)
                ->whereIn('state', [BookingFlow::CONFIRMED, BookingFlow::REQUESTED])->whereNotNull('customer_id')
                ->where('starts_at', '>=', now()->utc()->toDateTimeString())->where('starts_at', '<=', $endOfDay)
                ->whereIn('id', AppointmentLine::query()->where('professional_id', $proId)->select('appointment_id'))
                ->orderBy('starts_at')->first();
            if ($next === null) {
                continue;
            }
            $already = SmsOutbox::query()->where('source', 'booking_late')->where('source_id', $next->id)
                ->where('created_at', '>=', now()->subMinutes(30))->exists();
            $phone = (string) DB::table('customers')->where('company_id', CompanyContext::id())->where('id', $next->customer_id)->value('phone');
            if ($already || $phone === '') {
                continue;
            }
            $at = Carbon::parse((string) $next->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz);
            $sms->queue($phone, __('beauty::foh.today.late_sms', ['time' => $at->format('h:i A'), 'minutes' => (int) $data['minutes'],
                'branch' => (string) Branch::query()->find($appointment->branch_id)?->name()]), 'booking_late', (int) $next->id);
            $told++;
        }

        return back()->with('status', __('beauty::foh.today.late_told', ['n' => $told]));
    }

    private static function tz(int $branchId): string
    {
        return (string) (BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }

    /**
     * @return array{day: Carbon, bookings: Collection<int, array<string, mixed>>, walkins: Collection<int, QueueTicket>}
     */
    private function day(int $branch, Carbon $day): array
    {
        // ⛔ starts_at UTC-তে রাখা — শাখার দিনের সীমা UTC-তে বদলে তবে মেলানো (আগে ঢাকার শাখায় ভোর ৬টা থেকে পরের ভোর ৬টা দেখাত)
        $tz = self::tz($branch);
        $local = Carbon::parse($day->toDateString(), $tz);
        $bookings = Appointment::query()->where('branch_id', $branch)
            ->whereBetween('starts_at', [$local->copy()->startOfDay()->utc()->toDateTimeString(), $local->copy()->endOfDay()->utc()->toDateTimeString()])
            ->orderBy('starts_at')->get();
        $lines = AppointmentLine::query()->whereIn('appointment_id', $bookings->pluck('id'))->orderBy('starts_at')->get()->groupBy('appointment_id');
        $services = Service::query()->whereIn('id', $lines->flatten()->pluck('service_id')->unique())->get()->keyBy('id');
        $pros = Professional::query()->whereIn('id', $lines->flatten()->pluck('professional_id')->filter()->unique())->pluck('display_name', 'id');
        // the guests through each booking (company wall, no branch wall - a guest of another branch keeps her name here)
        $customers = $bookings->load('customer')->pluck('customer')->filter()->keyBy('id');
        // ⭐ জন্মদিন, প্রথমবার, VIP — এক খোঁজে সবার (পরিকল্পনা ৪৪; [[GuestFlags]])
        $flags = app(GuestFlags::class)->for($customers->keys()->all(), CarbonImmutable::parse($local->toDateString()));

        return [
            'day' => $day,
            'bookings' => $bookings->map(fn (Appointment $a) => [
                'model' => $a,
                'at' => Carbon::parse((string) $a->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz),
                'until' => Carbon::parse((string) $a->getRawOriginal('ends_at'), 'UTC')->setTimezone($tz),
                'customer' => $a->customer_id === null ? null : $customers->get($a->customer_id),
                'flags' => $a->customer_id === null ? null : ($flags[(int) $a->customer_id] ?? null),
                'lines' => ($lines->get($a->id) ?? collect())->map(fn ($l) => [
                    'service' => $services->get($l->service_id)?->{app()->getLocale() === 'bn' ? 'name_bn' : 'name_en'} ?: $services->get($l->service_id)?->name_en,
                    'pro' => $l->professional_id === null ? null : $pros->get($l->professional_id),
                ])->all(),
            ]),
            'walkins' => QueueController::models(app(QueueEngine::class)->waiting($branch))
                ->concat(QueueTicket::query()->where('branch_id', $branch)->whereDate('day', $day->toDateString())
                    ->whereNotIn('state', QueueTicket::OPEN)->orderBy('number')->get()),
        ];
    }

    private function dayOf(Request $request): Carbon
    {
        $raw = PhoneInput::day($request->query('day'));

        return $raw !== null ? Carbon::parse($raw) : Carbon::today();
    }

    private function branch(): int
    {
        $branch = ViewedBranch::one() ?? CompanyContext::branchId();
        // ⓘ "সব শাখা"-তে কারণসহ পাতা, শুধু ৪০৪ নয় ([[\App\Core\Support\OneBranchPage]]; ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬)
        if ($branch === null) {
            OneBranchPage::branch();
        }

        return (int) $branch;
    }
}
