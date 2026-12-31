<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Support\Lists\GroupListFilters;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — দলের বুকিং (বিয়ে/অনুষ্ঠান; abos-64): এক বুকিংয়ে কয়েকজন অতিথি, প্রত্যেকের নিজের সেবা আর কর্মী — একসাথে (একই সময়ে,
 *   আলাদা চেয়ারে) বা একজনের পরে আরেকজন। বুক কেবল [[BookingEngine::book()]] দিয়ে (এক বুকিং, এক জায়গা-যাচাই)।
 *
 * ⓘ জমা — D3-এর পে-লিংক (তালিকার সারিতে); বিল — একসাথে বা অতিথি ধরে ভাগ ([[\App\Modules\Beauty\Services\BeautyCheckout::billBooking()]])।
 * ⓘ একসাথে মোডে একজন অতিথির একটাই সেবা (একই মুহূর্তে দুই চেয়ারে বসা যায় না); পরপর মোডে একই নাম কয়েক সারিতে চলে।
 * ⛔ একই ফর্ম দুবার জমা পড়লে একটাই বুকিং — ফর্মের নিজের চাবি ইঞ্জিনে যায়।
 */
final class GroupBookingController extends Controller
{
    public const MODES = ['together', 'sequential', 'same_room'];

    public const MAX_GUESTS = 8;

    public function __construct(private readonly MenuBuilder $menu, private readonly BookingEngine $engine) {}

    public function index(Request $request): View
    {
        $branch = (int) CompanyContext::branchId();
        $tz = $this->tz($branch);
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = Appointment::query()->where('branch_id', $branch)->whereNotNull('group_name')
            ->when($q !== '', fn ($w) => $w->where('group_name', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%'))
            ->tap(fn ($w) => ListSort::apply($w, $request, GroupListFilters::SORTS));
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — ছাঁকনি নিজের শ্রেণিতে ([[GroupListFilters]]);
        //   তারিখ না বাছলে আগের মতো গতকাল থেকে সামনের দিকে
        $filters = GroupListFilters::set($tz);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, branch: 'branch_id', of: ['customer_id'], by: 'created_by'));
        $filters->apply($list, $request);
        if ($request->query('day_from') === null && $request->query('day_to') === null) {
            $list->where('starts_at', '>=', now()->utc()->subDays(1)->format('Y-m-d H:i:s'));
        }
        $rows = $list->paginate(PerPage::of())->withQueryString();
        $lines = AppointmentLine::query()->whereIn('appointment_id', $rows->pluck('id'))->orderBy('starts_at')->orderBy('id')->get()->groupBy('appointment_id');

        return view('beauty::foh.group.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'lines' => $lines,
            'tz' => $tz,
            'q' => $q,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            // the guests through each booking (company wall, no branch wall)
            'customers' => $rows->getCollection()->load('customer')->pluck('customer')->filter()->keyBy('id'),
            'services' => Service::query()->where('active', true)->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn']),
            'professionals' => Professional::query()->where('active', true)->orderBy('display_name')->get(['id', 'display_name']),
            'formKey' => (string) Str::uuid7(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $cid = CompanyContext::id();
        $data = $request->validate([
            'group_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:160'],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'mode' => ['required', Rule::in(self::MODES)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'form_key' => ['required', 'string', 'max:80'],
            'guests' => ['required', 'array', 'max:'.self::MAX_GUESTS],
            'guests.*.guest_name' => ['nullable', 'string', 'max:80'],
            'guests.*.service_id' => ['nullable', 'integer', Rule::exists('bw_services', 'id')->where('company_id', $cid)],
            'guests.*.professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', $cid)],
        ]);

        // ⓘ খালি সারি বাদ; নাম আছে সেবা নেই (বা উল্টো) — সেই সারির ভুল
        $guests = [];
        foreach ($data['guests'] as $i => $g) {
            $name = trim((string) ($g['guest_name'] ?? ''));
            if ($name === '' && empty($g['service_id'])) {
                continue;
            }
            if ($name === '' || empty($g['service_id'])) {
                throw ValidationException::withMessages(['guests.'.$i.'.'.($name === '' ? 'guest_name' : 'service_id') => __('beauty::foh.group.row_incomplete')]);
            }
            $guests[] = ['guest_name' => $name, 'service_id' => (int) $g['service_id'], 'professional_id' => empty($g['professional_id']) ? null : (int) $g['professional_id']];
        }
        if (count(array_unique(array_column($guests, 'guest_name'))) < 2) {
            throw ValidationException::withMessages(['guests' => __('beauty::foh.group.two_guests')]);
        }
        // ⭐ same_room (পরিকল্পনা §13 সারি ৯, কাপল/স্পা): একসাথে, আর সবাই একটাই রুমে — ইঞ্জিন রুমের capacity দেখে
        $together = in_array($data['mode'], ['together', 'same_room'], true);
        if ($together && count(array_unique(array_column($guests, 'guest_name'))) !== count($guests)) {
            throw ValidationException::withMessages(['guests' => __('beauty::foh.group.one_each_together')]);
        }

        $branch = (int) CompanyContext::branchId();
        $tz = $this->tz($branch);
        $starts = CarbonImmutable::parse($data['date'].' '.$data['time'], $tz);
        // ⭐ পেছনের সময়ে দলের বুকিং নিয়মের বাইরে — কেবল beauty.appointment.override-এ (একক বুকিংয়ের একই নিয়ম, [[NewBookingController]])
        // ⓘ গ্রাহক খোলার আগেই (bq2, 20 Dec 2026): ফেরানো অনুরোধ কোনো গ্রাহক রেখে যায় না
        abort_if($starts->lt(CarbonImmutable::now()->subMinutes(15)) && ! $request->user()->can('beauty.appointment.override'), 403);
        $customer = app()->bound(CustomerByPhone::class)
            ? app(CustomerByPhone::class)->forPhone((int) $cid, (string) $data['phone'], $data['name'] ?? null, $branch) : null;

        try {
            $id = DB::transaction(function () use ($cid, $branch, $customer, $starts, $guests, $together, $request, $data): int {
                $id = $this->engine->book(new BookingRequest(
                    companyId: (int) $cid,
                    branchId: $branch,
                    customerId: $customer,
                    channel: 'desk',
                    startsAt: $starts->utc(),
                    lines: array_map(fn (array $g): array => ['service_id' => $g['service_id'], 'professional_id' => $g['professional_id']], $guests),
                    parallel: $together,
                    sameRoom: $data['mode'] === 'same_room',
                    createdBy: $request->user()?->id,
                    notes: $data['notes'] ?? null,
                ), 'desk-group:'.$data['form_key']);
                // ⓘ ইঞ্জিন লাইন বসায় চাওয়ার ক্রমেই — সেই ক্রমে অতিথির নাম
                foreach (AppointmentLine::query()->where('appointment_id', $id)->orderBy('id')->pluck('id')->values() as $n => $lineId) {
                    AppointmentLine::query()->whereKey($lineId)->update(['guest_name' => $guests[$n]['guest_name'] ?? null]);
                }
                Appointment::query()->whereKey($id)->update(['group_name' => $data['group_name'], 'group_mode' => $data['mode']]);

                return $id;
            });
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['time' => __('beauty::foh.group.slot_taken')]);
        }

        return redirect()->route('beauty.group.index')->with('status', __('beauty::foh.group.saved', ['name' => $data['group_name']]))->with('beauty_booked', $id);
    }

    private function tz(int $branchId): string
    {
        return (string) (BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
