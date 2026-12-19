<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Beauty\Customers\BeautyProfileCard;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Tip;
use App\Modules\Beauty\VisitRecord\BeautyVisitRecordStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ⭐ কর্মীর ফোন — "আমার দিন" (নমুনা B0 ট্যাব ৮; B3 মোবাইল, abos-64)। কর্মী কেবল নিজের বুকিং আর নিজের টিপ দেখেন, দোকানের আয় নয়।
 *
 * ⓘ কর্মী = এই ব্যবহারকারীর সাথে বাঁধা `bw_professionals` সারি; না থাকলে কারণ লেখা পাতা (৪০৩ নয়)।
 * ⓘ আজ = শাখার দিন (টাইমজোন), জমা UTC-তে — সীমা UTC-তে বদলে খোঁজা।
 * ⭐ পরের গ্রাহক — এখনো শুরু না-হওয়া প্রথম বুকিং: তাঁর আগের নোট (সেবার পরের, [[BeautyVisitRecordStore]]), রঙের ফর্মুলা, আর অ্যালার্জির
 *   লাল দাগ। ⛔ অ্যালার্জির লেখা কেবল গোপন অংশের চাবি (beauty.consent.view_sensitive) থাকলে — আগে অডিটে লেখা, তারপর দেখানো;
 *   চাবি না থাকলে কেবল "আছে" দাগ, লেখা নয়।
 * ⓘ "শুরু" আর "শেষ" কেবল [[BookingFlow::move()]] দিয়ে (সম্মতির বাধা সেখানে); "শেষ" কেবল যখন বুকিংয়ের সব লাইন নিজের — অন্যের লাইন থাকলে রিসেপশন।
 *   বিল রিসেপশনে, শেষ হওয়া বুকিংও বিল হয়। মাসের কমিশন আর পুলের টিপ Commission ইঞ্জিনের own() থেকে — কেবল নিজের সারি।
 */
final class MyDayController extends Controller
{
    public const PAST_NOTES = 3;

    public const PAST_FORMULAS = 3;

    public function __construct(private readonly MenuBuilder $menu, private readonly CommissionEngine $commission) {}

    public function show(Request $request): View
    {
        $me = Professional::query()->where('user_id', $request->user()?->id)->first();
        if ($me === null) {
            return view('beauty::foh.my-day', ['menu' => $this->menu->forUser($request->user()), 'me' => null, 'rows' => collect(), 'tips' => '0', 'month' => null, 'next' => null, 'records' => []]);
        }
        $tz = $this->tz((int) (CompanyContext::branchId() ?? $me->home_branch_id));
        $today = CarbonImmutable::now($tz);
        $lines = AppointmentLine::query()->where('professional_id', $me->id)
            ->whereBetween('starts_at', [$today->startOfDay()->utc()->format('Y-m-d H:i:s'), $today->endOfDay()->utc()->format('Y-m-d H:i:s')])
            ->orderBy('starts_at')->get();
        $bookings = Appointment::query()->whereIn('id', $lines->pluck('appointment_id'))->get()->keyBy('id');
        $services = Service::query()->whereIn('id', $lines->pluck('service_id'))->get()->keyBy('id');
        // the guests through each booking - whatever branch the guest belongs to
        $customers = $bookings->load('customer')->pluck('customer')->filter()->keyBy('id');
        $bn = app()->getLocale() === 'bn';

        $rows = $lines->map(function (AppointmentLine $l) use ($bookings, $services, $customers, $tz, $bn) {
            $b = $bookings->get($l->appointment_id);
            $s = $services->get($l->service_id);

            return [
                'line_id' => (int) $l->id,
                'at' => CarbonImmutable::parse((string) $l->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz),
                'booking' => $b,
                'service' => (string) ($bn ? ($s?->name_bn ?: $s?->name_en) : $s?->name_en),
                'customer' => $b?->customer_id ? $customers->get($b->customer_id)?->name() : null,
                'mine_only' => $b !== null && ! AppointmentLine::query()->where('appointment_id', $b->id)->where(fn ($q) => $q->whereNull('professional_id')->orWhere('professional_id', '!=', $l->professional_id))->exists(),
            ];
        });
        $recordFor = $rows->filter(fn ($r) => in_array($r['booking']?->state, [BookingFlow::IN_SERVICE, BookingFlow::COMPLETED, BookingFlow::PARTLY_DONE], true));
        $records = [];
        foreach ($recordFor as $r) {
            // ⓘ "আমার দিন" কেবল নিজের লাইন — নিজের করা কাজের মুখের চার্ট নিজে দেখেন ও লেখেন (সারি 97)
            $records += BeautyVisitRecordStore::forLines([$r['line_id']], $r['booking']->customer_id !== null ? (int) $r['booking']->customer_id : null, true);
        }
        $nextRow = $rows->first(fn ($r) => in_array($r['booking']?->state, [BookingFlow::REQUESTED, BookingFlow::CONFIRMED, BookingFlow::ARRIVED], true));

        return view('beauty::foh.my-day', [
            'menu' => $this->menu->forUser($request->user()),
            'me' => $me,
            'rows' => $rows,
            'records' => $records,
            'next' => $nextRow === null ? null : $this->next($nextRow, $request->user()),
            'tips' => Money::sumOf(Tip::query()->withoutGlobalScope('user-branch')->where('professional_id', $me->id)
                ->where('posted_on', $today->toDateString())->get(),
                fn (Tip $t) => (string) $t->amount),
            'month' => $this->commission->own((int) $me->id, $today->format('Y-m')),
            'target' => $this->commission->target((int) $me->id, $today->format('Y-m')),
        ]);
    }

