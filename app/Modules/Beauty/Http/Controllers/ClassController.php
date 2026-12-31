<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Booking\ClassSeats;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\ClassSession;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Support\BranchWall;
use App\Modules\Beauty\Support\Lists\ClassListFilters;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ ক্লাস বুকিং (পরিকল্পনা §13 সারি ১০) — শাখার সামনের ক্লাস, খালি আসন, আসনে কে; ক্লাস বসানো, আসন দেওয়া/ছাড়া, ক্লাস বাতিল।
 * ⓘ সব কাজ [[ClassSeats]]-এ (বুকিং ইঞ্জিন আর অবস্থার ধারা দিয়ে); এখানে কেবল ফর্ম আর শাখার দেয়াল।
 */
final class ClassController extends Controller
{
    public const MAX_SEATS = 60;

    public function __construct(private readonly MenuBuilder $menu, private readonly ClassSeats $classes) {}

    public function index(Request $request): View
    {
        $branchId = (int) CompanyContext::branchId();
        $tz = $this->tz($branchId);
        $bn = app()->getLocale() === 'bn';

        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে কেবল খোলা আর আসছে, 100-তে থামা; এখন ছাঁকনি আর পাতা ([[ClassListFilters]]).
        //   ⓘ আসন দেওয়া, ছাড়া, বাতিল — সারির ⋮ থেকে `?pick=` দিয়ে নিচের "এই ক্লাসের কাজ" অংশে (কারণ নিজের হাতে লেখা থাকে)
        $list = ClassSession::query()->where('branch_id', $branchId)->tap(fn ($w) => ListSort::apply($w, $request, ClassListFilters::SORTS));
        $filters = ClassListFilters::set($tz);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, branch: 'branch_id', by: 'created_by'));
        $filters->apply($list, $request);
        $rows = $list->paginate(PerPage::of())->withQueryString();
        $picked = is_string($request->query('pick')) ? ClassSession::query()->where('branch_id', $branchId)->where('public_id', $request->query('pick'))->first() : null;
        $classes = collect($rows->items())->when($picked !== null && ! collect($rows->items())->contains('id', $picked?->id), fn ($c) => $c->push($picked));
        // ⓘ অনলাইনের জমা-না-দেওয়া আসন, লিংকের মেয়াদ শেষ হলে ডেস্কেও ফেরত (Tab2-র WebClasses; নইলে ডেস্ক বেশি "ভরা" দেখে)
        foreach ($classes->where('state', ClassSession::OPEN) as $c) {
            app(\App\Modules\Beauty\Services\Digital\WebClasses::class)->releaseUnpaid($c);
        }
        $seats = Appointment::query()->whereIn('class_session_id', $classes->pluck('id'))->where('state', '!=', BookingFlow::CANCELLED)
            ->orderBy('id')->get(['id', 'public_id', 'class_session_id', 'customer_id', 'state']);
        $names = DB::table('customers')->where('company_id', CompanyContext::id())->whereIn('id', $seats->pluck('customer_id')->filter())
            // ⓘ customers-এ `name` কলাম নেই — name_en/name_bn (ডেমোতে পাতাটা এতেই 500 দিত)
            ->get(['id', 'name_en', 'name_bn'])->mapWithKeys(fn ($c) => [(int) $c->id => (string) ($bn && filled($c->name_bn) ? $c->name_bn : $c->name_en)]);
        $services = Service::query()->where('active', true)->orderBy('name_en')->get(['id', 'name_en', 'name_bn', 'duration_min']);
        $label = fn ($s): string => $bn ? ($s->name_bn ?: $s->name_en) : $s->name_en;

        return view('beauty::booking.classes', [
            'menu' => $this->menu->forUser($request->user()),
            'services' => $services->mapWithKeys(fn ($s) => [$s->id => $label($s).' · '.$s->duration_min.' '.__('beauty::desk.min')])->all(),
            'pros' => Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all(),
            'formKey' => (string) Str::uuid7(),
            'rows' => $rows,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'picked' => $picked?->public_id,
            'classes' => $classes->mapWithKeys(fn (ClassSession $c) => [$c->public_id => [
                'model' => $c,
                'service' => $label($services->firstWhere('id', $c->service_id) ?? Service::query()->find($c->service_id)),
                'pro' => (string) Professional::query()->whereKey($c->professional_id)->value('display_name'),
                'at' => CarbonImmutable::parse((string) $c->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz),
                'guests' => $seats->where('class_session_id', $c->id)->map(fn (Appointment $a) => [
                    'id' => $a->public_id, 'name' => (string) ($names[$a->customer_id] ?? '-'), 'state' => $a->state,
                ])->values(),
                'left' => (int) $c->seats - $seats->where('class_session_id', $c->id)->count(),
            ]]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer', Rule::exists('bw_services', 'id')->where('company_id', CompanyContext::id())],
            'professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'seats' => ['required', 'integer', 'min:2', 'max:'.self::MAX_SEATS],
            'form_key' => ['required', 'string', 'max:80'],
        ]);
        $branchId = (int) CompanyContext::branchId();
        $starts = CarbonImmutable::parse($data['date'].' '.$data['time'], $this->tz($branchId))->utc();
        abort_if($starts->isPast(), 422);

        try {
            $this->classes->schedule((int) CompanyContext::id(), $branchId, (int) $data['service_id'], isset($data['professional_id']) ? (int) $data['professional_id'] : null,
                $starts, (int) $data['seats'], $request->user()?->id, $data['form_key']);
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['time' => __('beauty::desk.class.no_room')]);
        }

        return redirect()->route('beauty.classes')->with('saved', __('beauty::desk.class.saved'));
    }

    public function seat(Request $request, ClassSession $class): RedirectResponse
    {
        BranchWall::guard($request->user(), (int) $class->branch_id);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:160'],
            'form_key' => ['required', 'string', 'max:80'],
        ]);
        abort_unless(app()->bound(CustomerByPhone::class), 404);
        $customerId = app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), (string) $data['phone'], $data['name'] ?? null, (int) $class->branch_id);

        $this->classes->seat($class, $customerId, $request->user()?->id, $class->public_id.':'.$data['form_key']);

        return redirect()->to(route('beauty.classes', ['pick' => $class->public_id]).'#class-work')->with('saved', __('beauty::desk.class.seated'));
    }

    public function release(Request $request, ClassSession $class, string $seat): RedirectResponse
    {
        BranchWall::guard($request->user(), (int) $class->branch_id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:120']]);
        $booking = Appointment::query()->where('class_session_id', $class->id)->where('public_id', $seat)->firstOrFail();

        $this->classes->release($booking, $request->user()?->id, $data['reason']);

        return redirect()->to(route('beauty.classes', ['pick' => $class->public_id]).'#class-work')->with('saved', __('beauty::desk.class.released'));
    }

    public function cancel(Request $request, ClassSession $class): RedirectResponse
    {
        BranchWall::guard($request->user(), (int) $class->branch_id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:120']]);

        $this->classes->cancel($class, $request->user()?->id, $data['reason']);

        return redirect()->route('beauty.classes')->with('saved', __('beauty::desk.class.cancelled'));
    }

    private function tz(int $branchId): string
    {
        return (string) (BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