    /** নিজের বুকিংয়ে "সেবা শুরু" — কেবল যে বুকিংয়ে নিজের লাইন আছে */
    public function start(Request $request, Appointment $appointment): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless(AppointmentLine::query()->where('appointment_id', $appointment->id)->where('professional_id', $me->id)->exists(), 403);
        app(BookingFlow::class)->move((int) $appointment->id, BookingFlow::IN_SERVICE, $request->user()?->id);

        return back()->with('status', __('beauty::foh.today.moved.start'));
    }

    /** নিজের বুকিংয়ে "সেবা শেষ" — কেবল যখন বুকিংয়ের সব লাইন নিজের; বিল পরে রিসেপশনে */
    public function finish(Request $request, Appointment $appointment): RedirectResponse
    {
        $me = $this->me($request);
        $lines = AppointmentLine::query()->where('appointment_id', $appointment->id)->get(['professional_id']);
        abort_unless($lines->isNotEmpty() && $lines->every(fn ($l) => (int) $l->professional_id === (int) $me->id), 403);
        app(BookingFlow::class)->move((int) $appointment->id, BookingFlow::COMPLETED, $request->user()?->id);

        return back()->with('status', __('beauty::foh.my_day.finished'));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function next(array $row, ?User $viewer): array
    {
        $customerId = $row['booking']->customer_id !== null ? app(CustomerProfiles::class)->current((int) $row['booking']->customer_id) : null;
        $out = ['row' => $row, 'notes' => [], 'formulas' => [], 'allergy' => null, 'allergy_text' => null];
        if ($customerId === null) {
            return $out;
        }
        $out['notes'] = AppointmentLine::query()->whereNotNull('after_note')->where('appointment_id', '!=', $row['booking']->id)
            ->whereIn('appointment_id', Appointment::query()->where('customer_id', $customerId)->select('id'))
            ->orderByDesc('starts_at')->limit(self::PAST_NOTES)->get(['after_note', 'starts_at'])
            ->map(fn ($l) => ['on' => CarbonImmutable::parse((string) $l->getRawOriginal('starts_at'), 'UTC')->format('d/m/Y'), 'note' => (string) $l->after_note])->all();
        $out['formulas'] = array_slice(app(BeautyProfileCard::class)->formulas($customerId), 0, self::PAST_FORMULAS);

        $profile = CustomerProfile::query()->where('customer_id', $customerId)->first();
        $has = $profile !== null && filled($profile->allergies);
        $out['allergy'] = $has;
        if ($has && ($viewer?->can('beauty.consent.view_sensitive') ?? false)) {
            // ⛔ আগে লগ, তারপর দেখানো — লগ ছাড়া দেখা নেই (অতিথির পাতার নিয়মই)
            app(AuditEngine::class)->recordAction($profile, 'viewed_sensitive');
            $out['allergy_text'] = (string) $profile->allergies;
        }

        return $out;
    }

    private function me(Request $request): Professional
    {
        $me = Professional::query()->where('user_id', $request->user()?->id)->first();
        abort_if($me === null, 403);

        return $me;
    }

    private function tz(int $branchId): string
    {
        return (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
